<?php

namespace App\Http\Controllers\dashboard;

use App\Http\Controllers\Controller;
use App\Models\ChargingSession;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Station;
use App\Models\User;

class Analytics extends Controller
{
    public function index()
    {
        $user = request()->user('admin');
        $stations = Station::query();

        // التحقق من الأدوار بالطريقة الصحيحة في Spatie
        if ($user && $user->hasAnyRole(['station-manager', 'admin'])) {
            $stations->where('manager_id', $user->id);
        }

        $stationIds = (clone $stations)->pluck('id'); // استخدام pluck('id') بدلاً من select('id') للحصول على مصفوفة مباشرة

        $chargerQuery = \App\Models\Charger::whereIn('station_id', $stationIds);
        $sessionQuery = ChargingSession::query();
        $reservationQuery = Reservation::query();

        if ($user && $user->hasAnyRole(['station-manager', 'admin'])) {
            // تصفية الجلسات والحجوزات المرتبطة بمحطات المدير فقط
            $sessionQuery->whereHas('reservation', fn ($query) => $query->whereIn('site_id', $stationIds));
            $reservationQuery->whereIn('site_id', $stationIds);
        }

        $cards = [
            [
                'label' => __('dashboard.stations'),
                'value' => (clone $stations)->count(),
                'icon' => 'bx-map',
                'color' => 'primary',
            ],
            [
                'label' => __('dashboard.available_chargers'),
                'value' => (clone $chargerQuery)->where('status', 'available')->count()
                    .' / '.(clone $chargerQuery)->count(),
                'icon' => 'bx-plug',
                'color' => 'success',
            ],
            [
                'label' => __('dashboard.active_sessions'),
                'value' => (clone $sessionQuery)->where('charging_status', 'InProgress')->count(),
                'icon' => 'bx-bolt-circle',
                'color' => 'warning',
            ],
            [
                'label' => __('dashboard.reservations_today'),
                'value' => (clone $reservationQuery)->whereDate('created_at', today())->count(),
                'icon' => 'bx-calendar',
                'color' => 'info',
            ],
            [
                'label' => __('dashboard.users'),
                'value' => User::count(),
                'icon' => 'bx-user',
                'color' => 'secondary',
            ],
            [
                'label' => __('dashboard.revenue_month'),
                'value' => number_format(
                    Payment::where('status', 'Paid')
    ->whereHas('chargingSession.reservation.charger', fn ($query) => $query->whereIn('station_id', $stationIds))
    ->whereYear('created_at', now()->year)
    ->whereMonth('created_at', now()->month)
    ->sum('total_amount'),
                    2
                ),
                'icon' => 'bx-dollar',
                'color' => 'danger',
            ],
        ];

        $sessions = [];
        $energy = [];
        $labels = [];
        foreach (range(6, 0) as $daysAgo) {
            $date = today()->subDays($daysAgo);
            $labels[] = $date->locale(app()->getLocale())->translatedFormat('D d');
            $sessions[] = (clone $sessionQuery)->whereDate('created_at', $date)->count();
            $energy[] = round(
                (float) (clone $sessionQuery)->whereDate('created_at', $date)->sum('energy_delivered_kwh'),
                1
            );
        }

        $recentSessions = (clone $sessionQuery)
            ->with(['reservation.user', 'reservation.vehicle', 'reservation.station'])
            ->latest()
            ->take(8)
            ->get();

        $stationMapData = (clone $stations)
            ->withCount('chargers')
            ->get(['id', 'name', 'city', 'latitude', 'longitude', 'status'])
            ->map(fn (Station $station) => [
                'id' => $station->id,
                'name' => $station->name,
                'city' => $station->city,
                'latitude' => (float) $station->latitude,
                'longitude' => (float) $station->longitude,
                'status' => $station->status,
                'chargers' => $station->chargers_count,
                'status_label' => __('dashboard.'.$station->status),
                'chargers_label' => __('dashboard.chargers_count', ['count' => $station->chargers_count]),
            ]);

        return view('content.dashboard.dashboards-analytics', compact(
            'cards',
            'labels',
            'sessions',
            'energy',
            'recentSessions',
            'stationMapData'
        ));
    }
}
