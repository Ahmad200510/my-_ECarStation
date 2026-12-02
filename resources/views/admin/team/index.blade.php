@extends('layouts/contentNavbarLayout')

@section('title', __('dashboard.staff_management'))

@section('content')
<div class="row">
    <div class="col-12 mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <h4 class="mb-0">{{ __('dashboard.staff_management') }}</h4>
            <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary">{{ __('dashboard.title') }}</a>
        </div>
    </div>

    @if (session('success'))
        <div class="col-12"><div class="alert alert-success">{{ session('success') }}</div></div>
    @endif

    <div class="col-12 col-xl-4 mb-4">
        <div class="card">
            <h5 class="card-header">{{ __('dashboard.create_staff') }}</h5>
            <div class="card-body">
                <form action="{{ route('admin.team.store') }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label for="full_name" class="form-label">{{ __('dashboard.full_name') }}</label>
                        <input id="full_name" name="full_name" value="{{ old('full_name') }}" class="form-control @error('full_name') is-invalid @enderror" required maxlength="255">
                        @error('full_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">{{ __('dashboard.email') }}</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required maxlength="255">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="phone" class="form-label">{{ __('dashboard.phone') }}</label>
                        <input id="phone" name="phone" value="{{ old('phone') }}" class="form-control @error('phone') is-invalid @enderror" maxlength="20">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="role" class="form-label">{{ __('dashboard.role') }}</label>
                        <select id="role" name="role" class="form-select @error('role') is-invalid @enderror" required>
                            <option value="station-manager" @selected(old('role') === 'station-manager')>{{ __('dashboard.station_manager') }}</option>
                            <option value="support-staff" @selected(old('role') === 'support-staff')>{{ __('dashboard.support_staff') }}</option>
                        </select>
                        @error('role')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">{{ __('dashboard.password') }}</label>
                        <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" required minlength="12" autocomplete="new-password">
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-4">
                        <label for="password_confirmation" class="form-label">{{ __('dashboard.confirm_password') }}</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" required minlength="12" autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn btn-primary w-100">{{ __('dashboard.create_account') }}</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-8 mb-4">
        <div class="card">
            <h5 class="card-header">{{ __('dashboard.staff_list') }}</h5>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('dashboard.full_name') }}</th>
                            <th>{{ __('dashboard.email') }}</th>
                            <th>{{ __('dashboard.role') }}</th>
                            <th>{{ __('dashboard.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($staff as $member)
                            <tr>
                                <td>{{ $member->full_name }}</td>
                                <td>{{ $member->email }}</td>
                                <td>
                                    @foreach ($member->roles as $role)
                                        <span class="badge bg-label-primary">{{ __('dashboard.'.str_replace('-', '_', $role->name)) }}</span>
                                    @endforeach
                                </td>
                                <td>
                                    <span class="badge bg-label-{{ $member->hasVerifiedEmail() ? 'success' : 'warning' }}">
                                        {{ $member->hasVerifiedEmail() ? __('dashboard.verified') : __('dashboard.pending_verification') }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center py-4">{{ __('dashboard.no_staff') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer">{{ $staff->links() }}</div>
        </div>
    </div>
</div>
@endsection
