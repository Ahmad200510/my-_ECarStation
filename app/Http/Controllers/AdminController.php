<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

class AdminController extends Controller
{
    private const ADMIN_ROLES = [
        'Administrator',
        'Station Manager',
        'Support Staff',
        'super-admin',
        'superadmin',
        'support-staff',
        'station-manager',
    ];

    public function showLoginForm()
    {
        if (Auth::check() && Auth::user()->hasAnyRole(self::ADMIN_ROLES)) {
            return redirect()->route('admin.dashboard');          // route name
        }

        return view('content.authentications.auth-login-basic');  // view name
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required'    => 'Email address is required.',
            'email.email'       => 'Please enter a valid email address.',
            'password.required' => 'Password is required.',
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $user = Auth::user();

            if (!$user->hasAnyRole(self::ADMIN_ROLES)) {
                Auth::logout();
                return back()->withErrors([
                    'email' => 'You are not authorized to access the admin dashboard.',
                ])->onlyInput('email');
            }

            if ($user->status !== 'active') {
                Auth::logout();
                return back()->withErrors([
                    'email' => 'Your admin account is disabled. Please contact the system administrator.',
                ])->onlyInput('email');
            }

            if (!$user->hasVerifiedEmail()) {
                Auth::logout();

                return back()->withErrors([
                    'email' => 'Verify your administrator email before signing in.',
                ])->onlyInput('email');
            }

            $request->session()->regenerate();

            return redirect()->intended(route('admin.dashboard'));
        }

        return back()->withErrors([
            'email' => 'The email address or password is incorrect.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('admin.login')
            ->with('success', 'You have been logged out successfully.');
    }

    // كان الاسم howForgotPasswordForm (ناقص حرف s)
    public function showForgotPasswordForm()
    {
        return view('content.authentications.auth-forgot-password-basic');
    }

    public function sendResetLinkEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !$user->hasAnyRole(self::ADMIN_ROLES)) {
            return back()->withErrors([
                'email' => 'You cannot request a password reset for this account from the admin panel.',
            ]);
        }

        $status = Password::sendResetLink($request->only('email'));

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', 'A password reset link has been sent to your email address.')
            : back()->withErrors(['email' => 'Unable to send the password reset link. Please try again later.']);
    }

    // لازم تكون موجودة لأن الـ route يشير إليها، وإلا يظهر خطأ "Method does not exist"
    public function showResetPasswordForm(Request $request, $token)
    {
        return view('content.authentications.auth-reset-password-basic', [
            'token' => $token,
            'email' => $request->email,
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token'    => 'required|string',
            'email'    => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill(['password' => Hash::make($password)])->save();
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('admin.login')->with('status', 'Your password has been reset successfully. You can now log in.')
            : back()->withErrors(['email' => 'Unable to reset the password. Please try again.']);
    }
}