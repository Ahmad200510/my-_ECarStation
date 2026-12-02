<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChargingSession;
use Illuminate\Http\Request;

class ChargingSessionController extends Controller
{
    public function index(Request $request)
    {
        return $this->success(
            ChargingSession::whereHas('reservation', fn ($query) => $query->where('user_id', $request->user()->id))
                ->with(['reservation.site', 'reservation.charger', 'reservation.vehicle'])
                ->latest()
                ->paginate(20)
        );
    }

    public function show(Request $request, ChargingSession $session)
    {
        abort_unless($session->reservation->user_id === $request->user()->id, 404);

        return $this->success($session->load(['reservation.site', 'reservation.charger', 'reservation.connector']));
    }

    public function adminIndex(Request $request)
    {
        $query = ChargingSession::query();
        if ($request->user()->hasAnyRole(['Station Manager', 'station-manager'], 'admin')) {
            $query->whereHas('reservation.site', fn ($stationQuery) => $stationQuery->where('manager_id', $request->user()->id));
        }

        return $this->success(
            $query->with(['reservation.user', 'reservation.site', 'reservation.charger'])
                ->latest()
                ->paginate($request->integer('per_page', 20))
        );
    }

    private function success(mixed $data)
    {
        return response()->json([
            'success' => true,
            'message' => null,
            'data' => $data,
        ]);
    }
}
