<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Services\Push\PushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendPushNotification implements ShouldQueue
{
    use Queueable;

    // Повтор отправил бы пуш повторно тем, кому он уже ушёл.
    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $notificationId)
    {
    }

    public function handle(PushService $push): void
    {
        $notification = Notification::find($this->notificationId);

        if (! $notification || $notification->status !== Notification::STATUS_PENDING) {
            return;
        }

        $notification->update(['status' => Notification::STATUS_SENDING]);

        $stats = $push->send($notification);

        $notification->update([
            'status' => ($stats['devices'] > 0 && $stats['success'] === 0)
                ? Notification::STATUS_FAILED
                : Notification::STATUS_SENT,
            'sent_at' => now(),
            'devices_count' => $stats['devices'],
            'success_count' => $stats['success'],
            'failure_count' => $stats['failure'],
        ]);
    }

    public function failed(Throwable $e): void
    {
        Notification::whereKey($this->notificationId)->update(['status' => Notification::STATUS_FAILED]);
    }
}
