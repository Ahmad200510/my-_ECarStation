<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DeviceTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FcmController extends Controller
{
    public function storeToken(Request $request, DeviceTokenService $deviceTokens): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
            'device_type' => ['nullable', 'string', 'max:32'],
        ]);

        $device = $deviceTokens->register(
            $user,
            $validated['token'],
            $validated['device_type'] ?? null
        );

        return response()->json([
            'success' => true,
            'status' => 'stored',
            'data' => [
                'device_id' => $device->getKey(),
                'device_type' => $device->device_type,
            ],
        ]);
    }

    public function destroyToken(Request $request, DeviceTokenService $deviceTokens): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
        ]);

        $removed = $deviceTokens->remove($user, $validated['token']);

        return response()->json([
            'success' => true,
            'status' => $removed ? 'removed' : 'not_found',
            'data' => null,
        ]);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
