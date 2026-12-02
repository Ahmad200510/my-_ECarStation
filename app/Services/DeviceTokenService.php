<?php

namespace App\Services;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DeviceTokenService
{
    public function register(User $user, string $token, ?string $deviceType = null): DeviceToken
    {
        $token = trim($token);
        if ($token === '') {
            throw new InvalidArgumentException('An FCM token cannot be empty.');
        }

        $tokenHash = hash('sha256', $token);

        return DB::transaction(function () use ($user, $token, $tokenHash, $deviceType): DeviceToken {
            $existing = DeviceToken::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($existing && (int) $existing->user_id !== (int) $user->getKey()) {
                User::withTrashed()
                    ->whereKey($existing->user_id)
                    ->where('fcm_token', $existing->fcm_token)
                    ->update(['fcm_token' => null]);
            }

            $deviceType ??= $existing?->device_type;
            $now = now();

            DeviceToken::query()->upsert(
                [[
                    'user_id' => $user->getKey(),
                    'fcm_token' => $token,
                    'token_hash' => $tokenHash,
                    'device_type' => $deviceType,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['token_hash'],
                ['user_id', 'fcm_token', 'device_type', 'updated_at']
            );

            $user->forceFill(['fcm_token' => $token])->save();

            return DeviceToken::query()->where('token_hash', $tokenHash)->firstOrFail();
        });
    }

    public function remove(User $user, string $token): bool
    {
        $token = trim($token);
        if ($token === '') {
            return false;
        }

        return DB::transaction(function () use ($user, $token): bool {
            $device = DeviceToken::query()
                ->where('user_id', $user->getKey())
                ->where('token_hash', hash('sha256', $token))
                ->first();

            if (! $device) {
                if ($user->fcm_token === $token) {
                    $user->forceFill(['fcm_token' => null])->save();
                }

                return false;
            }

            $device->delete();

            if ($user->fcm_token === $token) {
                $replacementToken = $user->deviceTokens()
                    ->orderByDesc('updated_at')
                    ->value('fcm_token');
                $user->forceFill(['fcm_token' => $replacementToken])->save();
            }

            return true;
        });
    }
}
