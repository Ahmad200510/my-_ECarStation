<?php

namespace App\Notifications;

use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PlatformEventNotification extends Notification
{
    use Queueable;

    public function __construct(
        private string $title,
        private string $body,
        private string $event,
        private array $payload = [],
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->messageData();
    }

    public function toArray(object $notifiable): array
    {
        return $this->messageData();
    }

    public function toFcm(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'data' => ['event' => $this->event] + $this->payload,
        ];
    }

    private function messageData(): array
    {
        return [
            'title' => $this->title,
            'message' => $this->body,
            'type' => $this->event,
            'data' => $this->payload,
        ];
    }
}
