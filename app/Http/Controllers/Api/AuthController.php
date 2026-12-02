<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DeviceTokenService;
use App\Services\WhatsAppOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    private const TOKEN_LIFETIME_DAYS = 30;

    public function register(Request $request)
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:30', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $user = User::create($validated);
        $user->assignRole('ev-user');
        $verificationRequired = true;
        if ($user->phone) {
            $otp = $this->createOtp($user, 'phone-verification');
            if (!app(WhatsAppOtpService::class)->send($user->phone, $otp)) {
                Cache::forget($this->otpKey($user, 'phone-verification'));

                return $this->error('We could not send the verification code. Please request a new code.', 503);
            }
        } else {
            $user->sendEmailVerificationNotification();
            $verificationRequired = false;
        }

        return response()->json([
            'success' => true,
            'message' => $verificationRequired
                ? 'Account created. Verify your phone number to continue.'
                : 'Account created. Verify your email before signing in.',
            'data' => ['user' => $user, 'verification_required' => $verificationRequired],
        ], 201);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('phone', $validated['phone'])->first();
        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return $this->error('Invalid credentials.', 401);
        }

        if ($user->status !== 'active') {
            return $this->error('This account is not active.', 403);
        }

        if (!$user->hasRole('ev-user', 'admin')) {
            return $this->error('Use the administrator sign-in flow.', 403);
        }

        if (!$user->phone_verified_at) {
            $otp = $this->createOtp($user, 'phone-verification');
            if (!app(WhatsAppOtpService::class)->send($user->phone, $otp)) {
                Cache::forget($this->otpKey($user, 'phone-verification'));

                return $this->error('Phone verification is required, but the code could not be sent. Please try again.', 503);
            }

            return response()->json([
                'success' => true,
                'message' => 'Phone verification is required. A verification code has been sent.',
                'data' => ['verification_required' => true],
            ], 202);
        }

        $expiresAt = now()->addDays(self::TOKEN_LIFETIME_DAYS);
        $token = $user->createToken('mobile', ['*'], $expiresAt);

        return response()->json([
            'success' => true,
            'message' => 'Signed in.',
            'data' => [
                'token_type' => 'Bearer',
                'access_token' => $token->plainTextToken,
                'expires_at' => $expiresAt->toISOString(),
                'user' => $user,
            ],
        ]);
    }

    public function verifyOtp(Request $request)
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'otp' => ['required', 'digits:6'],
        ]);
        $user = User::where('phone', $validated['phone'])->first();
        if (!$user || !$user->hasRole('ev-user', 'admin')) {
            return $this->error('The verification code is invalid or expired.', 422);
        }

        if (!$this->verifyOtpCode($user, 'phone-verification', $validated['otp'])) {
            return $this->error('The verification code is invalid or expired.', 422);
        }

        $user->forceFill(['phone_verified_at' => now()])->save();

        return response()->json([
            'success' => true,
            'message' => 'Phone number verified.',
            'data' => ['user' => $user],
        ]);
    }

    public function resendOtp(Request $request)
    {
        $validated = $request->validate(['phone' => ['required', 'string', 'max:30']]);
        $user = User::where('phone', $validated['phone'])->first();
        if (!$user || !$user->hasRole('ev-user', 'admin')) {
            return response()->json([
                'success' => true,
                'message' => 'If the phone number belongs to an account requiring verification, a code will be sent.',
                'data' => null,
            ], 202);
        }
        if ($user->phone_verified_at) {
            return $this->error('The phone number is already verified.', 409);
        }

        $cooldownKey = 'otp-cooldown:' . hash('sha256', $user->phone);
        if (!Cache::add($cooldownKey, true, now()->addSeconds(60))) {
            return $this->error('Please wait before requesting another code.', 429);
        }

        $otp = $this->createOtp($user, 'phone-verification');
        if (!app(WhatsAppOtpService::class)->send($user->phone, $otp)) {
            Cache::forget($cooldownKey);
            Cache::forget($this->otpKey($user, 'phone-verification'));

            return $this->error('We could not send the verification code. Please try again.', 503);
        }

        return response()->json([
            'success' => true,
            'message' => 'A verification code has been sent.',
            'data' => null,
        ], 202);
    }

    public function forgotPassword(Request $request)
    {
        $validated = $request->validate(['phone' => ['required', 'string', 'max:30']]);
        $user = User::where('phone', $validated['phone'])->first();

        if ($user && $user->status === 'active' && $user->hasRole('ev-user', 'admin')) {
            $otp = $this->createOtp($user, 'password-reset');
            if (!app(WhatsAppOtpService::class)->send($user->phone, $otp)) {
                Cache::forget($this->otpKey($user, 'password-reset'));

                return $this->error('We could not send the password reset code. Please try again.', 503);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'If the phone number belongs to an account, a password reset code will be sent.',
            'data' => null,
        ], 202);
    }

    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        $user = User::where('phone', $validated['phone'])->first();
        if (!$user || !$user->hasRole('ev-user', 'admin')) {
            return $this->error('The verification code is invalid or expired.', 422);
        }
        if (!$this->verifyOtpCode($user, 'password-reset', $validated['otp'])) {
            return $this->error('The verification code is invalid or expired.', 422);
        }

        $user->update(['password' => $validated['password']]);
        $user->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Password reset successfully. Sign in with your new password.',
            'data' => null,
        ]);
    }

    public function requestEmailOtp(Request $request)
    {
        $validated = $request->validate(['email' => ['required', 'email']]);
        $email = mb_strtolower($validated['email']);
        $user = User::where('email', $email)->first();
        $key = hash('sha256', $email);
        $cooldownKey = "email-otp-cooldown:{$key}";

        if (!Cache::add($cooldownKey, true, now()->addSeconds(60))) {
            return $this->error('Please wait before requesting another code.', 429);
        }

        if ($user && !$user->hasVerifiedEmail()) {
            $code = (string) random_int(100000, 999999);
            Cache::put("email-otp:{$user->id}", [
                'hash' => Hash::make($code),
                'attempts' => 0,
            ], now()->addMinutes(5));

            Mail::raw("Your ECar Stations verification code is {$code}. It expires in 5 minutes.", function ($message) use ($email) {
                $message->to($email)->subject('ECar Stations verification code');
            });
        }

        return response()->json([
            'success' => true,
            'message' => 'If the address can receive a verification code, it will arrive shortly.',
            'data' => null,
        ], 202);
    }

    public function verifyEmailOtp(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
        ]);

        $user = User::where('email', mb_strtolower($validated['email']))->first();
        $cacheKey = $user ? "email-otp:{$user->id}" : null;
        $challenge = $cacheKey ? Cache::get($cacheKey) : null;

        if (!$user || !$challenge) {
            return $this->error('The verification code is invalid or expired.', 422);
        }

        if ($challenge['attempts'] >= 5) {
            Cache::forget($cacheKey);

            return $this->error('The verification attempt limit has been reached.', 429);
        }

        if (!Hash::check($validated['code'], $challenge['hash'])) {
            $challenge['attempts']++;
            Cache::put($cacheKey, $challenge, now()->addMinutes(5));

            return $this->error('The verification code is invalid or expired.', 422);
        }

        Cache::forget($cacheKey);
        $user->markEmailAsVerified();

        return response()->json([
            'success' => true,
            'message' => 'Email address verified.',
            'data' => ['user' => $user],
        ]);
    }

    public function resendEmailVerification(Request $request)
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return $this->error('The email address is already verified.', 409);
        }

        $user->sendEmailVerificationNotification();

        return response()->json([
            'success' => true,
            'message' => 'Verification email sent.',
            'data' => null,
        ], 202);
    }

    public function verifySignedEmail(Request $request, int $id, string $hash)
    {
        $user = User::findOrFail($id);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (!$user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return response()->json([
            'success' => true,
            'message' => 'Email address verified.',
            'data' => ['user' => $user],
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
            $token->tokenable_type === $request->user()->getMorphClass()
        ) {
            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Current token revoked.',
            'data' => null,
        ]);
    }

    public function logoutAll(Request $request)
    {
        $request->user()->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'All tokens revoked.',
            'data' => null,
        ]);
    }

    public function refresh(Request $request)
    {
        $user = $request->user();
        $currentToken = $request->bearerToken()
            ? PersonalAccessToken::findToken($request->bearerToken())
            : null;

        abort_unless(
            $currentToken &&
                $currentToken->tokenable_id === $user->getKey() &&
                $currentToken->tokenable_type === $user->getMorphClass(),
            401
        );

        $isAdmin = $user->hasAnyRole([
            'Administrator',
            'Station Manager',
            'Support Staff',
            'super-admin',
            'superadmin',
            'support-staff',
            'station-manager',
        ], 'admin');
        abort_if($isAdmin && $currentToken->name !== 'admin-api', 403);
        abort_if(!$isAdmin && !$user->hasRole('ev-user', 'admin'), 403);

        $expiresAt = $isAdmin
            ? now()->addHours(8)
            : now()->addDays(self::TOKEN_LIFETIME_DAYS);

        $tokenName = $isAdmin ? 'admin-api' : 'mobile';
        $newToken = $user->createToken($tokenName, ['*'], $expiresAt);
        $currentToken->delete();

        return response()->json([
            'success' => true,
            'message' => 'Token refreshed; the previous token has been revoked.',
            'data' => [
                'token_type' => 'Bearer',
                'access_token' => $newToken->plainTextToken,
                'expires_at' => $expiresAt->toISOString(),
            ],
        ]);
    }

    public function profile(Request $request)
    {
        return response()->json([
            'success' => true,
            'message' => null,
            'data' => ['user' => $request->user()->load('roles:id,name')],
        ]);
    }

    public function me(Request $request)
    {
        return $this->profile($request);
    }

    public function updateDeviceToken(Request $request, DeviceTokenService $deviceTokens)
    {
        $validated = $request->validate([
            'fcm_token' => ['present', 'nullable', 'string', 'max:4096'],
        ]);
        $user = $request->user();
        $token = $validated['fcm_token'] ?? null;

        if ($token === null) {
            if ($user->fcm_token) {
                $deviceTokens->remove($user, $user->fcm_token);
            }
        } else {
            $deviceTokens->register($user, $token, 'mobile');
        }

        return response()->json([
            'success' => true,
            'message' => 'Device token updated.',
            'data' => null,
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes', 'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'phone' => [
                'sometimes', 'required', 'string', 'max:30',
                Rule::unique('users', 'phone')->ignore($user->id),
            ],
        ]);

        if (isset($validated['email']) && $validated['email'] !== $user->email) {
            $validated['email_verified_at'] = null;
        }
        $phoneChanged = isset($validated['phone']) && $validated['phone'] !== $user->phone;
        if ($phoneChanged) {
            $validated['phone_verified_at'] = null;
        }

        $user->update($validated);

        if (array_key_exists('email', $validated) && !$user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }
        if ($phoneChanged) {
            $otp = $this->createOtp($user, 'phone-verification');
            if (!app(WhatsAppOtpService::class)->send($user->phone, $otp)) {
                Cache::forget($this->otpKey($user, 'phone-verification'));

                return $this->error('Phone number updated, but we could not send its verification code. Request a new code.', 503);
            }
        }

        return response()->json([
            'success' => true,
            'message' => $phoneChanged
                ? 'Profile updated. Verify the new phone number before signing in again.'
                : 'Profile updated.',
            'data' => ['user' => $user->refresh(), 'verification_required' => $phoneChanged],
        ]);
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        if (!Hash::check($validated['current_password'], $request->user()->password)) {
            return $this->error('The current password is incorrect.', 422);
        }

        $request->user()->update(['password' => $validated['password']]);
        $request->user()->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Password changed. Sign in again with a new token.',
            'data' => null,
        ]);
    }

    private function error(string $message, int $status)
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => null,
        ], $status);
    }

    private function createOtp(User $user, string $purpose): string
    {
        $code = (string) random_int(100000, 999999);
        Cache::put($this->otpKey($user, $purpose), [
            'hash' => Hash::make($code),
            'attempts' => 0,
        ], now()->addMinutes(10));

        return $code;
    }

    private function verifyOtpCode(User $user, string $purpose, string $code): bool
    {
        $key = $this->otpKey($user, $purpose);
        $challenge = Cache::pull($key);
        if (!$challenge || $challenge['attempts'] >= 5) {
            return false;
        }
        if (!Hash::check($code, $challenge['hash'])) {
            $challenge['attempts']++;
            if ($challenge['attempts'] < 5) {
                Cache::put($key, $challenge, now()->addMinutes(10));
            }

            return false;
        }

        return true;
    }

    private function otpKey(User $user, string $purpose): string
    {
        return "otp:{$purpose}:{$user->id}";
    }
}
