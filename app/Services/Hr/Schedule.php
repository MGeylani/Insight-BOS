<?php

namespace App\Services\Hr;

use App\Models\Holiday;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Working time: the dated company schedule, public holidays, per-person working days, and the HR policy switches.
 * Everything is read from the database and changed from /hr/settings.
 */
class Schedule
{
    /** Cached for the current request/app instance; dropped whenever a schedule or holiday changes. */
    private static function memo(string $key, callable $load): mixed
    {
        $app = app();
        if (! $app->bound($key)) {
            $app->instance($key, $load());
        }

        return $app->make($key);
    }

    public static function flush(): void
    {
        app()->forgetInstance('hr.schedules');
        app()->forgetInstance('hr.holidays');
        app()->forgetInstance('hr.user_schedules');
    }

    /** @return Collection<int, WorkSchedule> newest first */
    public static function all(): Collection
    {
        return self::memo('hr.schedules', fn () => WorkSchedule::orderByDesc('effective_from')->get());
    }

    /** The schedule in force on a date (a fallback when none is stored). */
    public static function forDate(CarbonInterface|string|null $date = null): WorkSchedule
    {
        $d = Carbon::parse($date ?? today())->toDateString();

        return self::all()->first(fn (WorkSchedule $s) => $s->effective_from->toDateString() <= $d)
            ?? self::all()->last()
            ?? new WorkSchedule(['work_days' => config('tasks.work_days'), 'start_time' => '09:00', 'end_time' => '17:00', 'grace_minutes' => 15]);
    }

    public static function holiday(CarbonInterface|string $date): ?string
    {
        $d = Carbon::parse($date)->toDateString();
        return self::memo('hr.holidays', fn () => Holiday::orderBy('starts_on')->get())->first(fn (Holiday $h) => $h->starts_on->toDateString() <= $d && $h->ends_on->toDateString() >= $d)?->name;
    }

    /** A person's working days on a date: their own days if set, else the company's. @return list<int> */
    public static function workDays(?User $user, CarbonInterface|string|null $date = null): array
    {
        if ($user) {
            $d = Carbon::parse($date ?? today())->toDateString();
            // The person's own dated days: the row in force on the date (an empty row = back to the company's days).
            $own = self::memo('hr.user_schedules', fn () => \App\Models\UserSchedule::orderByDesc('effective_from')->get()->groupBy('user_id'))
                ->get($user->id)?->first(fn ($s) => $s->effective_from->toDateString() <= $d);
            if ($own && $own->work_days) {
                return array_map('intval', $own->work_days);
            }
            // No dated row at all: the days kept on the account (records older than the dated schedule).
            if (! $own && $user->work_days && ! \App\Models\UserSchedule::where('user_id', $user->id)->exists()) {
                return array_map('intval', $user->work_days);
            }
        }

        return array_map('intval', self::forDate($date)->work_days);
    }

    /**
     * Set a person's own working days from a date (null/empty = the company's days from that date).
     * users.work_days mirrors what is in force today, for lists.
     *
     * @param  list<int>|null  $days
     */
    public static function setUserDays(User $user, ?array $days, CarbonInterface|string|null $from = null, ?int $by = null): void
    {
        $from = Carbon::parse($from ?? today())->toDateString();
        $days = array_values(array_unique(array_map('intval', $days ?? [])));
        sort($days);
        $has = \App\Models\UserSchedule::where('user_id', $user->id)->exists();
        if ($days || $has) {
            $row = \App\Models\UserSchedule::where('user_id', $user->id)->whereDate('effective_from', $from)->first() ?? new \App\Models\UserSchedule(['user_id' => $user->id, 'effective_from' => $from]);
            $row->fill(['work_days' => $days, 'created_by' => $by])->save();
        }
        self::flush();
        $now = self::userRows($user)->first(fn ($s) => $s->effective_from->toDateString() <= today()->toDateString());
        $user->forceFill(['work_days' => $now && $now->work_days ? $now->work_days : null])->save();
    }

    /** @return Collection<int, \App\Models\UserSchedule> newest first */
    public static function userRows(User $user): Collection
    {
        return \App\Models\UserSchedule::where('user_id', $user->id)->orderByDesc('effective_from')->get();
    }

    /** A working day for this person: one of their days and not a public holiday. */
    public static function isWorkDay(?User $user, CarbonInterface|string $date): bool
    {
        return in_array(Carbon::parse($date)->dayOfWeek, self::workDays($user, $date), true) && self::holiday($date) === null;
    }

    /** First day of the working week (0 = Sunday … 6 = Saturday). A setting; the agency's week starts on Sunday. */
    public static function weekStartDay(): int
    {
        return max(0, min(6, (int) Setting::get('hr.week_start', 0)));
    }

    public static function weekStart(CarbonInterface|string|null $date = null): Carbon
    {
        return Carbon::parse($date ?? today())->startOfWeek(self::weekStartDay())->startOfDay();
    }

    public static function weekEnd(CarbonInterface|string|null $date = null): Carbon
    {
        return self::weekStart($date)->addDays(6)->endOfDay();
    }

    /** The last company working day of the week that holds $date. */
    public static function lastWorkDayOfWeek(CarbonInterface|string|null $date = null): Carbon
    {
        $start = self::weekStart($date);
        $days = self::workDays(null, $start);
        for ($i = 6; $i >= 0; $i--) {
            $d = $start->copy()->addDays($i);
            if (in_array($d->dayOfWeek, $days, true)) {
                return $d;
            }
        }

        return $start->copy()->addDays(6);
    }

    /** Policy switches (all off by default). @return array<string, mixed> */
    public static function policy(): array
    {
        return [
            // Late arrival made up by staying until the scheduled hours are worked is not counted as late.
            'late_compensation' => (bool) Setting::get('hr.late_compensation', false),
            // Late minutes are taken from the monthly permission balance (leave types marked "counts lateness").
            'deduct_lateness' => (bool) Setting::get('hr.deduct_lateness', false),
            // Check-in/out must share the device location (never restricted to the office).
            'require_location' => (bool) Setting::get('hr.require_location', false),
            'week_start' => self::weekStartDay(),
            'office_ips' => array_values(array_filter((array) Setting::get('hr.office_ips', []))),
        ];
    }
}
