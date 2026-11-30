<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * In-app notification (database channel; no queue on the server), also emailed through the outbox
 * when the person chose email for its group (App\Services\Mail\NotificationPrefs).
 * kind: task.assigned | task.mentioned | task.comment | task.comment_assigned | task.status | task.due | task.reminder
 */
class TaskNotification extends Notification
{
    /** @param array<string, mixed> $data */
    public function __construct(public array $data) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', \App\Notifications\Channels\OutboxChannel::class];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
