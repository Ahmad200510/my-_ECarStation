<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\PersonalAccessToken;

class AdminAuthController extends Controller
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

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $user = User::where('email', $validated['email'])->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return $this->error('Invalid credentials.', 401);
        }

        if (
            $user->status !== 'active' ||
            !$user->hasAnyRole(self::ADMIN_ROLES, 'admin')
        ) {
            return $this->error('This account is not authorized for administrator access.', 403);
        }

        if (!$user->hasVerifiedEmail()) {
            return $this->error('Administrator email verification is required.', 403);
        }

        $expiresAt = now()->addHours(8);
        $token = $user->createToken('admin-api', ['*'], $expiresAt);

        return response()->json([
            'success' => true,
            'message' => 'Administrator authenticated.',
            'data' => [
                'token_type' => 'Bearer',
                'access_token' => $token->plainTextToken,
                'expires_at' => $expiresAt->toISOString(),
                'user' => $user,
            ],
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $validated = $request->validate(['email' => ['required', 'email']]);
        $user = User::where('email', $validated['email'])->first();

        if ($user && $user->status === 'active' && $user->hasAnyRole(self::ADMIN_ROLES, 'admin')) {
            Password::sendResetLink(['email' => $validated['email']]);
        }

        return response()->json([
            'success' => true,
            'message' => 'If the address belongs to an administrator account, a reset link will be sent.',
            'data' => null,
        ], 202);
    }

    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        $user = User::where('email', $validated['email'])->first();
        if (!$user || !$user->hasAnyRole(self::ADMIN_ROLES, 'admin')) {
            return $this->error('The password reset link is invalid or expired.', 422);
        }

        $status = Password::reset(
            $validated,
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password])->save();
                $user->tokens()->delete();
            }
        );
        if ($status !== Password::PASSWORD_RESET) {
            return $this->error('The password reset link is invalid or expired.', 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Password reset successfully.',
            'data' => null,
        ]);
    }

    public function logout(Request $request)
    {
        $token = $request->bearerToken()
            ? PersonalAccessToken::findToken($request->bearerToken())
            : null;
        if (
            $token instanceof PersonalAccessToken &&
            $token->tokenable_id === $request->user()->getKey() &&
            $token->tokenable_type === $request->user()->getMorphClass() &&
            $token->name === 'admin-api'
        ) {
            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Administrator token revoked.',
            'data' => null,
        ]);
    }

    public function me(Request $request)
    {
        return response()->json([
            'success' => true,
            'message' => null,
            'data' => ['user' => $request->user()->load('roles:id,name')],
        ]);
    }

    public function requestEmailVerification(Request $request)
    {
        $validated = $request->validate(['email' => ['required', 'email']]);
        $user = User::where('email', $validated['email'])->first();

        if (
            $user &&
            $user->status === 'active' &&
            !$user->hasVerifiedEmail() &&
            $user->hasAnyRole(self::ADMIN_ROLES, 'admin')
        ) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json([
            'success' => true,
            'message' => 'If the address belongs to an administrator account, a verification link will be sent.',
            'data' => null,
        ], 202);
    }

    private function error(string $message, int $status)
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => null,
        ], $status);
    }
}
