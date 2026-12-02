<?php

namespace App\Services;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;
use Kreait\Laravel\Firebase\Facades\Firebase;
use Throwable;

class FcmService
{
    public function sendToUser(User $user, string $title, string $body, array $data = []): bool
    {
        $devices = $user->deviceTokens()->get(['fcm_token', 'token_hash']);
        if ($devices->isEmpty()) {
            Log::warning('FCM delivery skipped because the user has no registered devices.', [
                'user_id' => $user->getKey(),
            ]);

            return false;
        }

        $credentials = config('services.firebase.credentials');
        if (! $credentials) {
            Log::warning('FCM delivery skipped because Firebase credentials are not configured.', [
                'user_id' => $user->getKey(),
            ]);

            return false;
        }

        $isWindowsAbsolutePath = strlen($credentials) > 2
            && ctype_alpha($credentials[0])
            && $credentials[1] === ':'
            && in_array($credentials[2], ['\\', '/'], true);
        $credentialsPath = str_starts_with($credentials, DIRECTORY_SEPARATOR) || $isWindowsAbsolutePath
            ? $credentials
            : base_path($credentials);
        if (! is_file($credentialsPath)) {
            Log::error('FCM delivery failed because the configured credentials file does not exist.', [
                'path' => $credentialsPath,
            ]);

            return false;
        }

        try {
            $project = config('firebase.default', 'app');
            config(["firebase.projects.{$project}.credentials" => $credentialsPath]);
            $messaging = Firebase::messaging();
            $payload = [];
            foreach ($data as $key => $value) {
                if (is_scalar($value)) {
                    $payload[(string) $key] = (string) $value;
                }
            }

            $message = CloudMessage::new()
                ->withNotification(Notification::create($title, $body))
                ->withData($payload);
            $successCount = 0;
            $failureCount = 0;
            $invalidTokens = [];

            foreach (array_chunk($devices->pluck('fcm_token')->all(), 500) as $tokens) {
                $report = $messaging->sendMulticast($message, $tokens);
                $successCount += $report->successes()->count();
                $failureCount += $report->failures()->count();
                $invalidTokens = array_merge(
                    $invalidTokens,
                    $report->invalidTokens(),
                    $report->unknownTokens()
                );
            }

            if ($invalidTokens !== []) {
                $this->removeInvalidTokens($invalidTokens);
            }

            Log::info('FCM multicast delivery completed.', [
                'user_id' => $user->getKey(),
                'device_count' => $devices->count(),
                'success_count' => $successCount,
                'failure_count' => $failureCount,
                'removed_token_count' => count(array_unique($invalidTokens)),
            ]);

            return $successCount > 0;
        } catch (Throwable $exception) {
            Log::error('FCM notification delivery failed.', [
                'user_id' => $user->getKey(),
                'exception' => get_class($exception),
            ]);

            return false;
        }
    }

    public function sendToDashboardUser(User $user, string $title, string $body): bool
    {
        return $this->sendToUser($user, $title, $body);
    }

    private function removeInvalidTokens(array $tokens): void
    {
        $tokenHashes = array_values(array_unique(array_map(
            static fn (string $token): string => hash('sha256', $token),
            $tokens
        )));
        $invalidDevices = DeviceToken::query()
            ->whereIn('token_hash', $tokenHashes)
            ->get(['user_id', 'fcm_token']);

        if ($invalidDevices->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($tokenHashes, $invalidDevices): void {
            DeviceToken::query()->whereIn('token_hash', $tokenHashes)->delete();

            foreach ($invalidDevices->groupBy('user_id') as $userId => $devices) {
                $user = User::withTrashed()->find($userId);
                if (! $user || ! $devices->contains('fcm_token', $user->fcm_token)) {
                    continue;
                }

                $replacementToken = $user->deviceTokens()
                    ->orderByDesc('updated_at')
                    ->value('fcm_token');
                $user->forceFill(['fcm_token' => $replacementToken])->save();
            }
        });
    }
}
