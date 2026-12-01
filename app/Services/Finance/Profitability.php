<?php

namespace App\Services\Finance;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Services\Tasks\TimeTracking;
use Illuminate\Database\Eloquent\Builder;

/**
 * Profit = revenue − costs, all in USD at each document's own rate:
 *   revenue     = issued invoices, net of tax (what the agency earns; tax is passed on)
 *   collected   = what clients paid against those invoices
 *   expenses    = approved expenses
 *   labor       = logged hours × the person's hourly cost at the time
 * Used for a project here, and per client / service / employee by the reports (step 5).
 */
class Profitability
{
    /** @return array<string, mixed> */
    public static function project(Project $p): array
    {
        $invoices = Invoice::with('items')->where('project_id', $p->id)->where('status', 'issued')->get();
        // Expenses carried by this project: its own, and the shares loaded onto it at approval.
        $expenses = Expense::with(['category:id,name,kind', 'costAllocations'])->approved()->carriedBy('project_id', $p->id)->get();
        $part = fn (Expense $e) => round($e->amountInBase() * $e->shareOf('project_id', $p->id), 2);
        $labor = TimeTracking::totals(TimeEntry::where('project_id', $p->id));
        // Hours cost what the month's salary makes them cost (idle time is carried by the work done).
        $entries = TimeEntry::where('project_id', $p->id)->whereNotNull('ended_at')->get(['id', 'user_id', 'started_at', 'minutes', 'cost_rate']);
        $labor['cost'] = LaborCost::total($entries);

        return self::summarize($invoices, $expenses, $labor, $part) + [
            'value' => $p->budgetInBase(), // agreed value with the client
            'estimated' => $entries->isNotEmpty() && LaborCost::estimated($entries->max('started_at')->toDateString()),
            'by_category' => $expenses->groupBy('category_id')->map(fn ($rows) => [
                'name' => $rows->first()->category?->name, 'kind' => $rows->first()->category?->kind,
                'usd' => round($rows->sum($part), 2),
            ])->sortByDesc('usd')->values()->all(),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Invoice>  $invoices
     * @param  \Illuminate\Support\Collection<int, Expense>  $expenses
     * @param  array{cost: float, minutes: int, uncosted_minutes: int}  $labor
     * @return array<string, mixed>
     */
    /**
     * project() for many projects in a fixed number of queries (reports list every project).
     * Same figures per project; without `by_category`.
     *
     * @param  iterable<Project>  $projects
     * @return array<int, array<string, mixed>> keyed by project id
     */
    public static function projects(iterable $projects): array
    {
        $projects = collect($projects)->keyBy('id');
        $ids = $projects->keys()->all();
        if (! $ids) {
            return [];
        }
        $invoices = Invoice::with('items')->whereIn('project_id', $ids)->where('status', 'issued')->get()->groupBy('project_id');
        $collected = PaymentAllocation::whereIn('invoice_id', $invoices->flatten()->pluck('id'))->with('invoice:id,project_id,fx_rate')->get()
            ->groupBy(fn ($a) => $a->invoice?->project_id)
            ->map(fn ($rows) => round($rows->sum(fn ($a) => (float) $a->amount / max((float) ($a->invoice?->fx_rate ?: 1), 0.000001)), 2));
        $expenses = Expense::with(['category:id,name,kind', 'costAllocations'])->approved()
            ->where(fn ($w) => $w->where(fn ($x) => $x->whereIn('expenses.project_id', $ids)->whereDoesntHave('costAllocations'))
                ->orWhereHas('costAllocations', fn ($a) => $a->whereIn('project_id', $ids)))->get();
        // Plain rows (thousands of entries; model casts per row cost more than the sums).
        $entries = TimeEntry::whereIn('project_id', $ids)->whereNotNull('ended_at')->toBase()->get(['id', 'user_id', 'project_id', 'started_at', 'minutes', 'billable', 'cost_rate']);
        $cost = LaborCost::coster($entries); // one salary lookup for everyone
        $byProject = $entries->groupBy('project_id');

        // Each expense under the project(s) carrying it (its own, or its allocation rows).
        $carried = [];
        foreach ($expenses as $e) {
            $carriers = $e->costAllocations->isEmpty() ? [$e->project_id] : $e->costAllocations->pluck('project_id')->all();
            foreach (array_unique(array_filter($carriers)) as $pid) {
                $carried[$pid][] = $e;
            }
        }

        $out = [];
        foreach ($projects as $id => $p) {
            $part = fn (Expense $e) => round($e->amountInBase() * $e->shareOf('project_id', $id), 2);
            $mine = collect($carried[$id] ?? []);
            $rows = $byProject->get($id, collect());
            $labor = [
                'minutes' => (int) $rows->sum('minutes'), 'billable_minutes' => (int) $rows->filter(fn ($t) => (bool) $t->billable)->sum('minutes'),
                'uncosted_minutes' => (int) $rows->whereNull('cost_rate')->sum('minutes'),
                'cost' => round($rows->sum(fn ($t) => $cost($t)), 2),
            ];
            $out[$id] = self::summarize($invoices->get($id, collect()), $mine, $labor, $part, (float) ($collected[$id] ?? 0)) + [
                'value' => $p->budgetInBase(),
                'estimated' => $rows->isNotEmpty() && LaborCost::estimated(substr((string) $rows->max('started_at'), 0, 10)),
            ];
        }

        return $out;
    }

    public static function summarize($invoices, $expenses, array $labor, ?callable $part = null, ?float $collected = null): array
    {
        $revenue = round($invoices->sum(fn (Invoice $i) => self::netUsd($i)), 2);
        $invoiced = round($invoices->sum(fn (Invoice $i) => $i->totalInBase() ?? 0), 2);
        $collected ??= round(PaymentAllocation::whereIn('invoice_id', $invoices->pluck('id'))->with('invoice:id,fx_rate')->get()
            ->sum(fn ($a) => (float) $a->amount / max((float) ($a->invoice?->fx_rate ?: 1), 0.000001)), 2);
        $exp = round($expenses->sum($part ?? fn (Expense $e) => $e->amountInBase()), 2);
        $cost = round($exp + $labor['cost'], 2);
        $profit = round($revenue - $cost, 2);

        return [
            'revenue' => $revenue, 'invoiced' => $invoiced, 'collected' => $collected, 'outstanding' => round($invoiced - $collected, 2),
            'expenses' => $exp, 'labor' => $labor['cost'], 'labor_minutes' => $labor['minutes'], 'uncosted_minutes' => $labor['uncosted_minutes'],
            'cost' => $cost, 'profit' => $profit, 'margin' => $revenue > 0 ? round($profit / $revenue * 100, 1) : null,
        ];
    }

    /** Invoice revenue in USD, net of tax. */
    public static function netUsd(Invoice $i): float
    {
        $t = $i->totals();
        $net = $i->total !== null ? (float) $i->total - $t['tax'] : $t['net'];

        return $i->toBase($net) ?? 0.0;
    }

    /** Approved expenses of a scope. */
    public static function expenses(?callable $scope = null): Builder
    {
        return Expense::approved()->when($scope, $scope);
    }
}
