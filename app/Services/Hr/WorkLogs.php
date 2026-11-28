<?php

namespace App\Services\Hr;

use App\Models\Employee;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkLog;
use App\Services\ActivityLogger;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** The daily work log: the person writes it (pre-filled from the day's time entries), the manager rates it. */
class WorkLogs
{
    /** The day's time entries, grouped per task. @return list<array{task: ?string, code: ?string, minutes: int}> */
    public static function entries(int $userId, string $date): array
    {
        return TimeEntry::with('task:id,title,client_id,seq')->where('user_id', $userId)->whereNotNull('ended_at')
            ->whereDate('started_at', $date)->get()->groupBy('task_id')
            ->map(fn ($g) => ['task' => $g->first()->task?->title, 'code' => $g->first()->task?->code(), 'minutes' => (int) $g->sum('minutes')])
            ->values()->all();
    }

    /** Suggested text: one line per task worked on that day. */
    public static function draft(int $userId, string $date): string
    {
        return collect(self::entries($userId, $date))->filter(fn ($e) => $e['task'])->map(fn ($e) => '• '.$e['task'])->implode("\n");
    }

    public static function save(User $user, string $date, string $summary, ?string $blockers): WorkLog
    {
        $d = Carbon::parse($date);
        if ($d->isAfter(today())) {
            throw ValidationException::withMessages(['date' => 'لا يمكن كتابة سجل ليوم لم يأتِ بعد.']);
        }
        $log = WorkLog::where('user_id', $user->id)->whereDate('date', $d->toDateString())->first()
            ?? new WorkLog(['user_id' => $user->id, 'date' => $d->toDateString()]);
        if ($log->rated_at) {
            throw ValidationException::withMessages(['summary' => 'قُيّم هذا السجل ولا يمكن تعديله.']);
        }
        $log->fill(['summary' => $summary, 'blockers' => $blockers])->save();

        return $log;
    }

    public static function canRate(User $u, WorkLog $log): bool
    {
        if ($log->user_id === $u->id) {
            return false;
        }

        return $u->permissionScope('hr.edit') === 'all' || Employee::managedUserIds($u)->contains($log->user_id);
    }

    public static function rate(WorkLog $log, User $by, int $rating, ?string $note): void
    {
        abort_unless(self::canRate($by, $log), 403);
        $log->update(['rating' => $rating, 'rating_note' => $note, 'rated_by' => $by->id, 'rated_at' => now()]);
        ActivityLogger::log('hr.work_log_rated', $log->user, "تقييم سجل {$log->user?->name} يوم {$log->date->toDateString()}: $rating/5");
    }
}
