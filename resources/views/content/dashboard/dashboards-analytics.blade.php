@extends('layouts/contentNavbarLayout')

@section('title', __('dashboard.title'))

@section('vendor-style')
@vite('resources/assets/vendor/libs/apex-charts/apex-charts.scss')
@endsection

@section('vendor-script')
@vite('resources/assets/vendor/libs/apex-charts/apexcharts.js')
@endsection

@section('page-script')
@vite('resources/js/station-map.js')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const el = document.querySelector('#sessionsChart');
  if (!el || typeof ApexCharts === 'undefined') return;

  new ApexCharts(el, {
    chart: { type: 'line', height: 330, toolbar: { show: false } },
    series: [
      { name: @json(__('dashboard.sessions')), type: 'column', data: @json($sessions) },
      { name: @json(__('dashboard.energy_kwh')), type: 'line', data: @json($energy) }
    ],
    xaxis: { categories: @json($labels) },
    yaxis: [
      { title: { text: @json(__('dashboard.sessions')) }, labels: { formatter: v => Math.round(v) } },
      { opposite: true, title: { text: @json(__('dashboard.energy_kwh')) } }
    ],
    stroke: { width: [0, 3], curve: 'smooth' },
    dataLabels: { enabled: false },
    legend: { position: 'top' }
  }).render();
});
</script>
@endsection

@section('content')
<div class="row">

  {{-- الترحيب --}}
  <div class="col-12 mb-6">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title text-primary mb-1">{{ __('dashboard.welcome', ['name' => auth('admin')->user()->full_name]) }}</h5>
        <p class="mb-0">{{ __('dashboard.intro') }}</p>
      </div>
    </div>
  </div>
  @if (auth('admin')->user()->hasRole('super-admin', 'admin'))
  <div class="col-12 mb-4">
    <div class="card bg-transparent shadow-none border-0">
      <div class="card-body p-0 d-flex flex-wrap gap-3">
        <a href="{{ route('admin.stations.create') }}" class="btn btn-primary">
          <i class="bx bx-plus me-1"></i> {{ __('dashboard.add_station') }}
        </a>
        <a href="{{ route('admin.stations.index') }}" class="btn btn-outline-primary">
          <i class="bx bx-map me-1"></i> {{ __('dashboard.manage_stations') }}
        </a>
        <a href="{{ route('admin.team.index') }}" class="btn btn-success">
          <i class="bx bx-user-plus me-1"></i> {{ __('dashboard.manage_staff') }}
        </a>
      </div>
    </div>
  </div>
  @endif
  {{-- البطاقات --}}
  @foreach ($cards as $card)
  <div class="col-xl-2 col-md-4 col-6 mb-6">
    <div class="card h-100">
      <div class="card-body">
        <div class="avatar mb-3">
          <span class="avatar-initial rounded bg-label-{{ $card['color'] }}">
            <i class="icon-base bx {{ $card['icon'] }}"></i>
          </span>
        </div>
        <p class="mb-1">{{ $card['label'] }}</p>
        <h4 class="card-title mb-0">{{ $card['value'] }}</h4>
      </div>
    </div>
  </div>
  @endforeach

  <div class="col-12 mb-6">
    <div class="card">
      <div class="card-header d-flex align-items-center justify-content-between">
        <h5 class="mb-0">{{ __('dashboard.station_map') }}</h5>
        <span class="text-body-secondary">{{ __('dashboard.station_count', ['count' => $stationMapData->count()]) }}</span>
      </div>
      <div class="card-body pt-0">
        <div
          id="stationMap"
          class="rounded"
          style="height: 380px"
          data-stations='@json($stationMapData)'
          aria-label="{{ __('dashboard.map_aria') }}"
        ></div>
        @if ($stationMapData->isEmpty())
          <p class="text-center text-body-secondary py-4 mb-0">{{ __('dashboard.no_stations') }}</p>
        @endif
      </div>
    </div>
  </div>

  {{-- الرسم البياني --}}
  <div class="col-12 col-lg-7 mb-6">
    <div class="card h-100">
      <div class="card-header"><h5 class="mb-0">{{ __('dashboard.last_seven_days') }}</h5></div>
      <div class="card-body"><div id="sessionsChart"></div></div>
    </div>
  </div>

  {{-- آخر الجلسات --}}
  <div class="col-12 col-lg-5 mb-6">
    <div class="card h-100">
      <div class="card-header"><h5 class="mb-0">{{ __('dashboard.recent_sessions') }}</h5></div>
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>{{ __('dashboard.user') }}</th>
              <th>{{ __('dashboard.energy') }}</th>
              <th>{{ __('dashboard.status') }}</th>
              <th>{{ __('dashboard.date') }}</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($recentSessions as $s)
              @php
                $badge = $s->charging_status === 'InProgress' ? 'warning' : 'success';
                $statusLabel = $s->charging_status === 'InProgress' ? __('dashboard.in_progress') : __('dashboard.completed');
              @endphp
              <tr>
                <td>{{ $s->reservation->user->full_name ?? '—' }}</td>
                <td>{{ number_format($s->energy_delivered_kwh ?? 0, 1) }}</td>
                <td><span class="badge bg-label-{{ $badge }}">{{ $statusLabel }}</span></td>
                <td>{{ $s->created_at->locale(app()->getLocale())->translatedFormat('d M, H:i') }}</td>
              </tr>
            @empty
              <tr><td colspan="4" class="text-center text-body-secondary py-4">{{ __('dashboard.no_sessions') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>



</div>
@endsection
