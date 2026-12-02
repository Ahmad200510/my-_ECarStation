@extends('layouts/contentNavbarLayout')

@section('title', __('dashboard.assign_support_staff'))

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-bold mb-0">{{ __('dashboard.support_staff_label') }} · {{ $station->name }}</h4>
        <a href="{{ route('admin.stations.index') }}" class="btn btn-outline-secondary">{{ __('dashboard.manage_stations') }}</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="card">
        <div class="card-body">
            <p class="text-muted">{{ __('dashboard.support_staff_assignment_help') }}</p>
            <form method="POST" action="{{ route('admin.stations.support-staff.update', $station) }}">
                @csrf
                @method('PUT')
                <fieldset>
                    <legend class="form-label">{{ __('dashboard.active_support_staff') }}</legend>
                    @forelse($supportStaff as $staff)
                        <div class="form-check mb-2">
                            <input
                                id="support-staff-{{ $staff->id }}"
                                name="support_staff_ids[]"
                                type="checkbox"
                                value="{{ $staff->id }}"
                                class="form-check-input"
                                @checked(in_array($staff->id, old('support_staff_ids', $station->supportStaff->modelKeys()), false))
                            >
                            <label for="support-staff-{{ $staff->id }}" class="form-check-label">
                                {{ $staff->full_name }} <span class="text-muted">({{ $staff->email }})</span>
                            </label>
                        </div>
                    @empty
                        <p class="text-muted">{{ __('dashboard.no_active_support_staff') }}</p>
                    @endforelse
                </fieldset>
                <button type="submit" class="btn btn-primary mt-3">{{ __('dashboard.save_assignments') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
