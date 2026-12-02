@extends('layouts/contentNavbarLayout')

@section('title', __('dashboard.station_management'))

@section('content')
<div class="row">
    <div class="col-12 mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <h4 class="mb-0">{{ __('dashboard.station_management') }}</h4>
            <a href="{{ route('admin.stations.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i>{{ __('dashboard.add_station') }}</a>
        </div>
    </div>

    @if (session('success'))
        <div class="col-12"><div class="alert alert-success">{{ session('success') }}</div></div>
    @endif

    <div class="col-12">
        <div class="card">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('dashboard.station_name') }}</th>
                            <th>{{ __('dashboard.station_code') }}</th>
                            <th>{{ __('dashboard.city') }}</th>
                            <th>{{ __('dashboard.manager') }}</th>
                            <th>{{ __('dashboard.chargers') }}</th>
                            <th>{{ __('dashboard.status') }}</th>
                            <th>{{ __('dashboard.actions') }}</th>
                            <th>{{ __('dashboard.support_staff_label') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($stations as $station)
                            <tr>
                                <td>{{ $station->name }}</td>
                                <td>{{ $station->code }}</td>
                                <td>{{ $station->city }}</td>
                                <td>{{ $station->manager?->full_name ?? __('dashboard.unassigned') }}</td>
                                <td>{{ $station->chargers_count }}</td>
                                <td><span class="badge bg-label-{{ $station->status === 'active' ? 'success' : 'warning' }}">{{ __('dashboard.'.$station->status) }}</span></td>
                                <td><a href="{{ route('admin.stations.edit', $station) }}" class="btn btn-sm btn-outline-primary">{{ __('dashboard.edit') }}</a></td>
                                <td><a href="{{ route('admin.stations.support-staff.edit', $station) }}" class="btn btn-sm btn-outline-primary">{{ __('dashboard.assign_staff') }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center py-4">{{ __('dashboard.no_stations') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer">{{ $stations->links() }}</div>
        </div>
    </div>
</div>
@endsection
