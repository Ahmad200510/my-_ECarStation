<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('admin') ?? $request->user('sanctum');
        $token = $request->bearerToken()
            ? PersonalAccessToken::findToken($request->bearerToken())
            : null;
        $apiTokenIsVerified = !$request->is('api/*') || (
            $user &&
            $token &&
            $token->tokenable_id === $user->getKey() &&
            $token->tokenable_type === $user->getMorphClass() &&
            $token->name === 'admin-api' &&
            $token->can('*')
        );

        if (
            !$user ||
            $user->status !== 'active' ||
            !$user->hasVerifiedEmail() ||
            !$user->hasAnyRole([
                'Administrator',
                'Station Manager',
                'Support Staff',
                'super-admin',
                'superadmin',
                'support-staff',
                'station-manager',
            ], 'admin') ||
            !$apiTokenIsVerified
        ) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Administrator authentication is required.',
                    'errors' => null,
                ], 403);
            }

            abort(403, 'Administrator authentication is required.');
        }

        return $next($request);
    }
}
