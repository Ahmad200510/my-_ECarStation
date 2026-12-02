<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\FcmService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SendFcmNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [15, 60, 180];

    public function __construct(
        public int $userId,
        public string $title,
        public string $body,
        public array $data = [],
    ) {
        $this->afterCommit();
    }

    public function handle(FcmService $fcm): void
    {
        $user = User::query()->find($this->userId);

        if (! $user) {
            Log::notice('FCM job skipped because its recipient no longer exists.', [
                'user_id' => $this->userId,
            ]);

            return;
        }

        if (! $user->deviceTokens()->exists()) {
            Log::notice('FCM job skipped because the recipient has no registered devices.', [
                'user_id' => $user->getKey(),
            ]);

            return;
        }

        if (! $fcm->sendToUser($user, $this->title, $this->body, $this->data)) {
            throw new RuntimeException('FCM delivery failed for all registered devices.');
        }
    }
}
