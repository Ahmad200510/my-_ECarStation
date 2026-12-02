<?php

namespace App\Notifications\Channels;

use App\Jobs\SendFcmNotification;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class FcmChannel
{
    public function send(User $notifiable, Notification $notification): void
    {
        $message = $notification->toFcm($notifiable);
        $this->sendToUser(
            $notifiable,
            $message['title'],
            $message['body'],
            $message['data'] ?? []
        );

        User::query()
            ->whereHas('roles', fn ($query) => $query
                ->where('guard_name', 'admin')
                ->whereIn('name', ['super-admin', 'superadmin']))
            ->whereHas('deviceTokens')
            ->where('id', '<>', $notifiable->getKey())
            ->get()
            ->each(fn (User $superAdmin) => $this->sendToUser(
                $superAdmin,
                $message['title'],
                $message['body'],
                $message['data'] ?? []
            ));
    }

    private function sendToUser(User $user, string $title, string $body, array $data): void
    {
        if (! $user->deviceTokens()->exists()) {
            Log::warning('FCM notification skipped because the recipient has no registered devices.', [
                'user_id' => $user->getKey(),
            ]);

            return;
        }

        SendFcmNotification::dispatch($user->getKey(), $title, $body, $data);
    }
}
