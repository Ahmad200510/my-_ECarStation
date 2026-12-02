<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\Station;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    public function index(Request $request, Station $station)
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $reviews = $station->reviews()
            ->with('user:id,full_name')
            ->latest()
            ->paginate($validated['per_page'] ?? 20);

        return $this->success([
            'rating_average' => round((float) $station->reviews()->avg('rating'), 2),
            'rating_count' => $station->reviews()->count(),
            'reviews' => $reviews,
        ]);
    }

    public function store(Request $request, Station $station)
    {
        abort_unless($station->status === 'active', 404);

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:5000'],
        ]);

        [$review, $created] = DB::transaction(function () use ($request, $station, $validated) {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            $created = !$user->reviews()->where('station_id', $station->id)->exists();

            $review = Review::updateOrCreate(
                ['user_id' => $user->id, 'station_id' => $station->id],
                $validated
            );

            return [$review, $created];
        });

        $review->load('user:id,full_name');

        return $this->success($review, $created ? 201 : 200);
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
