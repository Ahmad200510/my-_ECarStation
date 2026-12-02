<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Station;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FavoriteController extends Controller
{
    public function show(Request $request, Station $station)
    {
        return $this->success([
            'station_id' => $station->id,
            'is_favorite' => $request->user()->favorites()->where('station_id', $station->id)->exists(),
        ]);
    }

    public function index(Request $request)
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $favorites = $request->user()->favorites()
            ->with(['station' => fn ($query) => $query->withAvg('reviews', 'rating')->withCount('reviews')])
            ->latest()
            ->paginate($validated['per_page'] ?? 20);

        return $this->success($favorites);
    }

    public function toggle(Request $request, Station $station)
    {
        return DB::transaction(function () use ($request, $station) {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            $favorite = $user->favorites()->where('station_id', $station->id)->first();

            if ($favorite) {
                $favorite->delete();

                return $this->success(['station_id' => $station->id, 'is_favorite' => false]);
            }

            abort_unless($station->status === 'active', 404);
            $user->favorites()->create(['station_id' => $station->id]);

            return $this->success(['station_id' => $station->id, 'is_favorite' => true], 201);
        });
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
