<?php

namespace App\Http\Controllers\Api;

use App\Enums\ChargerStatus;
use App\Enums\PowerType;
use App\Http\Controllers\Controller;
use App\Models\Charger;
use App\Models\Reservation;
use App\Models\Station;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ChargerController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'station_id' => ['nullable', 'integer', 'exists:stations,id'],
            'status' => ['nullable', Rule::in(array_map(
                fn (ChargerStatus $status) => $status->value,
                ChargerStatus::cases()
            ))],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $chargers = Charger::with(['station:id,name,city', 'connectors'])
            ->whereHas('station', fn ($query) => $query->where('status', 'active'))
            ->when(isset($validated['station_id']), fn ($query) => $query->where('station_id', $validated['station_id']))
            ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->paginate($validated['per_page'] ?? 20);

        return $this->success($chargers);
    }

    public function show(Charger $charger)
    {
        abort_unless($charger->station?->status === 'active', 404);

        return $this->success($charger->load(['station', 'connectors']));
    }

    public function adminIndex(Request $request)
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $chargers = $this->visibleChargers($request)
            ->with(['station:id,name,city', 'connectors'])
            ->paginate($validated['per_page'] ?? 20);

        return $this->success($chargers);
    }

    public function adminShow(Request $request, Charger $charger)
    {
        abort_if(! $charger->station, 404);
        $this->authorizeStation($request, $charger->station);

        return $this->success($charger->load(['station', 'connectors']));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'station_id' => ['required', 'integer', 'exists:stations,id'],
            'charger_code' => ['required', 'string', 'max:100', 'unique:chargers,charger_code'],
            'model' => ['nullable', 'string', 'max:100'],
            'power_type' => ['required', Rule::enum(PowerType::class)],
            'max_power_kw' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'status' => ['sometimes', Rule::in(array_map(
                fn (ChargerStatus $status) => $status->value,
                ChargerStatus::cases()
            ))],
        ], ['power_type.enum' => __('api.invalid_power_type')]);

        $this->authorizeStation($request, Station::findOrFail($validated['station_id']));
        $charger = Charger::create($validated);

        return $this->success($charger->load('connectors'), 201);
    }

    public function update(Request $request, Charger $charger)
    {
        $this->authorizeStation($request, $charger->station);
        $validated = $request->validate([
            'station_id' => ['sometimes', 'required', 'integer', 'exists:stations,id'],
            'charger_code' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('chargers')->ignore($charger->id)],
            'model' => ['sometimes', 'nullable', 'string', 'max:100'],
            'power_type' => ['sometimes', 'required', Rule::enum(PowerType::class)],
            'max_power_kw' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:1000'],
            'status' => ['sometimes', 'required', Rule::in(array_map(
                fn (ChargerStatus $status) => $status->value,
                ChargerStatus::cases()
            ))],
        ], ['power_type.enum' => __('api.invalid_power_type')]);

        if (isset($validated['station_id'])) {
            $this->authorizeStation($request, Station::findOrFail($validated['station_id']));
        }

        $charger->update($validated);

        return $this->success($charger->refresh()->load('connectors'));
    }

    public function destroy(Request $request, Charger $charger)
    {
        $this->authorizeStation($request, $charger->station);
        abort_if(Reservation::where('charger_id', $charger->id)->exists(), 409, 'Chargers with reservations cannot be deleted.');
        $charger->delete();

        return response()->json([
            'success' => true,
            'message' => 'Charger deleted.',
            'data' => null,
        ]);
    }

    private function visibleChargers(Request $request)
    {
        $query = Charger::query();
        if ($request->user()->hasAnyRole(['Station Manager', 'station-manager'], 'admin')) {
            $query->whereHas('station', fn ($stationQuery) => $stationQuery->where('manager_id', $request->user()->id));
        }

        return $query;
    }

    private function authorizeStation(Request $request, Station $station): void
    {
        abort_unless(
            ! $request->user()->hasAnyRole(['Station Manager', 'station-manager'], 'admin') ||
                $station->manager_id === $request->user()->id,
            404
        );
    }

    private function success(mixed $data, int $status = 200)
    {
        return response()->json([
            'success' => true,
            'message' => null,
            'data' => $data,
        ], $status);
    }
}
