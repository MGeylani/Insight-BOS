<?php

namespace App\Services\Tasks;

use App\Models\Task;
use App\Models\Timesheet;
use App\Models\TimeEntry;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Services\ActivityLogger;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Weekly timesheets (the week starts on the day set in the HR settings): submit, approve or reject; submitted and approved weeks are locked. */
class Timesheets
{
    public static function weekStart(Carbon|string $date): Carbon
    {
        return \App\Services\Hr\Schedule::weekStart($date);
    }

    public static function for(int $userId, Carbon|string $date): Timesheet
    {
        $start = self::weekStart($date)->toDateString();

        return Timesheet::where('user_id', $userId)->whereDate('week_start', $start)->first()
            ?? new Timesheet(['user_id' => $userId, 'week_start' => $start, 'status' => 'draft']);
    }

    /** Refuse changes to time in a submitted or approved week. */
    public static function assertOpen(int $userId, Carbon|string $date): void
    {
        $ts = Timesheet::where('user_id', $userId)->whereDate('week_start', self::weekStart($date)->toDateString())->first();
        if ($ts && $ts->isLocked()) {
            throw ValidationException::withMessages(['date' => 'أسبوع هذا القيد '.($ts->status === 'approved' ? 'معتمد' : 'مُرسل للاعتماد').'؛ اطلب إعادة فتحه لتعديله.']);
        }
    }

    public static function submit(User $user, Carbon|string $date, ?string $note = null): Timesheet
    {
        $ts = self::for($user->id, $date);
        if ($ts->isLocked()) {
            throw ValidationException::withMessages(['week' => 'الأسبوع مُرسل أو معتمد أصلاً.']);
        }
        $start = self::weekStart($date);
        if (TimeEntry::where('user_id', $user->id)->running()->whereBetween('started_at', [$start, $start->copy()->addDays(6)->endOfDay()])->exists()) {
            throw ValidationException::withMessages(['week' => 'أوقف المؤقت الجاري قبل إرسال الأسبوع.']);
        }
        $ts->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'note' => $note, 'decided_by' => null, 'decided_at' => null])->save();
        ActivityLogger::log('timesheets.submitted', $ts, "{$user->name} أرسل ساعات أسبوع {$ts->week_start->toDateString()} للاعتماد");
        // Nobody approves the system admin's week: it is approved as it is sent.
        if ($user->is_super_admin) {
            $ts->forceFill(['status' => 'approved', 'decided_by' => $user->id, 'decided_at' => now()])->save();
            ActivityLogger::log('timesheets.approve', $ts, "اعتُمد تلقائياً جدول ساعات مدير النظام لأسبوع {$ts->week_start->toDateString()}");

            return $ts;
        }
        foreach (self::approvers($user) as $approver) {
            {
                $approver->notify(new TaskNotification(['kind' => 'timesheet.submitted', 'title' => "{$user->name} أرسل جدول ساعات أسبوع {$ts->week_start->toDateString()}", 'url' => '/tasks/timesheets']));
            }
        }

        return $ts;
    }

    /** Active people who may approve this person's week. @return \Illuminate\Support\Collection<int, User> */
    public static function approvers(User $owner): \Illuminate\Support\Collection
    {
        return User::where('is_active', true)->where('is_guest', false)->whereKeyNot($owner->id)->orderBy('name')->get()
            ->filter(fn (User $a) => self::canApprove($a, $owner))->values();
    }

    /**
     * On the last working day of the week (16:00 by the scheduler): remind everyone who records time
     * and has not sent the week yet. One reminder per week.
     */
    public static function remindToSubmit(?Carbon $now = null): int
    {
        $now ??= now();
        if (! $now->isSameDay(\App\Services\Hr\Schedule::lastWorkDayOfWeek($now))) {
            return 0;
        }
        $start = self::weekStart($now);
        $sent = 0;
        // Everyone who records time, whether or not they logged anything this week (an empty week is worth a nudge too).
        foreach (User::where('is_active', true)->where('is_guest', false)->get() as $u) {
            if (! $u->hasPermission('tasks.track_time')) {
                continue;
            }
            $ts = Timesheet::where('user_id', $u->id)->whereDate('week_start', $start)->first();
            if ($ts?->isLocked()) {
                continue;
            }
            if ($u->notifications()->where('data->kind', 'timesheet.remind')->where('created_at', '>=', $start)->exists()) {
                continue;
            }
            $u->notify(new TaskNotification(['kind' => 'timesheet.remind', 'title' => 'آخر يوم في الأسبوع: راجع ساعاتك وأرسلها للاعتماد', 'url' => '/my-work/time?week='.$start->toDateString()]));
            $sent++;
        }

        return $sent;
    }

    public static function decide(Timesheet $ts, User $approver, string $decision, ?string $note = null): Timesheet
    {
        if ($decision === 'reopen') {
            $ts->forceFill(['status' => 'draft', 'decided_by' => $approver->id, 'decided_at' => now(), 'note' => $note ?? $ts->note])->save();
        } else {
            if ($ts->status !== 'submitted') {
                throw ValidationException::withMessages(['status' => 'يُعتمد أو يُرفض الأسبوع المُرسل فقط.']);
            }
            $ts->forceFill(['status' => $decision === 'approve' ? 'approved' : 'rejected', 'decided_by' => $approver->id, 'decided_at' => now(), 'note' => $note])->save();
        }
        $label = ['approve' => 'اعتُمد', 'reject' => 'رُفض', 'reopen' => 'أعيد فتح'][$decision];
        ActivityLogger::log("timesheets.$decision", $ts, "$label جدول ساعات {$ts->user?->name} لأسبوع {$ts->week_start->toDateString()}");
        $ts->user?->notify(new TaskNotification([
            'kind' => 'timesheet.'.$decision, 'title' => "$label جدول ساعاتك لأسبوع {$ts->week_start->toDateString()}".($note ? ": $note" : ''),
            'url' => '/my-work/time?week='.$ts->week_start->toDateString(),
        ]));

        return $ts;
    }

    /**
     * all: anyone except yourself; assigned: people on projects you manage; never your own week.
     */
    public static function canApprove(User $approver, User $owner): bool
    {
        if ($approver->id === $owner->id) {
            return false;
        }

        return match ($approver->permissionScope('tasks.approve_time')) {
            'all' => true,
            'assigned' => \App\Models\Project::where('manager_id', $approver->id)
                ->where(fn ($q) => $q->whereIn('id', fn ($w) => $w->select('project_id')->from('project_members')->where('user_id', $owner->id))
                    ->orWhereIn('id', TimeEntry::where('user_id', $owner->id)->whereNotNull('project_id')->select('project_id')))->exists(),
            default => false,
        };
    }

    /** @return array<string, mixed> */
    public static function payload(Timesheet $ts): array
    {
        return [
            'id' => $ts->id, 'status' => $ts->status, 'status_label' => Timesheet::STATUSES[$ts->status] ?? $ts->status,
            'submitted_at' => $ts->submitted_at?->toIso8601String(), 'decided_by' => $ts->decider?->name,
            'decided_at' => $ts->decided_at?->toIso8601String(), 'note' => $ts->note, 'locked' => $ts->isLocked(),
        ];
    }
}
