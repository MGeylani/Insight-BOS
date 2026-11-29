<?php

namespace App\Services\Finance;

use App\Models\Employee;
use App\Models\TimeEntry;
use Illuminate\Support\Collection;

/**
 * What an hour really costs in project and client profitability: the person's month (basic salary + allowances)
 * divided by the hours they logged that month, so idle time is carried by the work that was done.
 * People without a monthly salary (hourly, per task, or no salary entered) keep the hourly cost stored on each entry.
 * The current month is an estimate until it ends. The P&L does not use this: salaries are an expense there.
 */
class LaborCost
{
    /**
     * @param  Collection<int, TimeEntry>  $entries  finished entries (user_id, started_at, minutes, cost_rate)
     * @return \Closure(TimeEntry): float  cost of one entry in USD
     */
    public static function coster(Collection $entries): \Closure
    {
        $fallback = fn (TimeEntry $t) => $t->cost_rate !== null ? $t->minutes * (float) $t->cost_rate / 60 : 0.0;
        if ($entries->isEmpty()) {
            return $fallback;
        }
        $salaries = Employee::withTrashed()->whereIn('user_id', $entries->pluck('user_id')->unique())->where('pay_type', 'monthly')
            ->whereNotNull('base_salary')->get(['user_id', 'base_salary', 'allowances', 'pay_currency'])->keyBy('user_id');
        if ($salaries->isEmpty()) {
            return $fallback;
        }
        $from = $entries->min('started_at')->copy()->startOfMonth();
        $to = $entries->max('started_at')->copy()->endOfMonth();
        // Every finished minute those people logged in the months involved (not only the entries being costed).
        $logged = [];
        TimeEntry::whereIn('user_id', $salaries->keys())->whereNotNull('ended_at')->whereBetween('started_at', [$from, $to])
            ->get(['user_id', 'started_at', 'minutes'])->each(function (TimeEntry $t) use (&$logged) {
                $k = $t->user_id.'|'.$t->started_at->format('Y-m');
                $logged[$k] = ($logged[$k] ?? 0) + (int) $t->minutes;
            });
        $perMinute = [];

        return function (TimeEntry $t) use (&$perMinute, $salaries, $logged, $fallback) {
            $s = $salaries->get($t->user_id);
            $k = $t->user_id.'|'.$t->started_at->format('Y-m');
            if (! $s || empty($logged[$k])) {
                return $fallback($t);
            }
            if (! isset($perMinute[$k])) {
                $month = (float) $s->base_salary + (float) $s->allowances;
                $rate = ($s->pay_currency ?: 'USD') === 'USD' ? 1.0
                    : (float) (\App\Services\ExchangeRates::rateFor($s->pay_currency, $t->started_at->copy()->endOfMonth()->min(today()))['rate'] ?? 1.0);
                $perMinute[$k] = $month / max($rate, 0.000001) / $logged[$k];
            }

            return $t->minutes * $perMinute[$k];
        };
    }

    /** Total cost in USD of the entries, the salary way. @param Collection<int, TimeEntry> $entries */
    public static function total(Collection $entries): float
    {
        $cost = self::coster($entries);

        return round($entries->sum(fn (TimeEntry $t) => $cost($t)), 2);
    }

    /** Does the period reach into the month still running (so its hours are not final)? */
    public static function estimated(string $to): bool
    {
        return $to >= today()->startOfMonth()->toDateString();
    }
}
