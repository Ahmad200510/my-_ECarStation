@extends('layouts.contentNavbarLayout')

@section('title', __('navigation.station_operations'))

@section('page-script')
<script>
    window.setTimeout(() => window.location.reload(), 30000);
</script>
@endsection

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <h4 class="fw-bold py-3 mb-4">{{ __('navigation.station_operations') }}</h4>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <div class="card mb-4">
        <h5 class="card-header">{{ __('dashboard.confirmed_reservations') }}</h5>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr><th>{{ __('dashboard.reservation') }}</th><th>{{ __('dashboard.station_name') }}</th><th>{{ __('dashboard.customer') }}</th><th>{{ __('dashboard.vehicle') }}</th><th>{{ __('dashboard.charger') }}</th><th>{{ __('dashboard.start') }}</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse($activeReservations as $reservation)
                        <tr>
                            <td>#{{ $reservation->id }}</td>
                            <td>{{ $reservation->site->name }}</td>
                            <td>{{ $reservation->user->full_name }}</td>
                            <td>{{ $reservation->vehicle->make }} {{ $reservation->vehicle->model }}</td>
                            <td>{{ $reservation->charger->charger_code }}</td>
                            <td>{{ $reservation->start_time }}</td>
                            <td>
                                <form action="{{ route('admin.staff.reservations.start', $reservation) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-primary">{{ __('dashboard.start_session') }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center">{{ __('dashboard.no_confirmed_reservations') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mb-4">
        <h5 class="card-header">{{ __('dashboard.live_sessions_departures') }}</h5>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr><th>{{ __('dashboard.session') }}</th><th>{{ __('dashboard.station_name') }}</th><th>{{ __('dashboard.customer') }}</th><th>{{ __('dashboard.vehicle') }}</th><th>{{ __('dashboard.started') }}</th><th>{{ __('dashboard.status') }}</th><th>{{ __('dashboard.overstay_estimate') }}</th><th>{{ __('dashboard.actions') }}</th></tr>
                </thead>
                <tbody>
                    @forelse($activeSessions as $session)
                        <tr>
                            <td>#{{ $session->id }}</td>
                            <td>{{ $session->reservation->site->name }}</td>
                            <td>{{ $session->reservation->user->full_name }}</td>
                            <td>{{ $session->reservation->vehicle->make }} {{ $session->reservation->vehicle->model }}</td>
                            <td>{{ $session->actual_start_time }}</td>
                            <td><span class="badge bg-{{ $session->charging_status === 'InProgress' ? 'warning' : 'secondary' }}">{{ __('dashboard.'.strtolower(str_replace('InProgress', 'in_progress', $session->charging_status))) }}</span></td>
                            <td>
                                @if($session->actual_end_time && !$session->vacated_at)
                                    {{ number_format($session->estimated_overstay_fee, 2) }}
                                    <small class="d-block text-muted">{{ __('dashboard.grace_ends') }} {{ $session->grace_period_end_time }}</small>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="text-nowrap">
                                @if($session->charging_status === 'InProgress')
                                    <form action="{{ route('admin.staff.sessions.stop', $session) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-danger">{{ __('dashboard.stop_charging') }}</button>
                                    </form>
                                @elseif($session->actual_end_time && !$session->vacated_at)
                                    <form action="{{ route('admin.staff.sessions.depart', $session) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-success">{{ __('dashboard.confirm_departure') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center">{{ __('dashboard.no_live_sessions') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">{{ __('dashboard.active_support_tickets') }}</h5>
            <a href="{{ route('admin.support-tickets.index') }}" class="btn btn-sm btn-outline-primary">{{ __('dashboard.view_all_tickets') }}</a>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr><th>{{ __('dashboard.ticket') }}</th><th>{{ __('dashboard.station_name') }}</th><th>{{ __('dashboard.subject') }}</th><th>{{ __('dashboard.customer') }}</th><th>{{ __('dashboard.priority') }}</th><th>{{ __('dashboard.status') }}</th><th>{{ __('dashboard.assigned_to') }}</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse($activeTickets as $ticket)
                        <tr>
                            <td>#{{ $ticket->id }}</td>
                            <td>{{ $ticket->station?->name ?? __('dashboard.general') }}</td>
                            <td>{{ $ticket->subject }}</td>
                            <td>{{ $ticket->user->full_name }}</td>
                            <td>{{ __('dashboard.'.strtolower($ticket->priority)) }}</td>
                            <td>{{ __('dashboard.'.strtolower(str_replace('InProgress', 'in_progress', $ticket->status))) }}</td>
                            <td>{{ $ticket->assignee?->full_name ?? __('dashboard.unassigned') }}</td>
                            <td><a href="{{ route('admin.support-tickets.show', $ticket) }}" class="btn btn-sm btn-outline-primary">{{ __('dashboard.open_ticket') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center">{{ __('dashboard.no_active_tickets') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
