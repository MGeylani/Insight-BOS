<?php

namespace App\Services\Finance;

use App\Models\Employee;
use App\Models\TimeEntry;
use App\Support\Sql;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Model;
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
     * @param  Collection<int, TimeEntry|object>  $entries  finished entries (user_id, started_at, minutes, cost_rate): models or plain rows
     * @return \Closure(TimeEntry|object): float  cost of one entry in USD
     */
    public static function coster(Collection $entries): \Closure
    {
        // Stored values, not model attributes: reading a cast attribute (started_at as a date) tens of thousands
        // of times costs more than the arithmetic. Works on models and on plain rows alike.
        $raw = fn (object $t, string $k) => $t instanceof Model ? ($t->getAttributes()[$k] ?? null) : ($t->$k ?? null);
        $fallback = function (object $t) use ($raw) {
            $rate = $raw($t, 'cost_rate');

            return $rate !== null ? (int) $raw($t, 'minutes') * (float) $rate / 60 : 0.0;
        };
        if ($entries->isEmpty()) {
            return $fallback;
        }
        $salaries = Employee::withTrashed()->whereIn('user_id', $entries->map(fn ($t) => $raw($t, 'user_id'))->unique())->where('pay_type', 'monthly')
            ->whereNotNull('base_salary')->get(['user_id', 'base_salary', 'allowances', 'pay_currency'])->keyBy('user_id');
        if ($salaries->isEmpty()) {
            return $fallback;
        }
        $starts = $entries->map(fn ($t) => (string) $raw($t, 'started_at'));
        $from = Carbon::parse($starts->min())->startOfMonth();
        $to = Carbon::parse($starts->max())->endOfMonth();
        // Every finished minute those people logged in the months involved (not only the entries being costed),
        // summed per person and month by the database.
        $month = Sql::month('started_at');
        $logged = TimeEntry::whereIn('user_id', $salaries->keys())->whereNotNull('ended_at')->whereBetween('started_at', [$from, $to])
            ->toBase()->selectRaw("user_id, $month as ym, sum(minutes) as m")->groupByRaw("user_id, $month")->get()
            ->mapWithKeys(fn ($r) => [$r->user_id.'|'.$r->ym => (int) $r->m])->all();
        $perMinute = [];

        return function (object $t) use (&$perMinute, $salaries, $logged, $fallback, $raw) {
            $user = $raw($t, 'user_id');
            $s = $salaries->get($user);
            $k = $user.'|'.substr((string) $raw($t, 'started_at'), 0, 7);
            if (! $s || empty($logged[$k])) {
                return $fallback($t);
            }
            if (! isset($perMinute[$k])) {
                $month = (float) $s->base_salary + (float) $s->allowances;
                $rate = ($s->pay_currency ?: 'USD') === 'USD' ? 1.0
                    : (float) (\App\Services\ExchangeRates::rateFor($s->pay_currency, Carbon::parse(substr($k, -7).'-01')->endOfMonth()->min(today()))['rate'] ?? 1.0);
                $perMinute[$k] = $month / max($rate, 0.000001) / $logged[$k];
            }

            return (int) $raw($t, 'minutes') * $perMinute[$k];
        };
    }

    /** Total cost in USD of the entries, the salary way. @param Collection<int, TimeEntry> $entries */
    public static function total(Collection $entries): float
    {
        $cost = self::coster($entries);

        return round($entries->sum(fn (object $t) => $cost($t)), 2);
    }

    /** Does the period reach into the month still running (so its hours are not final)? */
    public static function estimated(string $to): bool
    {
        return $to >= today()->startOfMonth()->toDateString();
    }
}
