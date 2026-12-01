<?php

namespace App\Services\Hr;

use App\Models\Employee;
use App\Models\LeaveAllowance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\TimeOff;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Services\ActivityLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Leave requests, approvals and yearly balances. Approved leave feeds workload through time_off. */
class Leaves
{
    /** The person's working days in the range (their days or the company schedule of each date, minus public holidays). */
    public static function workingDays(User $user, CarbonInterface $from, CarbonInterface $to): int
    {
        $days = 0;
        for ($d = Carbon::parse($from); $d->lte($to); $d->addDay()) {
            $days += Schedule::isWorkDay($user, $d) ? 1 : 0;
        }

        return $days;
    }

    /** [from, to] of the balance period containing $date: the month for monthly types, else the year. @return array{0: Carbon, 1: Carbon} */
    public static function window(LeaveType $type, CarbonInterface $date): array
    {
        $d = Carbon::parse($date);

        return $type->period === 'monthly' ? [$d->copy()->startOfMonth(), $d->copy()->endOfMonth()] : [$d->copy()->startOfYear(), $d->copy()->endOfYear()];
    }

    public static function allowance(User $user, LeaveType $type, int $year): ?float
    {
        $o = LeaveAllowance::where(['user_id' => $user->id, 'leave_type_id' => $type->id, 'year' => $year])->value('days');

        return $o !== null ? (float) $o : $type->days_per_year;
    }

    /**
     * Per type for the period containing $on (its month for monthly types, its year otherwise):
     * allowance, used (approved), pending, remaining (null = unlimited). Hour types count hours.
     * With "deduct lateness" on, late minutes of the month count as used on monthly types marked counts_lateness.
     *
     * @return list<array<string, mixed>>
     */
    public static function balances(User $user, CarbonInterface|int $on): array
    {
        $on = is_int($on) ? ($on === today()->year ? today() : Carbon::create($on, 12, 31)) : Carbon::parse($on);
        $deduct = Schedule::policy()['deduct_lateness'];

        return LeaveType::where('is_active', true)->orderBy('sort')->get()->map(function (LeaveType $t) use ($user, $on, $deduct) {
            [$from, $to] = self::window($t, $on);
            $mine = LeaveRequest::where('user_id', $user->id)->where('leave_type_id', $t->id)->whereIn('status', ['approved', 'pending'])
                ->whereDate('starts_on', '>=', $from)->whereDate('starts_on', '<=', $to)->get();
            $amount = fn ($rows) => $t->unit === 'hour' ? round($rows->sum('minutes') / 60, 2) : (float) $rows->sum('days');
            $used = $amount($mine->where('status', 'approved'));
            $pending = $amount($mine->where('status', 'pending'));
            $late = 0.0;
            if ($deduct && $t->counts_lateness && $t->period === 'monthly') {
                $days = Attendance::days(collect([$user]), $from, $to->copy()->min(today()))[$user->id] ?? [];
                $min = (int) collect($days)->sum(fn ($d) => $d['late_minutes'] + $d['early_minutes']); // lateness = late arrival + leaving early
                $late = $t->unit === 'hour' ? round($min / 60, 2) : round($min / max(1, Schedule::forDate($from)->dayMinutes()), 2);
            }
            $allow = self::allowance($user, $t, $on->year);

            return [
                'type_id' => $t->id, 'name' => $t->name, 'color' => $t->color, 'is_paid' => $t->is_paid, 'unit' => $t->unit, 'period' => $t->period,
                'window' => $t->period === 'monthly' ? $from->format('Y-m') : (string) $from->year,
                'allowance' => $allow, 'used' => round($used + $late, 2), 'late' => $late, 'pending' => $pending,
                'remaining' => $allow === null ? null : round($allow - $used - $late - $pending, 2),
            ];
        })->all();
    }

