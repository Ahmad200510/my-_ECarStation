<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Notifications\PlatformEventNotification;
use App\Services\StationAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupportTicketManagementController extends Controller
{
    public function __construct(private readonly StationAccessService $stationAccess) {}

    public function index(Request $request)
    {
        $user = $request->user('admin');
        abort_unless($user instanceof User, 403);

        $query = $this->visibleTickets($user);
        $tickets = $query->with(['user:id,full_name,email', 'station:id,name', 'assignee:id,full_name'])
            ->latest()
            ->paginate(25);

        return view('admin.support-tickets.index', compact('tickets'));
    }

    public function show(Request $request, SupportTicket $ticket)
    {
        $user = $request->user('admin');
        abort_unless($user instanceof User, 403);
        $ticket = $this->visibleTickets($user)
            ->with(['user:id,full_name,email', 'station:id,name', 'assignee:id,full_name', 'replies.user:id,full_name'])
            ->findOrFail($ticket->id);
        $assignableStaff = User::query()
            ->whereHas('roles', fn ($query) => $query
                ->where('guard_name', 'admin')
                ->whereIn('name', ['support-staff', 'Support Staff']))
            ->when(
                $ticket->station_id !== null,
                fn ($query) => $query->whereHas('stationAssignments', fn ($stations) => $stations->whereKey($ticket->station_id))
            )
            ->select('users.id', 'users.full_name')
            ->orderBy('full_name')
            ->get();

        return view('admin.support-tickets.show', compact('ticket', 'assignableStaff'));
    }

    public function reply(Request $request, SupportTicket $ticket)
    {
        $user = $request->user('admin');
        abort_unless($user instanceof User, 403);
        $ticket = $this->visibleTickets($user)->findOrFail($ticket->id);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:10000'],
        ]);

        DB::transaction(function () use ($ticket, $user, $validated) {
            $lockedTicket = SupportTicket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            SupportTicketReply::create([
                'support_ticket_id' => $lockedTicket->id,
                'user_id' => $user->id,
                'message' => $validated['message'],
            ]);

            $lockedTicket->update([
                'assigned_to' => $lockedTicket->assigned_to ?? ($this->isSupportStaff($user) ? $user->id : null),
                'status' => $lockedTicket->status === 'Open' ? 'InProgress' : $lockedTicket->status,
            ]);
        });
        $ticket->user->notify(new PlatformEventNotification(
            'Support ticket updated',
            "There is a new reply on support ticket #{$ticket->id}.",
            'TicketUpdated',
            ['ticket_id' => (string) $ticket->id]
        ));

        return redirect()->route('admin.support-tickets.show', $ticket)->with('success', 'Reply sent.');
    }

    public function update(Request $request, SupportTicket $ticket)
    {
        $user = $request->user('admin');
        abort_unless($user instanceof User, 403);
        $ticket = $this->visibleTickets($user)->findOrFail($ticket->id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['Open', 'InProgress', 'Resolved'])],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ]);

        if (! empty($validated['assigned_to'])) {
            $assigneeQuery = User::whereKey($validated['assigned_to'])
                ->whereHas('roles', fn ($query) => $query->whereIn('name', ['support-staff', 'Support Staff'])->where('guard_name', 'admin'));
            if ($ticket->station_id !== null) {
                $assigneeQuery->whereHas('stationAssignments', fn ($query) => $query->where('stations.id', $ticket->station_id));
            }
            $isSupportStaff = $assigneeQuery->exists();
            if (! $isSupportStaff) {
                throw ValidationException::withMessages([
                    'assigned_to' => 'The assignee must have the support-staff role and be assigned to this station.',
                ]);
            }
        }

        $ticket->update($validated);
        $ticket->user->notify(new PlatformEventNotification(
            'Support ticket updated',
            "The status of support ticket #{$ticket->id} is now {$ticket->status}.",
            'TicketUpdated',
            ['ticket_id' => (string) $ticket->id]
        ));

        return redirect()->route('admin.support-tickets.show', $ticket)->with('success', 'Ticket updated.');
    }

    private function visibleTickets(User $user)
    {
        if ($user->hasAnyRole(['super-admin', 'superadmin', 'Administrator'], 'admin')) {
            return SupportTicket::query();
        }

        $stationIds = $this->stationAccess->stationsFor($user)->select('stations.id');

        return SupportTicket::where(function ($query) use ($stationIds, $user) {
            $query->whereIn('station_id', $stationIds)
                ->orWhere('assigned_to', $user->id);
        });
    }

    private function isSupportStaff(User $user): bool
    {
        return $user->roles()
            ->where('guard_name', 'admin')
            ->whereIn('name', ['support-staff', 'Support Staff'])
            ->exists();
    }
}
