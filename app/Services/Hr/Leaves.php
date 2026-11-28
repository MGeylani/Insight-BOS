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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Leave requests, approvals and yearly balances. Approved leave feeds workload through time_off. */
class Leaves
{
    /** The person's working days in the range (their work_days; public holidays are not modelled). */
    public static function workingDays(User $user, CarbonInterface $from, CarbonInterface $to): int
    {
        $days = 0;
        $work = $user->workDays();
        for ($d = Carbon::parse($from); $d->lte($to); $d->addDay()) {
            $days += in_array($d->dayOfWeek, $work, true) ? 1 : 0;
        }

        return $days;
    }

    public static function allowance(User $user, LeaveType $type, int $year): ?float
    {
        $o = LeaveAllowance::where(['user_id' => $user->id, 'leave_type_id' => $type->id, 'year' => $year])->value('days');

        return $o !== null ? (float) $o : $type->days_per_year;
    }

    /** Per type: allowance, used (approved), pending, remaining (null = unlimited). @return list<array<string, mixed>> */
    public static function balances(User $user, int $year): array
    {
        $req = LeaveRequest::where('user_id', $user->id)->whereIn('status', ['approved', 'pending'])->whereYear('starts_on', $year)->get()->groupBy('leave_type_id');

        return LeaveType::where('is_active', true)->orderBy('sort')->get()->map(function (LeaveType $t) use ($user, $year, $req) {
            $mine = $req[$t->id] ?? collect();
            $allow = self::allowance($user, $t, $year);
            $used = (float) $mine->where('status', 'approved')->sum('days');
            $pending = (float) $mine->where('status', 'pending')->sum('days');

            return [
                'type_id' => $t->id, 'name' => $t->name, 'color' => $t->color, 'is_paid' => $t->is_paid,
                'allowance' => $allow, 'used' => $used, 'pending' => $pending,
                'remaining' => $allow === null ? null : round($allow - $used - $pending, 1),
            ];
        })->all();
    }

    /** @param array{leave_type_id: int, starts_on: string, ends_on: string, half_day?: bool, reason?: ?string} $data */
    public static function request(User $user, array $data, User $by): LeaveRequest
    {
        $type = LeaveType::where('is_active', true)->findOrFail($data['leave_type_id']);
        $from = Carbon::parse($data['starts_on']);
        $to = Carbon::parse($data['ends_on']);
        $half = (bool) ($data['half_day'] ?? false);
        if ($to->lt($from)) {
            throw ValidationException::withMessages(['ends_on' => 'تاريخ النهاية قبل البداية.']);
        }
        if ($half && ! $from->equalTo($to)) {
            throw ValidationException::withMessages(['half_day' => 'نصف اليوم لطلب يوم واحد فقط.']);
        }
        if ($from->year !== $to->year) {
            throw ValidationException::withMessages(['ends_on' => 'قسّم الإجازة التي تعبر نهاية السنة إلى طلبين.']);
        }
        $days = self::workingDays($user, $from, $to);
        if ($days === 0) {
            throw ValidationException::withMessages(['starts_on' => 'لا أيام عمل في هذه الفترة.']);
        }
        $days = $half ? 0.5 : (float) $days;
        $overlap = LeaveRequest::where('user_id', $user->id)->whereIn('status', ['pending', 'approved'])
            ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['starts_on' => 'لديك طلب إجازة يتداخل مع هذه الفترة.']);
        }
        $bal = collect(self::balances($user, $from->year))->firstWhere('type_id', $type->id);
        if ($bal && $bal['remaining'] !== null && $days > $bal['remaining']) {
            throw ValidationException::withMessages(['leave_type_id' => "الرصيد المتبقي من «{$type->name}» {$bal['remaining']} يوم، والطلب {$days}."]);
        }

        $r = LeaveRequest::create([
            'user_id' => $user->id, 'leave_type_id' => $type->id, 'starts_on' => $from, 'ends_on' => $to, 'half_day' => $half,
            'days' => $days, 'reason' => $data['reason'] ?? null, 'status' => 'pending', 'created_by' => $by->id,
        ]);
        ActivityLogger::log('hr.leave_requested', $user, "طلب {$type->name} ({$days} يوم) من {$from->toDateString()}");
        self::notify(self::approvers($r), $r, 'hr.leave_requested', "طلب إجازة من {$user->name}: {$type->name} ({$days} يوم)", '/hr/leaves');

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
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'الطلب ليس بانتظار الاعتماد.']);
        }
        DB::transaction(function () use ($r, $by, $note) {
            $r->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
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
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'الطلب ليس بانتظار الاعتماد.']);
        }
        $r->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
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
