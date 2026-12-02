<div class="navbar-nav-right d-flex align-items-center" id="navbar-collapse">
  <ul class="navbar-nav flex-row align-items-center ms-auto">
    @if (auth('admin')->check())
      <li class="nav-item me-3">
        <form method="POST" action="{{ route('admin.logout') }}">
          @csrf
          <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('dashboard.logout') }}</button>
        </form>
      </li>
      <li class="nav-item me-3">
        <button id="enable-fcm-notifications" type="button" class="btn btn-sm btn-outline-primary" hidden>
          {{ __('dashboard.enable_notifications') }}
        </button>
        <small id="fcm-notification-status" class="ms-2" role="status" aria-live="polite"></small>
      </li>
    @endif
    <li class="nav-item d-flex align-items-center gap-2" aria-label="{{ __('navigation.language') }}">
      <form method="POST" action="{{ route('locale.update') }}">
        @csrf
        <button type="submit" name="locale" value="en" class="btn btn-sm {{ app()->isLocale('en') ? 'btn-primary' : 'btn-outline-secondary' }}">
          {{ __('navigation.english') }}
        </button>
      </form>
      <form method="POST" action="{{ route('locale.update') }}">
        @csrf
        <button type="submit" name="locale" value="ar" class="btn btn-sm {{ app()->isLocale('ar') ? 'btn-primary' : 'btn-outline-secondary' }}">
          {{ __('navigation.arabic') }}
        </button>
      </form>
    </li>
  </ul>
</div>
