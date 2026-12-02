@extends('layouts.contentNavbarLayout')

@section('title', __('dashboard.support_tickets'))

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-bold mb-0">{{ __('dashboard.ticket') }} #{{ $ticket->id }}</h4>
        <a href="{{ route('admin.support-tickets.index') }}" class="btn btn-outline-secondary">{{ __('dashboard.back_to_tickets') }}</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between">
            <div>
                <h5 class="mb-1">{{ $ticket->subject }}</h5>
                <span class="text-muted">{{ $ticket->user->full_name }} · {{ $ticket->station?->name ?? __('dashboard.general_request') }}</span>
            </div>
            <span class="badge bg-label-primary align-self-start">{{ __('dashboard.'.strtolower($ticket->priority)) }}</span>
        </div>
        <div class="card-body"><p class="mb-0">{{ $ticket->message }}</p></div>
    </div>

    <div class="card mb-4">
        <h5 class="card-header">{{ __('dashboard.conversation') }}</h5>
        <div class="card-body">
            @forelse($ticket->replies as $reply)
                <div class="border rounded p-3 mb-3">
                    <div class="d-flex justify-content-between mb-2">
                        <strong>{{ $reply->user->full_name }}</strong>
                        <small class="text-muted">{{ $reply->created_at->locale(app()->getLocale())->translatedFormat('Y-m-d H:i') }}</small>
                    </div>
                    <p class="mb-0">{{ $reply->message }}</p>
                </div>
            @empty
                <p class="text-muted">{{ __('dashboard.no_replies') }}</p>
            @endforelse

            <form method="POST" action="{{ route('admin.support-tickets.reply', $ticket) }}">
                @csrf
                <label for="reply-message" class="form-label">{{ __('dashboard.reply') }}</label>
                <textarea id="reply-message" name="message" rows="4" class="form-control @error('message') is-invalid @enderror" required maxlength="10000">{{ old('message') }}</textarea>
                @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <button type="submit" class="btn btn-primary mt-3">{{ __('dashboard.send_reply') }}</button>
            </form>
        </div>
    </div>

    <div class="card">
        <h5 class="card-header">{{ __('dashboard.ticket_assignment_status') }}</h5>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.support-tickets.update', $ticket) }}">
                @csrf
                @method('PATCH')
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="ticket-status" class="form-label">{{ __('dashboard.ticket_status') }}</label>
                        <select id="ticket-status" name="status" class="form-select" required>
                            @foreach(['Open', 'InProgress', 'Resolved'] as $status)
                                <option value="{{ $status }}" @selected(old('status', $ticket->status) === $status)>{{ __('dashboard.'.strtolower($status === 'InProgress' ? 'in_progress' : $status)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="assigned-to" class="form-label">{{ __('dashboard.assigned_support_staff') }}</label>
                        <select id="assigned-to" name="assigned_to" class="form-select">
                            <option value="">{{ __('dashboard.unassigned') }}</option>
                            @foreach($assignableStaff as $staff)
                                <option value="{{ $staff->id }}" @selected((string) old('assigned_to', $ticket->assigned_to) === (string) $staff->id)>{{ $staff->full_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary">{{ __('dashboard.save_changes') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
