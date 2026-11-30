<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\Mail\NotificationPrefs;
use Illuminate\Notifications\Notification;

/**
 * Sends an in-app notification by email too when the person chose «بريد فوري» for its group.
 * (The «ملخص يومي» choice is read from the notifications table by mail:digest.) Never breaks the action that notified.
 */
class OutboxChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toArray')) {
            return;
        }
        try {
            if (! NotificationPrefs::mailable($notifiable)) {
                return;
            }
            $data = $notification->toArray($notifiable);
            if (NotificationPrefs::channelFor($notifiable, (string) ($data['kind'] ?? 'other')) === 'mail') {
                NotificationPrefs::mailNow($notifiable, $data);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