    /** @param array{leave_type_id: int, starts_on: string, ends_on?: ?string, start_time?: ?string, end_time?: ?string, reason?: ?string} $data */
    public static function request(User $user, array $data, User $by): LeaveRequest
    {
        if (! $user->keepsHours()) {
            throw ValidationException::withMessages(['leave_type_id' => 'المتعاقدون خارج نظام الإجازات.']);
        }
        $type = LeaveType::where('is_active', true)->findOrFail($data['leave_type_id']);
        $from = Carbon::parse($data['starts_on']);
        Payroll::assertMonthOpen($from, 'starts_on');
        Payroll::assertMonthOpen($data['ends_on'] ?? $from, 'ends_on');
        if ($type->unit === 'hour') {
            return self::requestHours($user, $type, $from, $data, $by);
        }
        $to = Carbon::parse($data['ends_on'] ?? $data['starts_on']);
        if ($to->lt($from)) {
            throw ValidationException::withMessages(['ends_on' => 'تاريخ النهاية قبل البداية.']);
        }
        if ($from->year !== $to->year) {
            throw ValidationException::withMessages(['ends_on' => 'قسّم الإجازة التي تعبر نهاية السنة إلى طلبين.']);
        }
        if ($type->period === 'monthly' && $from->format('Y-m') !== $to->format('Y-m')) {
            throw ValidationException::withMessages(['ends_on' => "رصيد «{$type->name}» شهري؛ قسّم الطلب على الأشهر."]);
        }
        // Day leave is whole days. Part of a day is an hourly leave type (its balance is in hours).
        $days = self::workingDays($user, $from, $to);
        if ($days === 0) {
            throw ValidationException::withMessages(['starts_on' => 'لا أيام عمل في هذه الفترة.']);
        }
        $days = (float) $days;
        $overlap = LeaveRequest::where('user_id', $user->id)->whereIn('status', ['pending', 'approved'])
            ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['starts_on' => 'لديك طلب إجازة يتداخل مع هذه الفترة.']);
        }
        $bal = collect(self::balances($user, $from))->firstWhere('type_id', $type->id);
        if ($bal && $bal['remaining'] !== null && $days > $bal['remaining']) {
            throw ValidationException::withMessages(['leave_type_id' => "الرصيد المتبقي من «{$type->name}» {$bal['remaining']} يوم، والطلب {$days}."]);
        }

        $r = LeaveRequest::create([
            'user_id' => $user->id, 'leave_type_id' => $type->id, 'starts_on' => $from, 'ends_on' => $to, 'days' => $days, 'reason' => $data['reason'] ?? null, 'status' => 'pending', 'created_by' => $by->id,
        ]);
        ActivityLogger::log('hr.leave_requested', $user, "طلب {$type->name} ({$days} يوم) من {$from->toDateString()}");
        self::notify(self::approvers($r), $r, 'hr.leave_requested', "طلب إجازة من {$user->name}: {$type->name} ({$days} يوم)", '/hr/leaves');

        return $r;
    }

    /**
     * What an unpaid day leave will cost in payroll days: its working days plus the weekends and holidays it bridges —
     * inside the range, or between it and another unpaid leave (pending or approved) right next to it.
     * Null for paid or hourly types (their weekends are never charged).
     *
     * @return array{days: int, charged: int, bridged: int}|null
     */
    public static function unpaidCharge(User $user, LeaveType $type, CarbonInterface|string $from, CarbonInterface|string $to): ?array
    {
        if ($type->is_paid || $type->unit === 'hour') {
            return null;
        }
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->startOfDay();
        $days = self::workingDays($user, $from, $to);
        $bridged = 0;
        for ($d = $from->copy(); $d->lt($to); $d->addDay()) {
            $bridged += Schedule::isWorkDay($user, $d) ? 0 : 1;
        }
        // Next to another unpaid leave: the non-working stretch between them is charged too.
        $unpaidOn = fn (string $date) => LeaveRequest::where('user_id', $user->id)->whereIn('status', ['pending', 'approved'])
            ->whereHas('type', fn ($q) => $q->where('is_paid', false)->where(fn ($q) => $q->whereNull('unit')->orWhere('unit', 'day')))
            ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->exists();
        foreach ([-1, 1] as $step) {
            $gap = 0;
            $x = ($step < 0 ? $from : $to)->copy()->addDays($step);
            while ($gap < 14 && ! Schedule::isWorkDay($user, $x)) {
                $gap++;
                $x->addDays($step);
            }
            if ($gap && $unpaidOn($x->toDateString())) {
                $bridged += $gap;
            }
        }

        return ['days' => $days, 'charged' => $days + $bridged, 'bridged' => $bridged];
    }

    /** An hourly permission (late arrival, leaving early, an errand) on one working day. @param array<string, mixed> $data */
    private static function requestHours(User $user, LeaveType $type, Carbon $day, array $data, User $by): LeaveRequest
    {
        $st = $data['start_time'] ?? null;
        $et = $data['end_time'] ?? null;
        if (! $st || ! $et || ! preg_match('/^\d{2}:\d{2}$/', $st) || ! preg_match('/^\d{2}:\d{2}$/', $et) || $et <= $st) {
            throw ValidationException::withMessages(['end_time' => 'حدّد وقتي البداية والنهاية (النهاية بعد البداية).']);
        }
        if (! Schedule::isWorkDay($user, $day)) {
            throw ValidationException::withMessages(['starts_on' => 'هذا اليوم ليس يوم عمل.']);
        }
        $minutes = (int) (Carbon::parse("2000-01-01 $st")->diffInMinutes(Carbon::parse("2000-01-01 $et")));
        $overlap = LeaveRequest::where('user_id', $user->id)->whereIn('status', ['pending', 'approved'])->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day)
            ->get()->contains(fn ($r) => $r->minutes === null || ($r->start_time < $et && $r->end_time > $st));
        if ($overlap) {
            throw ValidationException::withMessages(['starts_on' => 'لديك طلب يتداخل مع هذا الوقت.']);
        }
        $bal = collect(self::balances($user, $day))->firstWhere('type_id', $type->id);
        $hours = round($minutes / 60, 2);
        if ($bal && $bal['remaining'] !== null && $hours > $bal['remaining']) {
            throw ValidationException::withMessages(['leave_type_id' => "المتبقي من «{$type->name}» هذا ".($type->period === 'monthly' ? 'الشهر' : 'العام')." {$bal['remaining']} ساعة، والطلب {$hours}."]);
        }
        $r = LeaveRequest::create([
            'user_id' => $user->id, 'leave_type_id' => $type->id, 'starts_on' => $day, 'ends_on' => $day, 'start_time' => $st, 'end_time' => $et,
            'days' => 0, 'minutes' => $minutes, 'reason' => $data['reason'] ?? null, 'status' => 'pending', 'created_by' => $by->id,
        ]);
        ActivityLogger::log('hr.leave_requested', $user, "طلب {$type->name} يوم {$day->toDateString()} من $st إلى $et");
        self::notify(self::approvers($r), $r, 'hr.leave_requested', "طلب {$type->name} من {$user->name}: {$day->toDateString()} ({$st}–{$et})", '/hr/leaves');

        return $r;
    }

    /** Nobody decides on their own leave. All-scope approvers decide on anyone; assigned on the people they manage. */
    public static function canDecide(User $u, LeaveRequest $r): bool
    {
        if ($r->user_id === $u->id) {
            return false;
        }

        return match ($u->permissionScope('hr.approve_leave')) {
            'all' => true,
            'assigned' => Employee::managedUserIds($u)->contains($r->user_id),
            default => false,
        };
    }

    /** @return Collection<int, User> */
    public static function approvers(LeaveRequest $r): Collection
    {
        return User::where('is_active', true)->where('is_guest', false)->whereKeyNot($r->user_id)->get()->filter(function (User $u) use ($r) {
            if ($u->is_super_admin) {
                return ! User::where('is_active', true)->whereKeyNot($r->user_id)->whereHas('grants', fn ($q) => $q->where('permission', 'hr.approve_leave'))->exists();
            }

            return self::canDecide($u, $r);
        })->values();
    }

    public static function approve(LeaveRequest $r, User $by, ?string $note = null): void
    {
        abort_unless(self::canDecide($by, $r), 403);
        Payroll::assertMonthOpen($r->starts_on, 'status');
        Payroll::assertMonthOpen($r->ends_on, 'status');
        DB::transaction(function () use ($r, $by, $note) {
            // Under the lock: approving twice would add the time off (and take the balance) twice.
            RowLock::refresh($r);
            if ($r->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'الطلب ليس بانتظار الاعتماد.']);
            }
            $r->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
            if ($r->type->unit === 'hour') {
                return; // an hourly permission does not remove a day of capacity
            }
            TimeOff::create([
                'user_id' => $r->user_id, 'leave_request_id' => $r->id, 'starts_on' => $r->starts_on, 'ends_on' => $r->ends_on,
                'type' => $r->type->kind, 'note' => $r->type->name, 'created_by' => $by->id,
            ]);
        });
        ActivityLogger::log('hr.leave_approved', $r->user, "اعتماد {$r->type->name} لـ {$r->user->name}");
        self::notify(collect([$r->user]), $r, 'hr.leave_decided', "اعتُمدت إجازتك: {$r->type->name} من {$r->starts_on->toDateString()}", '/self/leave');
    }

    public static function reject(LeaveRequest $r, User $by, string $note): void
    {
        abort_unless(self::canDecide($by, $r), 403);
        RowLock::run($r, function () use ($r, $by, $note) {
            if ($r->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'الطلب ليس بانتظار الاعتماد.']);
            }
            $r->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
        });
        ActivityLogger::log('hr.leave_rejected', $r->user, "رفض {$r->type->name} لـ {$r->user->name}");
        self::notify(collect([$r->user]), $r, 'hr.leave_decided', "رُفض طلب إجازتك: {$note}", '/self/leave');
    }

    /** The requester withdraws a pending request or an approved one not yet started; an approver cancels any approved leave. */
    public static function cancel(LeaveRequest $r, User $by): void
    {
        $own = $r->user_id === $by->id;
        $ok = match ($r->status) {
            'pending' => $own || self::canDecide($by, $r),
            'approved' => ($own && $r->starts_on->gt(today())) || self::canDecide($by, $r),
            default => false,
        };
        if (! $ok) {
            throw ValidationException::withMessages(['status' => 'لا يمكن إلغاء هذا الطلب.']);
        }
        DB::transaction(function () use ($r) {
            $r->timeOff()->delete();
            $r->update(['status' => 'cancelled']);
        });
        ActivityLogger::log('hr.leave_cancelled', $r->user, "إلغاء {$r->type->name} لـ {$r->user->name}");
        if (! $own) {
            self::notify(collect([$r->user]), $r, 'hr.leave_decided', "أُلغيت إجازتك: {$r->type->name} من {$r->starts_on->toDateString()}", '/self/leave');
        }
    }

    /** @param Collection<int, User> $to */
    private static function notify(Collection $to, LeaveRequest $r, string $kind, string $title, string $url): void
    {
        foreach ($to as $u) {
            $u->notify(new TaskNotification(['kind' => $kind, 'title' => $title, 'url' => $url, 'leave_request_id' => $r->id]));
        }
    }
}
