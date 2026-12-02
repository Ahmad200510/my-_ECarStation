<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupportTicketController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        return $this->success(
            $request->user()->supportTickets()
                ->with(['station:id,name', 'replies.user:id,full_name'])
                ->latest()
                ->paginate($validated['per_page'] ?? 20)
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'station_id' => ['nullable', 'integer', Rule::exists('stations', 'id')->where('status', 'active')],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:10000'],
            'priority' => ['sometimes', Rule::in(['Low', 'Normal', 'High', 'Urgent'])],
        ]);

        $ticket = $request->user()->supportTickets()->create($validated);

        return $this->success($ticket->load('station:id,name'), 201);
    }

    public function show(Request $request, SupportTicket $ticket)
    {
        abort_unless($ticket->user_id === $request->user()->id, 404);

        return $this->success($ticket->load([
            'station:id,name',
            'replies.user:id,full_name',
        ]));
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
