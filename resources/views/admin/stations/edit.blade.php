@extends('layouts/contentNavbarLayout')

@section('title', __('dashboard.station_edit'))

@section('page-script')
@vite('resources/js/station-map.js')
@endsection

@section('content')
<div class="row">
    <div class="col-12 mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <h4 class="mb-0">{{ __('dashboard.station_edit') }} · {{ $station->name }}</h4>
            <a href="{{ route('admin.stations.index') }}" class="btn btn-outline-secondary">{{ __('dashboard.manage_stations') }}</a>
        </div>
    </div>

    @if ($errors->any())
        <div class="col-12">
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        </div>
    @endif

    <div class="col-12">
        <div class="card">
            <div class="card-body">
                @include('admin.stations._form', [
                    'action' => route('admin.stations.update', $station),
                    'method' => 'PUT',
                    'submitLabel' => __('dashboard.save_station'),
                ])
            </div>
        </div>
    </div>
</div>
@endsection
