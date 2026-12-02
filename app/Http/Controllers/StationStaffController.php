<?php

namespace App\Http\Controllers;

use App\Models\ChargingSession;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\SupportTicket;
use App\Notifications\PlatformEventNotification;
use App\Services\ChargingCalculationService;
use App\Services\StationAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StationStaffController extends Controller
{
    protected ChargingCalculationService $calculationService;

    protected StationAccessService $stationAccess;

    public function __construct(ChargingCalculationService $calculationService, StationAccessService $stationAccess)
    {
        $this->calculationService = $calculationService;
        $this->stationAccess = $stationAccess;
    }

    /**
     * عرض لوحة تحكم الموظف/مدير المحطة للحجوزات والجلسات الحالية
     */
    public function index()
    {
        $user = request()->user('admin') ?? request()->user();
        abort_unless($user, 403);
        $stationIds = $this->stationAccess->stationsFor($user)->select('stations.id');

        $activeReservations = Reservation::with(['vehicle', 'user', 'charger', 'site'])
            ->where('status', 'Confirmed')
            ->whereIn('site_id', $stationIds)
            ->latest()
            ->get();

        $activeSessions = ChargingSession::with(['reservation.vehicle', 'reservation.user', 'reservation.charger'])
            ->whereIn('charging_status', ['InProgress', 'Completed'])
            ->whereHas('reservation', fn ($query) => $query->whereIn('site_id', $stationIds))
            ->where(function ($query) {
                $query->where('charging_status', 'InProgress')
                    ->orWhere(function ($pendingDeparture) {
                        $pendingDeparture->whereNotNull('actual_end_time')->whereNull('vacated_at');
                    });
            })
            ->latest()
            ->get();

        $activeSessions->each(function (ChargingSession $session) {
            $session->estimated_overstay_fee = 0.0;
            if ($session->actual_end_time && ! $session->vacated_at && $session->grace_period_end_time) {
                $session->estimated_overstay_fee = $this->calculationService->calculateOverstayFee(
                    Carbon::parse($session->grace_period_end_time),
                    now()
                );
            }
        });

        $activeTickets = SupportTicket::with(['user', 'station', 'assignee'])
            ->where(function ($query) use ($stationIds, $user) {
                $query->whereIn('station_id', $stationIds)
                    ->orWhere('assigned_to', $user->id);
            })
            ->whereIn('status', ['Open', 'InProgress'])
            ->orderByRaw("CASE priority WHEN 'Urgent' THEN 0 WHEN 'High' THEN 1 WHEN 'Normal' THEN 2 ELSE 3 END")
            ->latest()
            ->get();

        return view('admin.staff.index', compact('activeReservations', 'activeSessions', 'activeTickets'));
    }

    /**
     * 1. تأكيد وصول السيارة وبدء جلسة الشحن الفعلية
     */
    public function startSession(Request $request, Reservation $reservation)
    {
        $this->authorizeStationScope($request, $reservation);

        $outcome = DB::transaction(function () use ($reservation) {
            $lockedReservation = Reservation::query()
                ->with('vehicle')
                ->lockForUpdate()
                ->findOrFail($reservation->id);

            if ($lockedReservation->status !== 'Confirmed') {
                return ['error' => 'Reservation is not confirmed.', 'status' => 422];
            }

            $charger = $lockedReservation->charger()->lockForUpdate()->firstOrFail();
            $connector = $lockedReservation->connector()->lockForUpdate()->first();
            if ($charger->status !== 'reserved' || ! $connector || $connector->status !== 'occupied') {
                return ['error' => 'The reserved charger or connector is no longer available.', 'status' => 409];
            }

            $actualPowerKw = $this->calculationService->calculateActualPower($charger, $lockedReservation->vehicle);
            $lockedReservation->update(['status' => 'Charging']);
            $charger->update(['status' => 'charging']);
            $connector->update(['status' => 'occupied']);

            $session = ChargingSession::create([
                'reservation_id' => $lockedReservation->id,
                'actual_start_time' => now(),
                'current_soc' => $lockedReservation->current_soc_at_booking,
                'target_soc' => $lockedReservation->target_soc,
                'actual_power_kw' => $actualPowerKw,
                'energy_delivered_kwh' => 0.00,
                'charging_status' => 'InProgress',
            ]);

            return ['session' => $session->load('reservation'), 'status' => 201];
        });

        if (isset($outcome['error'])) {
            return $this->result($request, false, $outcome['error'], null, $outcome['status']);
        }

        $outcome['session']->reservation->user->notify(new PlatformEventNotification(
            'Charging started',
            'Charging has started for your reservation.',
            'ChargingStarted',
            ['session_id' => (string) $outcome['session']->id]
        ));

        return $this->result($request, true, 'Charging session started.', $outcome['session'], $outcome['status']);
    }

    /**
     * 2. إيقاف الشحن يدوياً (بواسطة الموظف أو مدير المحطة)
     */
    public function stopCharging(Request $request, ChargingSession $session)
    {
        $this->authorizeStationScope($request, $session->reservation);

        $outcome = DB::transaction(function () use ($session) {
            $lockedSession = ChargingSession::with('reservation.vehicle', 'reservation.charger')
                ->lockForUpdate()
                ->findOrFail($session->id);

            if ($lockedSession->charging_status !== 'InProgress') {
                return ['error' => 'This charging session is already complete.', 'status' => 422];
            }

            $now = now();
            $startTime = Carbon::parse($lockedSession->actual_start_time);
            $durationHours = $startTime->diffInMinutes($now) / 60;
            $energyDelivered = min(
                round($durationHours * $lockedSession->actual_power_kw, 2),
                $this->calculationService->calculateRequiredEnergy(
                    $lockedSession->reservation->vehicle,
                    $lockedSession->current_soc,
                    $lockedSession->target_soc
                )
            );
            $gracePeriodEnd = (clone $now)->addMinutes(10);

            $lockedSession->update([
                'actual_end_time' => $now,
                'energy_delivered_kwh' => $energyDelivered,
                'charging_status' => 'Completed',
                'session_end_reason' => 'ManagerStop',
                'grace_period_end_time' => $gracePeriodEnd,
            ]);

            $lockedSession->reservation->charger->update(['status' => 'reserved']);

            return ['session' => $lockedSession->refresh(), 'status' => 200];
        });

        if (isset($outcome['error'])) {
            return $this->result($request, false, $outcome['error'], null, $outcome['status']);
        }

        $outcome['session']->reservation->user->notify(new PlatformEventNotification(
            'Charging completed',
            'Charging has completed. Please move your vehicle before the grace period ends.',
            'ChargingCompleted',
            ['session_id' => (string) $outcome['session']->id]
        ));

        return $this->result($request, true, 'Charging stopped. The departure grace period has started.', $outcome['session'], $outcome['status']);
    }

    /**
     * 3. تأكيد مغادرة السيارة وحساب رسوم التأخير والتكلفة النهائية
     */
    public function confirmDeparture(Request $request, ChargingSession $session)
    {
        $this->authorizeStationScope($request, $session->reservation);

        $outcome = DB::transaction(function () use ($session) {
            $lockedSession = ChargingSession::with('reservation.charger', 'reservation.connector')
                ->lockForUpdate()
                ->findOrFail($session->id);

            if (! $lockedSession->actual_end_time || ! $lockedSession->grace_period_end_time) {
                return ['error' => 'Stop charging before confirming departure.', 'status' => 422];
            }

            if ($lockedSession->vacated_at) {
                return ['error' => 'Departure has already been confirmed.', 'status' => 409];
            }

            $vacatedAt = now();
            $gracePeriodEnd = Carbon::parse($lockedSession->grace_period_end_time);
            $overstayFee = $this->calculationService->calculateOverstayFee($gracePeriodEnd, $vacatedAt);

            $tariffPerKwh = $this->calculationService->getPricePerKwh($lockedSession->reservation->charger);
            $energyCost = round($lockedSession->energy_delivered_kwh * $tariffPerKwh, 2);
            $totalAmount = round($energyCost + $overstayFee, 2);

            $lockedSession->update([
                'vacated_at' => $vacatedAt,
                'overstay_fee_accrued' => $overstayFee,
                'final_cost' => $totalAmount,
            ]);

            $lockedSession->reservation->charger->update(['status' => 'available']);
            $lockedSession->reservation->connector->update(['status' => 'available']);

            Payment::updateOrCreate(
                ['session_id' => $lockedSession->id],
                [
                    'energy_cost' => $energyCost,
                    'overstay_fee' => $overstayFee,
                    'total_amount' => $totalAmount,
                    'status' => 'Pending',
                ]
            );

            $lockedSession->reservation->update(['status' => 'WaitingPayment']);

            return ['session' => $lockedSession->refresh()->load('reservation'), 'status' => 200];
        });

        if (isset($outcome['error'])) {
            return $this->result($request, false, $outcome['error'], null, $outcome['status']);
        }

        return $this->result($request, true, 'Departure confirmed. Payment is pending.', $outcome['session'], $outcome['status']);
    }

    private function authorizeStationScope(Request $request, Reservation $reservation): void
    {
        $user = $request->user('admin') ?? $request->user();
        $station = $reservation->site;
        abort_unless(
            $user && $station && $this->stationAccess->canAccess($user, $station),
            404
        );
    }

    private function result(Request $request, bool $success, string $message, mixed $data, int $status)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => $success,
                'message' => $message,
                'data' => $data,
                'errors' => $success ? null : ['request' => [$message]],
            ], $status);
        }

        return $success
            ? redirect()->back()->with('success', $message)
            : redirect()->back()->with('error', $message);
    }
}
