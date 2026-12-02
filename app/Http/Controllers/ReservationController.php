<?php

namespace App\Http\Controllers;

use App\Models\Charger;
use App\Models\Reservation;
use App\Models\Station;
use App\Models\Vehicle;
use App\Notifications\PlatformEventNotification;
use App\Services\ChargingCalculationService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    protected ChargingCalculationService $calculationService;

    public function __construct(ChargingCalculationService $calculationService)
    {
        $this->calculationService = $calculationService;
    }

    public function index(Request $request)
    {
        return response()->json([
            'success' => true,
            'message' => null,
            'data' => $request->user()->reservations()
                ->with(['site', 'charger', 'connector', 'vehicle', 'chargingSession'])
                ->latest()
                ->paginate(20),
        ]);
    }

    public function show(Request $request, Reservation $reservation)
    {
        abort_unless($reservation->user_id === $request->user()->id, 404);

        return response()->json([
            'success' => true,
            'message' => null,
            'data' => $reservation->load(['site', 'charger', 'connector', 'vehicle', 'chargingSession']),
        ]);
    }

    public function adminIndex(Request $request)
    {
        $query = Reservation::query();
        if ($request->user()->hasAnyRole(['Station Manager', 'station-manager'], 'admin')) {
            $query->whereHas('site', fn ($stationQuery) => $stationQuery->where('manager_id', $request->user()->id));
        }

        return response()->json([
            'success' => true,
            'message' => null,
            'data' => $query->with(['user', 'site', 'charger', 'connector', 'vehicle'])
                ->latest()
                ->paginate($request->integer('per_page', 20)),
        ]);
    }

    /**
     * 1. حساب تفاصيل الحجز وتكلفته التقديرية (Preview / Calculate)
     * يُستخدم في شاشة التطبيق لإظهار الطاقة المطلوب شحنها والوقت التقديري قبل التأكيد
     */
    public function calculate(Request $request)
    {
        $validated = $request->validate([
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')->where('user_id', $request->user()->id)],
            'station_id' => ['required', 'exists:stations,id'],
            'charger_id' => ['nullable', 'exists:chargers,id'],
            'current_soc' => ['required', 'integer', 'between:0,99'],
            'target_soc' => ['required', 'integer', 'between:1,100', 'gt:current_soc'],
        ], [
            'vehicle_id.required' => __('api.vehicle_required'),
            'vehicle_id.exists' => __('api.vehicle_not_owned'),
        ]);

        $vehicle = Vehicle::where('user_id', $request->user()->id)->findOrFail($validated['vehicle_id']);
        $station = Station::findOrFail($validated['station_id']);
        if ($station->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => __('api.station_unavailable'),
            ], 422);
        }

        // التحقق من حظر المستخدم بسبب الغياب المتكرر (3 مرات متتالية)
        if ($request->user()->no_show_count >= 3) {
            return response()->json([
                'success' => false,
                'message' => 'تم تعليق الحجز المؤقت لحسابك بسب متتالية عدم الحضور. يرجى التواصل مع الدعم الفني.',
            ], 403);
        }

        // اختيار الشاحن المفتوح أو التلقائي
        $charger = null;
        if (! empty($validated['charger_id'])) {
            $charger = Charger::where('station_id', $station->id)
                ->where('id', $validated['charger_id'])
                ->first();
        } else {
            $charger = $this->calculationService->autoSelectCharger($station, $vehicle);
        }

        if (
            ! $charger ||
            $charger->status !== 'available' ||
            $charger->power_type !== $vehicle->power_type?->value ||
            $vehicle->connector_type?->powerType()->value !== $vehicle->power_type?->value
        ) {
            return response()->json([
                'success' => false,
                'message' => __('api.charger_unavailable_or_incompatible'),
            ], 422);
        }

        // التحقق من توافق الموصل مع السيارة
        $connector = $charger->connectors()
            ->where('type', $vehicle->connector_type?->value)
            ->where('status', 'available')
            ->first();

        if (! $connector) {
            return response()->json([
                'success' => false,
                'message' => __('api.connector_incompatible'),
            ], 422);
        }

        // إجـراء الحسابـات
        $actualPowerKw = $this->calculationService->calculateActualPower($charger, $vehicle);
        $requiredEnergyKwh = $this->calculationService->calculateRequiredEnergy($vehicle, $validated['current_soc'], $validated['target_soc']);
        $estimatedDurationMin = $this->calculationService->calculateEstimatedDurationMinutes($requiredEnergyKwh, $actualPowerKw);
        $pricePerKwh = $this->calculationService->getPricePerKwh($charger);
        $estimatedCost = round($requiredEnergyKwh * $pricePerKwh, 2);

        return response()->json([
            'success' => true,
            'data' => [
                'station' => [
                    'id' => $station->id,
                    'name' => $station->name,
                ],
                'charger' => [
                    'id' => $charger->id,
                    'charger_code' => $charger->charger_code,
                    'model' => $charger->model,
                    'power_type' => $charger->power_type,
                    'max_power_kw' => $charger->max_power_kw,
                ],
                'connector' => [
                    'id' => $connector->id,
                    'type' => $connector->type?->value,
                    'tariff_per_kwh' => $pricePerKwh,
                ],
                'calculation' => [
                    'current_soc' => $validated['current_soc'],
                    'target_soc' => $validated['target_soc'],
                    'actual_power_kw' => $actualPowerKw,
                    'required_energy_kwh' => round($requiredEnergyKwh, 2),
                    'estimated_duration_min' => $estimatedDurationMin,
                    'estimated_cost' => $estimatedCost,
                ],
            ],
        ]);
    }

    /**
     * 2. تأكيد وتوليد الحجز (Confirm Reservation)
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')->where('user_id', $request->user()->id)],
            'station_id' => ['required', 'exists:stations,id'],
            'charger_id' => ['nullable', 'exists:chargers,id'],
            'current_soc' => ['required', 'integer', 'between:0,99'],
            'target_soc' => ['required', 'integer', 'between:1,100', 'gt:current_soc'],
            'start_time' => ['nullable', 'date_format:H:i'],
        ], [
            'vehicle_id.required' => __('api.vehicle_required'),
            'vehicle_id.exists' => __('api.vehicle_not_owned'),
        ]);

        $user = $request->user();

        if ($user->no_show_count >= 3) {
            return response()->json([
                'success' => false,
                'message' => 'الحساب محظور من الحجز المؤقت. يرجى التواصل مع إدارة المحطة لإعادة التفعيل.',
            ], 403);
        }

        $vehicle = Vehicle::where('user_id', $request->user()->id)->findOrFail($validated['vehicle_id']);
        $station = Station::findOrFail($validated['station_id']);
        if ($station->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => __('api.station_unavailable'),
            ], 422);
        }

        $charger = null;
        if (! empty($validated['charger_id'])) {
            $charger = Charger::where('station_id', $station->id)
                ->where('id', $validated['charger_id'])
                ->first();
        } else {
            $charger = $this->calculationService->autoSelectCharger($station, $vehicle);
        }

        if (
            ! $charger ||
            $charger->status !== 'available' ||
            $charger->power_type !== $vehicle->power_type?->value ||
            $vehicle->connector_type?->powerType()->value !== $vehicle->power_type?->value
        ) {
            return response()->json([
                'success' => false,
                'message' => __('api.charger_unavailable_or_incompatible'),
            ], 422);
        }

        $connector = $charger->connectors()
            ->where('type', $vehicle->connector_type?->value)
            ->where('status', 'available')
            ->first();

        if (! $connector) {
            return response()->json([
                'success' => false,
                'message' => __('api.connector_incompatible'),
            ], 422);
        }

        $actualPowerKw = $this->calculationService->calculateActualPower($charger, $vehicle);
        $requiredEnergyKwh = $this->calculationService->calculateRequiredEnergy($vehicle, $validated['current_soc'], $validated['target_soc']);
        $estimatedDurationMin = $this->calculationService->calculateEstimatedDurationMinutes($requiredEnergyKwh, $actualPowerKw);

        $startTime = ! empty($validated['start_time'])
            ? Carbon::createFromFormat('H:i', $validated['start_time'])
            : now();

        $arrivalDeadline = (clone $startTime)->addMinutes(10);
        $estimatedEndTime = (clone $startTime)->addMinutes($estimatedDurationMin);

        // الحفظ في قاعدة البيانات ضمن Transaction
        $reservation = DB::transaction(function () use ($user, $vehicle, $station, $charger, $connector, $validated, $startTime, $arrivalDeadline, $requiredEnergyKwh, $estimatedDurationMin, $estimatedEndTime) {

            // تحديث حالة الشاحن لـ Reserved
            $charger->update(['status' => 'reserved']);
            $connector->update(['status' => 'occupied']);

            return Reservation::create([
                'user_id' => $user->id,
                'vehicle_id' => $vehicle->id,
                'site_id' => $station->id,
                'charger_id' => $charger->id,
                'connector_id' => $connector->id,
                'date' => now()->toDateString(),
                'start_time' => $startTime->toTimeString(),
                'arrival_deadline' => $arrivalDeadline->toTimeString(),
                'current_soc_at_booking' => $validated['current_soc'],
                'target_soc' => $validated['target_soc'],
                'energy_required_kwh' => round($requiredEnergyKwh, 2),
                'estimated_duration_min' => $estimatedDurationMin,
                'estimated_end_time' => $estimatedEndTime->toTimeString(),
                'status' => 'Confirmed',
            ]);
        });
        $user->notify(new PlatformEventNotification(
            'Reservation confirmed',
            "Your reservation at {$station->name} is confirmed.",
            'ReservationConfirmed',
            ['reservation_id' => (string) $reservation->id]
        ));

        return response()->json([
            'success' => true,
            'message' => 'تم إنشاء وتأكيد الحجز بنجاح.',
            'data' => $reservation->load(['site', 'charger', 'connector', 'vehicle']),
        ], 201);
    }

    /**
     * 3. إلغاء الحجز من قبل المستخدم
     */
    public function cancel(Request $request, Reservation $reservation)
    {
        if ($reservation->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك بإلغاء هذا الحجز.'], 403);
        }

        if ($reservation->status !== 'Confirmed') {
            return response()->json(['success' => false, 'message' => 'لا يمكن إلغاء حجز غير مؤكد أو منتهي.'], 422);
        }

        DB::transaction(function () use ($reservation, $request) {
            $bookingTime = Carbon::parse($reservation->date->format('Y-m-d').' '.$reservation->start_time);
            $minutesToStart = now()->diffInMinutes($bookingTime, false);

            $isLateCancellation = ($minutesToStart < 60);

            $reservation->update([
                'status' => 'Cancelled',
                'cancelled_by' => 'User',
                'cancellation_reason' => $isLateCancellation ? 'LateCancellation' : 'UserRequested',
                'cancelled_at' => now(),
            ]);

            // إرجاع الشاحن لحالة M
            $reservation->charger()->update(['status' => 'available']);
            $reservation->connector()->update(['status' => 'available']);

            // زيادة عداد الغياب في حال الإلغاء المتأخر (ضمن آخر ساعة)
            if ($isLateCancellation) {
                $request->user()->increment('no_show_count');
            }
        });
        $request->user()->notify(new PlatformEventNotification(
            'Reservation cancelled',
            "Your reservation #{$reservation->id} has been cancelled.",
            'ReservationCancelled',
            ['reservation_id' => (string) $reservation->id]
        ));

        return response()->json([
            'success' => true,
            'message' => 'تم إلغاء الحجز بنجاح.',
        ]);
    }
}
