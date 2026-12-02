<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SessionStatusNotification extends Notification
{
    use Queueable;

    protected array $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    // نخزن الإشعار في قاعدة البيانات
    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'title'   => $this->data['title'],
            'message' => $this->data['message'],
            'type'    => $this->data['type'] ?? 'info', // مثل: charging_started, overstay_warning
        ];
    }
}
