<?php

namespace App\Services\Hr;

use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Project;
use App\Models\TimeEntry;
use Illuminate\Support\Carbon;

/**
 * Payroll cost by department, project and person over a range of months (USD, from the runs themselves).
 *
 *   cost = earnings − salary deductions (absence, unpaid leave, lateness, one-off deductions)
 *
 * Advance instalments are not taken off: they repay money already paid out. The department is the one on the line
 * (as it was that month). A person's cost goes to projects in proportion to the hours they logged that month
 * (the same rule as profitability: idle time is carried by the work done); hours on tasks with no project are
 * «أعمال داخلية», and a person who logged nothing that month is «بلا وقت مسجَّل».
 * Approved and paid runs count; drafts and runs awaiting approval only when asked.
 */
class PayrollCost
{
    public const INTERNAL = 'internal';

    public const UNLOGGED = 'unlogged';

    /** @return array<string, mixed> */
    public static function report(string $from, string $to, bool $drafts = false): array
    {
        $start = Carbon::parse("$from-01")->startOfMonth();
        $end = Carbon::parse("$to-01")->endOfMonth();
        $runs = PayrollRun::with(['lines.items', 'lines.user:id,name', 'lines.department:id,name'])
            ->whereBetween('period', [$start->toDateString(), $end->toDateString()])
            ->when(! $drafts, fn ($q) => $q->whereIn('status', ['approved', 'paid']))
            ->orderBy('period')->get();
        $lines = $runs->flatMap(fn (PayrollRun $r) => $r->lines->each->setRelation('run', $r));

        // Finished minutes per person, month and project.
        $minutes = [];
        if ($lines->isNotEmpty()) {
            TimeEntry::whereIn('user_id', $lines->pluck('user_id')->unique())->whereNotNull('ended_at')->where('minutes', '>', 0)
                ->whereBetween('started_at', [$start, $end])->get(['user_id', 'project_id', 'started_at', 'minutes'])
                ->each(function (TimeEntry $t) use (&$minutes) {
                    $k = $t->user_id.'|'.$t->started_at->format('Y-m');
                    $p = $t->project_id ?: self::INTERNAL;
                    $minutes[$k][$p] = ($minutes[$k][$p] ?? 0) + (int) $t->minutes;
                });
        }

        $blank = fn (array $extra = []) => $extra + ['people' => [], 'salary' => 0.0, 'bonus' => 0.0, 'commission' => 0.0, 'deductions' => 0.0, 'cost' => 0.0, 'net' => 0.0, 'minutes' => 0];
        $departments = [];
        $projects = [];
        $people = [];
        $months = [];
        $total = $blank();

        foreach ($lines as $line) {
            /** @var PayrollLine $line */
            $sum = fn (array $kinds) => (float) $line->items->whereIn('kind', $kinds)->sum('amount');
            $parts = [
                'salary' => $sum(['base', 'allowances']), 'bonus' => $sum(['bonus']), 'commission' => $sum(['commission']),
                'deductions' => $sum(['absence', 'unpaid_leave', 'lateness', 'deduction']), 'cost' => $line->cost(), 'net' => $line->net(),
            ];
            $month = $line->run->month();
            $logged = $minutes[$line->user_id.'|'.$month] ?? [];
            $all = array_sum($logged);

            $add = function (array &$row) use ($parts, $line, $all) {
                foreach ($parts as $k => $v) {
                    $row[$k] += $v;
                }
                $row['minutes'] += $all;
                $row['people'][$line->user_id] = true;
            };
            $dk = $line->department_id ?: 0;
            $departments[$dk] ??= $blank(['id' => $line->department_id, 'name' => $line->department?->name ?? 'بلا قسم']);
            $add($departments[$dk]);
            $people[$line->user_id] ??= $blank(['id' => $line->user_id, 'name' => $line->user?->name ?? '—', 'department' => $line->department?->name, 'projects' => []]);
            $add($people[$line->user_id]);
            $months[$month] ??= $blank(['month' => $month]);
            $add($months[$month]);
            $add($total);

            // The month's cost spread over what the hours went to.
            foreach ($all ? $logged : [self::UNLOGGED => 1] as $pk => $m) {
                $share = $all ? $m / $all : 1.0;
                $projects[$pk] ??= ['key' => $pk, 'cost' => 0.0, 'minutes' => 0, 'people' => []];
                $projects[$pk]['cost'] += $parts['cost'] * $share;
                $projects[$pk]['minutes'] += $all ? $m : 0;
                $projects[$pk]['people'][$line->user_id] = true;
                $people[$line->user_id]['projects'][$pk] = true;
            }
        }

        $names = Project::withTrashed()->with('client:id,name')->whereIn('id', array_filter(array_keys($projects), 'is_int'))->get()->keyBy('id');
        $round = function (array $row) {
            foreach (['salary', 'bonus', 'commission', 'deductions', 'cost', 'net'] as $k) {
                if (isset($row[$k])) {
                    $row[$k] = round($row[$k], 2);
                }
            }
            $row['people'] = count($row['people']);
            $row['hours'] = round($row['minutes'] / 60, 1);
            unset($row['minutes']);

            return $row;
        };
        $projectRows = collect($projects)->map(function ($p) use ($names, $round) {
            $proj = is_int($p['key']) ? $names->get($p['key']) : null;

            return $round([
                'id' => $proj?->id, 'name' => match (true) {
                    $p['key'] === self::INTERNAL => 'أعمال داخلية (مهام بلا مشروع)',
                    $p['key'] === self::UNLOGGED => 'بلا وقت مسجَّل',
                    default => $proj?->name ?? 'مشروع محذوف',
                }, 'client' => $proj?->client?->name, 'kind' => is_int($p['key']) ? 'project' : $p['key'],
            ] + $p);
        })->map(fn ($r) => collect($r)->except('key')->all())->sortByDesc('cost')->values()->all();

        $t = $round($total);

        return [
            'from' => $from, 'to' => $to, 'drafts' => $drafts,
            'runs' => $runs->map(fn (PayrollRun $r) => ['month' => $r->month(), 'status' => $r->status])->values()->all(),
            'totals' => $t,
            'departments' => collect($departments)->map($round)->sortByDesc('cost')->values()->all(),
            'projects' => $projectRows,
            'people' => collect($people)->map(fn ($p) => $round(['projects' => count($p['projects'])] + $p))->sortBy('name')->values()->all(),
            'months' => collect($months)->map($round)->sortKeys()->values()->all(),
        ];
    }
}
