<?php

namespace App\Services\Reports;

use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * One report in the reports module. A report declares its filters and builds a result in one shape,
 * so a single page, a single Excel writer and a single PDF template show every report:
 *
 *   [
 *     'summary'  => [['label' => …, 'value' => …, 'format' => 'int|money|hours|percent|days|text', 'tone' => 'good|bad|null', 'hint' => ?]],
 *     'sections' => [[
 *         'key' => …, 'title' => …, 'note' => ?,
 *         'columns' => [['key' => …, 'label' => …, 'format' => …, 'link' => ?row key holding the url]],
 *         'rows' => [[…]], 'totals' => [[…]]|null,
 *     ]],
 *     'notes' => [string, …],
 *   ]
 *
 * Money is USD (each document at its own rate), hours are numbers of hours (one decimal), percentages 0–100.
 * Data is scoped by the report's own module permission (tasks.view, hr.view…), the same way its pages are.
 */
abstract class Report
{
    /** Group on the reports page: work | sales | team | assets. */
    public const GROUPS = ['work' => 'العمل', 'sales' => 'المبيعات', 'team' => 'الفريق', 'assets' => 'الأصول'];

    abstract public function key(): string;

    abstract public function label(): string;

    abstract public function group(): string;

    abstract public function description(): string;

    abstract public function allowed(User $u): bool;

    /**
     * Filter definitions. Types:
     *   ['type' => 'period', 'default' => 'month|quarter|year', 'unit' => 'day|month']
     *   ['type' => 'select', 'key' => …, 'label' => …, 'options' => [value => label], 'default' => ?, 'all' => ?label for «any»]
     *
     * @return list<array<string, mixed>>
     */
    abstract public function filters(User $u): array;

    /** @param array<string, mixed> $p @return array<string, mixed> */
    abstract public function build(array $p, User $u): array;

    /** Longest period in days (heavy reports). */
    public function maxDays(): ?int
    {
        return null;
    }

    /**
     * Request input → clean parameters: the period, and each select only from its options.
     *
     * @param  array<string, mixed>  $input
     * @param  list<array<string, mixed>>|null  $filters
     * @return array<string, mixed>
     */
    public function params(array $input, User $u, ?array $filters = null): array
    {
        $p = [];
        foreach ($filters ?? $this->filters($u) as $f) {
            if ($f['type'] === 'period') {
                $p += $this->period($input, $f);
            } else {
                $v = (string) ($input[$f['key']] ?? '');
                $p[$f['key']] = array_key_exists($v, $f['options']) && $v !== '' ? $v : ($f['default'] ?? null);
            }
        }

        return $p;
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $f @return array{from: string, to: string} */
    private function period(array $input, array $f): array
    {
        $months = ($f['unit'] ?? 'day') === 'month';
        $parse = function ($v, bool $end) use ($months): ?Carbon {
            if (! is_string($v) || $v === '') {
                return null;
            }
            try {
                if ($months) {
                    $d = Carbon::createFromFormat('!Y-m', substr($v, 0, 7));

                    return $end ? $d->endOfMonth() : $d;
                }

                return Carbon::createFromFormat('!Y-m-d', $v);
            } catch (\Throwable) {
                return null;
            }
        };
        [$dFrom, $dTo] = match ($f['default'] ?? 'month') {
            'quarter' => [today()->firstOfQuarter(), today()],
            'year' => [today()->startOfYear(), today()],
            'last_month' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            default => [today()->startOfMonth(), today()],
        };
        $from = $parse($input['from'] ?? null, false) ?? $dFrom;
        $to = $parse($input['to'] ?? null, true) ?? ($months ? $dTo->copy()->endOfMonth() : $dTo);
        if ($to->lt($from)) {
            [$from, $to] = [$months ? $to->copy()->startOfMonth() : $to, $months ? $from->copy()->endOfMonth() : $from];
        }
        if ($this->maxDays() && $from->diffInDays($to) >= $this->maxDays()) {
            $to = $from->copy()->addDays($this->maxDays() - 1);
        }

        return $months
            ? ['from' => $from->format('Y-m'), 'to' => $to->format('Y-m')]
            : ['from' => $from->toDateString(), 'to' => $to->toDateString()];
    }

    /** The filters as text, for the PDF and Excel header. @param array<string, mixed> $p @param list<array<string, mixed>> $filters @return list<string> */
    public function describe(array $p, array $filters): array
    {
        $out = [];
        foreach ($filters as $f) {
            if ($f['type'] === 'period') {
                $out[] = "من {$p['from']} إلى {$p['to']}";
            } else {
                // A select shows when it narrows the report (or always, like the grouping).
                $v = $p[$f['key']] ?? null;
                if ($v !== null && isset($f['options'][$v]) && ($v !== ($f['default'] ?? null) || ! empty($f['always']))) {
                    $out[] = "{$f['label']}: {$f['options'][$v]}";
                }
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- filter options

    /** @return array<string, string> */
    protected static function clientOptions(): array
    {
        return Client::orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all();
    }

    /** @return array<string, string> */
    protected static function projectOptions(User $u): array
    {
        return Project::visibleTo($u)->orderByDesc('id')->get(['id', 'number', 'name'])
            ->mapWithKeys(fn ($p) => [(string) $p->id => $p->name])->all();
    }

    /** Staff accounts (no guests or portal accounts). @return array<string, string> */
    protected static function peopleOptions(): array
    {
        return User::where('is_guest', false)->where('is_active', true)->orderBy('name')->pluck('name', 'id')
            ->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all();
    }

    /** @return array<string, string> */
    protected static function departmentOptions(): array
    {
        return Department::orderBy('sort')->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all();
    }

    // ---------------------------------------------------------------- helpers

    protected static function hours(int|float $minutes): float
    {
        return round($minutes / 60, 1);
    }

    protected static function pct(int|float $part, int|float $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }

    /** @param list<array<string, mixed>> $columns @param list<array<string, mixed>> $rows */
    protected static function section(string $key, string $title, array $columns, array $rows, ?array $totals = null, ?string $note = null): array
    {
        return array_filter(['key' => $key, 'title' => $title, 'columns' => $columns, 'rows' => array_values($rows), 'totals' => $totals, 'note' => $note], fn ($v) => $v !== null);
    }

    protected static function col(string $key, string $label, string $format = 'text', ?string $link = null): array
    {
        return array_filter(['key' => $key, 'label' => $label, 'format' => $format, 'link' => $link]);
    }

    protected static function stat(string $label, mixed $value, string $format = 'int', ?string $tone = null, ?string $hint = null): array
    {
        return array_filter(['label' => $label, 'value' => $value, 'format' => $format, 'tone' => $tone, 'hint' => $hint], fn ($v) => $v !== null) + ['value' => null];
    }

    /** Sum the numeric columns of the rows. @param list<array<string, mixed>> $rows @param list<string> $keys */
    protected static function sum(array $rows, array $keys, array $base = []): array
    {
        foreach ($keys as $k) {
            $base[$k] = round(array_sum(array_map(fn ($r) => (float) ($r[$k] ?? 0), $rows)), 2);
        }

        return $base;
    }
}
