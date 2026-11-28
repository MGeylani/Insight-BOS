<?php

namespace App\Services;

use App\Models\CrmActivity;
use App\Models\Reminder;
use App\Notifications\ActivityReminder;
use App\Notifications\TaskNotification;
use Illuminate\Support\Facades\Cache;

/**
 * Turns due reminders into in-app notifications: personal task reminders and CRM activity reminders.
 * Runs from the scheduler (tasks:reminders every minute, crm:reminders every 5) and, as a fallback when the
 * server cron is missing or late, from the notification bell's poll at most once a minute (sweepIfIdle).
 */
class DueReminders
{
    public static function tasks(): int
    {
        $sent = 0;
        Reminder::due()->with(['user', 'task'])->chunkById(100, function ($rows) use (&$sent) {
            foreach ($rows as $r) {
                // Claim it first so a parallel run (cron + poll) never sends it twice.
                if (! Reminder::whereKey($r->id)->whereNull('sent_at')->update(['sent_at' => now()])) {
                    continue;
                }
                if ($r->user && $r->user->is_active) {
                    $task = $r->task && ! $r->task->trashed() ? $r->task : null;
                    $r->user->notify(new TaskNotification([
                        'kind' => 'task.reminder',
                        'title' => 'تذكير: '.($r->note ?: ($task ? $task->code().' · '.$task->title : 'تذكير')),
                        'body' => $task && $r->note ? $task->code().' · '.$task->title : null,
                        'task_id' => $task?->id,
                        'url' => $task ? "/tasks/{$task->id}" : '/my-work',
                    ]));
                    $sent++;
                }
            }
        });

        return $sent;
    }

    public static function crm(): int
    {
        $sent = 0;
        CrmActivity::dueReminders()->with('user')->chunkById(100, function ($rows) use (&$sent) {
            foreach ($rows as $activity) {
                if (! CrmActivity::whereKey($activity->id)->whereNull('reminded_at')->update(['reminded_at' => now()])) {
                    continue;
                }
                $recipient = $activity->user ?? $activity->creator;
                if ($recipient && $recipient->is_active) {
                    $recipient->notify(new ActivityReminder($activity));
                    $sent++;
                }
            }
        });

        return $sent;
    }

    /** Both kinds, at most once a minute across all requests. */
    public static function sweepIfIdle(): void
    {
        if (Cache::add('due-reminders:sweep', 1, 55)) {
            self::tasks();
            self::crm();
        }
    }
}
