<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Station;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StationController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $stations = Station::query()
            ->where('status', 'active')
            ->withCount(['chargers as available_chargers_count' => fn ($query) => $query->where('status', 'available')])
            ->when(isset($validated['city']), fn ($query) => $query->where('city', $validated['city']))
            ->when(isset($validated['search']), function ($query) use ($validated) {
                $query->where(function ($nested) use ($validated) {
                    $nested->where('name', 'like', '%'.$validated['search'].'%')
                        ->orWhere('city', 'like', '%'.$validated['search'].'%');
                });
            })
            ->orderBy('name')
            ->paginate($validated['per_page'] ?? 20);

        return $this->success($stations);
    }

    public function show(Station $station)
    {
        abort_unless($station->status === 'active', 404);
        $station->load([
            'chargers' => fn ($query) => $query->where('status', '!=', 'offline')->with('connectors'),
        ])->loadAvg('reviews', 'rating')->loadCount('reviews');

        return $this->success($station);
    }

    public function adminIndex(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'maintenance'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $stations = $this->scopeForUser(Station::query(), $request->user())
            ->withCount('chargers')
            ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->when(isset($validated['search']), function ($query) use ($validated) {
                $query->where(function ($nested) use ($validated) {
                    $nested->where('name', 'like', '%'.$validated['search'].'%')
                        ->orWhere('code', 'like', '%'.$validated['search'].'%')
                        ->orWhere('city', 'like', '%'.$validated['search'].'%');
                });
            })
            ->latest()
            ->paginate($validated['per_page'] ?? 20);

        return $this->success($stations);
    }

    public function adminShow(Request $request, Station $station)
    {
        $this->authorizeStation($request, $station);

        return $this->success($station->load('manager:id,full_name,email')->loadCount('chargers'));
    }

    public function store(Request $request)
    {
        $isSuperadmin = $this->isSuperadmin($request);
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'status' => ['required', Rule::in(['active', 'inactive', 'maintenance'])],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'operating_hours' => ['nullable', 'string', 'max:100'],
        ];
        if ($isSuperadmin) {
            $rules['manager_id'] = ['nullable', 'exists:users,id'];
        }
        $validated = $request->validate($rules, [
            'manager_id.exists' => __('dashboard.manager_must_be_active'),
        ]);

        if ($isSuperadmin) {
            $this->ensureActiveStationManager($validated['manager_id'] ?? null);
        }

        $validated['code'] = 'STN-'.strtoupper(str()->random(8));
        if (! $isSuperadmin) {
            unset($validated['manager_id']);
        }
        $station = Station::create($validated);

        return $this->success($station, 201);
    }

    public function update(Request $request, Station $station)
    {
        $this->authorizeStation($request, $station);
        $isSuperadmin = $this->isSuperadmin($request);
        $rules = [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'address' => ['sometimes', 'required', 'string', 'max:500'],
            'city' => ['sometimes', 'required', 'string', 'max:100'],
            'latitude' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive', 'maintenance'])],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'operating_hours' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
        if ($isSuperadmin) {
            $rules['manager_id'] = ['sometimes', 'nullable', 'exists:users,id'];
        }
        $validated = $request->validate($rules, [
            'manager_id.exists' => __('dashboard.manager_must_be_active'),
        ]);

        if ($isSuperadmin && array_key_exists('manager_id', $validated)) {
            $this->ensureActiveStationManager($validated['manager_id']);
        } elseif (! $isSuperadmin) {
            unset($validated['manager_id']);
        }

        $station->update($validated);

        return $this->success($station->refresh());
    }

    public function destroy(Request $request, Station $station)
    {
        $this->authorizeStation($request, $station);
        $station->delete();

        return response()->json([
            'success' => true,
            'message' => 'Station soft-deleted.',
            'data' => null,
        ]);
    }

    private function scopeForUser(Builder $query, $user): Builder
    {
        if ($user->hasAnyRole(['Station Manager', 'station-manager'], 'admin')) {
            $query->where('manager_id', $user->id);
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

    private function isSuperadmin(Request $request): bool
    {
        return $request->user()->hasAnyRole(['superadmin', 'super-admin'], 'admin');
    }

    private function ensureActiveStationManager(?int $managerId): void
    {
        if ($managerId !== null && ! User::role('station-manager', 'admin')
            ->where('status', 'active')
            ->whereKey($managerId)
            ->exists()) {
            throw ValidationException::withMessages([
                'manager_id' => __('dashboard.manager_must_be_active'),
            ]);
        }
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
