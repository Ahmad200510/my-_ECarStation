@extends('layouts.contentNavbarLayout')

@section('title', __('dashboard.support_tickets'))

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <h4 class="fw-bold py-3 mb-4">{{ __('dashboard.support_tickets') }}</h4>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr><th>{{ __('dashboard.ticket') }}</th><th>{{ __('dashboard.station_name') }}</th><th>{{ __('dashboard.subject') }}</th><th>{{ __('dashboard.customer') }}</th><th>{{ __('dashboard.priority') }}</th><th>{{ __('dashboard.status') }}</th><th>{{ __('dashboard.assigned_to') }}</th><th>{{ __('dashboard.created') }}</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse($tickets as $ticket)
                        <tr>
                            <td>#{{ $ticket->id }}</td>
                            <td>{{ $ticket->station?->name ?? __('dashboard.general') }}</td>
                            <td>{{ $ticket->subject }}</td>
                            <td>{{ $ticket->user->full_name }}</td>
                            <td>{{ __('dashboard.'.strtolower($ticket->priority)) }}</td>
                            <td>{{ __('dashboard.'.strtolower(str_replace('InProgress', 'in_progress', $ticket->status))) }}</td>
                            <td>{{ $ticket->assignee?->full_name ?? __('dashboard.unassigned') }}</td>
                            <td>{{ $ticket->created_at->locale(app()->getLocale())->translatedFormat('Y-m-d H:i') }}</td>
                            <td><a href="{{ route('admin.support-tickets.show', $ticket) }}" class="btn btn-sm btn-outline-primary">{{ __('dashboard.manage') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center">{{ __('dashboard.no_tickets') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body">{{ $tickets->links() }}</div>
    </div>
</div>
@endsection
