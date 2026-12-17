<?php

namespace App\Services\Hr;

use App\Models\Employee;
use App\Models\HrChecklist;
use App\Models\HrChecklistItem;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NumberSequencer;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The single place that creates and changes HR records. */
class Employees
{
    /** Make sure every staff account (not guests) has an HR record with a number. */
    public static function syncMissing(): void
    {
        $missing = User::where('is_guest', false)->whereNotIn('id', Employee::withTrashed()->select('user_id'))->get(['id', 'created_at']);
        foreach ($missing as $u) {
            Employee::create(['user_id' => $u->id, 'status' => 'active', 'employee_no' => NumberSequencer::next('employee')]);
        }
    }

    /**
     * Current staff whose HR record $user may see through any of the given permissions (own / assigned / all).
     *
     * @param  list<string>  $perms
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function visibleUsers(User $user, array $perms = ['hr.view'], bool $hoursOnly = false): \Illuminate\Support\Collection
    {
        self::syncMissing();
        $ids = collect();
        foreach ($perms as $perm) {
            if ($user->permissionScope($perm)) {
                $ids = $ids->merge(Employee::query()->visibleTo($user, $perm)->pluck('user_id'));
            }
        }

        return User::whereIn('id', $ids->unique())->where('is_guest', false)
            ->whereIn('id', Employee::where('status', '!=', 'left')
                // Attendance and leave pages: contractors keep no working hours.
                ->when($hoursOnly, fn ($q) => $q->where(fn ($w) => $w->whereNull('employment_type')->orWhere('employment_type', '!=', 'freelancer')))->select('user_id'))
            ->orderBy('name')->get(['id', 'name', 'capacity_hours', 'work_days', 'last_seen_at']);
    }

    /**
     * New person: a user account (no permissions; login only if $canLogin) plus the HR record.
     *
     * @param  array{name: string, email: string, phone?: ?string}  $account
     * @param  array<string, mixed>  $profile
     */
    public static function create(array $account, array $profile, bool $canLogin, bool $onboarding, User $by, bool $canSalary): Employee
    {
        return DB::transaction(function () use ($account, $profile, $canLogin, $onboarding, $by, $canSalary) {
            if (! $canSalary) {
                $profile = array_diff_key($profile, array_flip(Employee::SALARY_FIELDS));
            }
            // Without login the account gets a random password nobody knows; an admin can set one later.
            $user = User::create([
                'name' => $account['name'], 'email' => $account['email'], 'phone' => $account['phone'] ?? null,
                'password' => Str::password(24), 'is_active' => $canLogin,
            ]);
            if (array_key_exists('capacity_hours', $account)) {
                $user->forceFill(['capacity_hours' => $account['capacity_hours']])->save();
            }
            if (! empty($account['work_days'])) {
                Schedule::setUserDays($user, $account['work_days'], $account['work_days_from'] ?? ($profile['hire_date'] ?? null), $by->id);
            }
            $e = Employee::create($profile + [
                'user_id' => $user->id,
                'employee_no' => NumberSequencer::next('employee'),
                'status' => $onboarding ? 'onboarding' : 'active',
                'created_by' => $by->id,
            ]);
            ActivityLogger::log('hr.employee_created', $e, "إضافة الموظف {$user->name}");
            if ($onboarding) {
                self::startChecklist($e, 'onboarding', $by);
            }

            return $e;
        });
    }

    /** @param array<string, mixed> $profile */
    public static function update(Employee $e, array $account, array $profile, User $by, bool $canSalary): void
    {
        DB::transaction(function () use ($e, $account, $profile, $canSalary, $by) {
            if (! $canSalary) {
                $profile = array_diff_key($profile, array_flip(Employee::SALARY_FIELDS));
            }
            if (($profile['manager_id'] ?? null) !== null && (int) $profile['manager_id'] === $e->user_id) {
                throw ValidationException::withMessages(['manager_id' => 'لا يمكن أن يكون الموظف مديراً لنفسه.']);
            }
            $user = $e->user;
            // The sign-in address is the account itself: it changes here only for someone who could manage that account in «المستخدمون».
            if (isset($account['email']) && mb_strtolower((string) $account['email']) !== mb_strtolower((string) $user->email) && ! $user->administrableBy($by)) {
                throw ValidationException::withMessages(['email' => 'بريد الدخول لهذا الحساب يغيّره مدير النظام.']);
            }
            $user->fill(array_intersect_key($account, array_flip(['name', 'email', 'phone'])));
            if (array_key_exists('capacity_hours', $account)) {
                $user->forceFill(['capacity_hours' => $account['capacity_hours']]);
            }
            $userChanges = $user->isDirty() ? $user->getDirty() : [];
            $user->save();
            // Own working days are dated: the change applies from the given day, earlier days keep what they had.
            if (array_key_exists('work_days', $account)) {
                $before = $user->work_days;
                Schedule::setUserDays($user, $account['work_days'], $account['work_days_from'] ?? null, auth()->id());
                if ($before != $user->work_days) {
                    $userChanges['work_days'] = $user->work_days;
                }
            }
            $e->fill($profile)->save();
            $changes = ActivityLogger::diff($e);
            foreach (array_keys($userChanges) as $k) {
                $changes[$k] = ['to' => $userChanges[$k]];
            }
            foreach (Employee::SALARY_FIELDS as $k) {
                if (isset($changes[$k])) {
                    $changes[$k] = ['from' => '•••', 'to' => '•••'];
                }
            }
            if ($changes) {
                ActivityLogger::log('hr.employee_updated', $e, "تعديل ملف {$user->name}", $changes);
            }
        });
    }

