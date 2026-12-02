@extends('layouts/blankLayout')

@section('title', 'تسجيل دخول اللوحة')

@section('page-style')
@vite(['resources/assets/css/demo.css', 'resources/css/app.css'])
@endsection
@section('content')
<div class="container-xxl">
    <div class="authentication-wrapper authentication-basic container-p-y">
        <div class="authentication-inner">
            <div class="card px-sm-6 px-0">
                <div class="card-body">
                   <div class="app-brand justify-content-center">
    <a href="{{ route('admin.login') }}" class="app-brand-link gap-2">
        <span class="app-brand-logo demo">
            @include('_partials.macros')
        </span>
    </a>
</div>
                    <!-- /Logo -->

                    <h4 class="mb-1">مرحباً بك في لوحة التحكم 👋</h4>
                    <p class="mb-6">يرجى إدخال بيانات حسابك الإداري للوصول للنظام</p>

                    <!-- عرض أخطاء التحقق ورسائل النظام -->
                    @if ($errors->any())
                        <div class="alert alert-danger mb-4">
                            <ul class="mb-0 ps-3">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if (session('success'))
                        <div class="alert alert-success mb-4">
                            {{ session('success') }}
                        </div>
                    @endif

                    <form id="formAuthentication" class="mb-6" action="{{ route('admin.login.submit') }}" method="POST">
                        @csrf

                        <div class="mb-6">
                            <label for="email" class="form-label">البريد الإلكتروني</label>
                            <input
                                type="email"
                                class="form-control @error('email') is-invalid @enderror"
                                id="email"
                                name="email"
                                value="{{ old('email') }}"
                                placeholder="admin@ecar.local"
                                autofocus
                                required
                            />
                        </div>

                        <div class="mb-6 form-password-toggle">
                            <label class="form-label" for="password">كلمة المرور</label>
                            <div class="input-group input-group-merge">
                                <input
                                    type="password"
                                    id="password"
                                    class="form-control"
                                    name="password"
                                    placeholder="&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;"
                                    required
                                />
                                <span class="input-group-text cursor-pointer"><i class="icon-base bx bx-hide"></i></span>
                            </div>
                        </div>

                        <div class="mb-8">
                            <div class="d-flex justify-content-between">
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" id="remember-me" name="remember" />
                                    <label class="form-check-label" for="remember-me"> تذكرني </label>
                                </div>
                                @if (Route::has('admin.password.request'))
                                    <a href="{{ route('admin.password.request') }}">
                                        <span>نسيت كلمة المرور؟</span>
                                    </a>
                                @endif
                            </div>
                        </div>

                        <div class="mb-6">
                            <button class="btn btn-primary d-grid w-100" type="submit">تسجيل الدخول</button>
                        </div>
                    </form>

                </div>
            </div>
        </div>
    </div>
</div>
@endsection