    /** Create an onboarding/offboarding checklist from the template. One open checklist per kind. */
    public static function startChecklist(Employee $e, string $kind, User $by, ?CarbonInterface $base = null): HrChecklist
    {
        $tpl = config("hr.checklists.$kind") ?? abort(404);
        if ($e->checklists()->where('kind', $kind)->whereNull('completed_at')->exists()) {
            throw ValidationException::withMessages(['kind' => 'توجد قائمة مفتوحة من هذا النوع لهذا الموظف.']);
        }
        $base ??= Carbon::parse($kind === 'onboarding' ? ($e->hire_date ?? today()) : ($e->end_date ?? today()));

        return DB::transaction(function () use ($e, $kind, $tpl, $by, $base) {
            $c = $e->checklists()->create(['kind' => $kind, 'title' => $tpl['title'], 'created_by' => $by->id]);
            foreach ($tpl['items'] as $i => [$title, $owner, $offset]) {
                $c->items()->create(['title' => $title, 'owner' => $owner, 'due_date' => $base->copy()->addDays($offset)->toDateString(), 'sort' => $i]);
            }
            if ($e->status !== 'left') {
                $e->update(['status' => $kind]);
            }
            ActivityLogger::log("hr.{$kind}_started", $e, ($kind === 'onboarding' ? 'بدء تهيئة ' : 'بدء إجراءات مغادرة ').$e->user->name);

            return $c;
        });
    }

    public static function addItem(HrChecklist $c, string $title, string $owner, ?string $due): HrChecklistItem
    {
        $item = $c->items()->create(['title' => $title, 'owner' => $owner, 'due_date' => $due, 'sort' => (int) $c->items()->max('sort') + 1]);
        if ($c->completed_at) {
            $c->update(['completed_at' => null]);
        }

        return $item;
    }

    /** Tick or untick an item; the checklist completes (and onboarding ends) when every item is done. */
    public static function toggle(HrChecklistItem $item, bool $done, User $by): void
    {
        $item->update($done ? ['done_at' => now(), 'done_by' => $by->id] : ['done_at' => null, 'done_by' => null]);
        $c = $item->checklist;
        $complete = ! $c->items()->whereNull('done_at')->exists();
        if ($complete && ! $c->completed_at) {
            $c->update(['completed_at' => now()]);
            ActivityLogger::log("hr.{$c->kind}_completed", $c->employee, "اكتملت قائمة «{$c->title}»");
            if ($c->kind === 'onboarding' && $c->employee->status === 'onboarding') {
                $c->employee->update(['status' => 'active']);
            }
        } elseif (! $complete && $c->completed_at) {
            $c->update(['completed_at' => null]);
        }
    }

    /** Last working day: the person leaves, their account stops logging in. */
    public static function terminate(Employee $e, string $endDate, string $reason, User $by): void
    {
        if ($e->user_id === $by->id) {
            throw ValidationException::withMessages(['end_date' => 'لا يمكنك إنهاء خدمتك بنفسك.']);
        }
        if ($e->user->is_super_admin) {
            throw ValidationException::withMessages(['end_date' => 'أزل صفة المدير العام عن الحساب أولاً.']);
        }
        DB::transaction(function () use ($e, $endDate, $reason) {
            // The person works through their last day: the account stops the morning after it (hr:offboard, daily).
            $past = Carbon::parse($endDate)->lt(today());
            $e->update(['status' => $past ? 'left' : 'offboarding', 'end_date' => $endDate, 'end_reason' => $reason]);
            if ($past) {
                $e->user->update(['is_active' => false]);
            }
            ActivityLogger::log('hr.employee_left', $e, ($past ? 'انتهاء خدمة ' : 'تحديد آخر يوم عمل لـ ')."{$e->user->name}", ['end_date' => $endDate, 'reason' => $reason]);
        });
    }

    /** Daily, in the morning: people whose last day has passed leave, and their login stops. */
    public static function offboardDue(): int
    {
        $n = 0;
        foreach (Employee::with('user')->where('status', '!=', 'left')->whereNotNull('end_date')->whereDate('end_date', '<', today())->get() as $e) {
            if (! $e->user || $e->user->is_super_admin) {
                continue;
            }
            $e->update(['status' => 'left']);
            $e->user->update(['is_active' => false]);
            \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $e->user_id)->delete();
            ActivityLogger::log('hr.employee_left', $e, "انتهت خدمة {$e->user->name} وأُوقف دخوله");
            $n++;
        }

        return $n;
    }

    public static function reinstate(Employee $e): void
    {
        $e->update(['status' => 'active', 'end_date' => null, 'end_reason' => null]);
        $e->user->update(['is_active' => true]);
        ActivityLogger::log('hr.employee_reinstated', $e, "إعادة {$e->user->name} إلى العمل");
    }
}
