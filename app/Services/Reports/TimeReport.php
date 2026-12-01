<?php

namespace App\Services\Reports;

use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Finance\LaborCost;
use Illuminate\Database\Eloquent\Builder;

/**
 * Logged time in the period by person, project, client, task or month: hours on client projects and internal
 * hours (tasks with no project). The hours' cost (salary-based, as in profitability) for those who see internal costs.
 * Entries the person may see: all with tasks.view «الكل»; otherwise their own, and with «المسند إليه» the projects they belong to.
 */
class TimeReport extends Report
{
    public const GROUP_BY = ['user' => 'الموظف', 'project' => 'المشروع', 'client' => 'العميل', 'task' => 'المهمة', 'month' => 'الشهر'];

    public function key(): string
    {
        return 'time';
    }

    public function label(): string
    {
        return 'الوقت المسجَّل';
    }

    public function group(): string
    {
        return 'work';
    }

    public function description(): string
    {
        return 'الساعات المسجّلة حسب الموظف أو المشروع أو العميل أو المهمة أو الشهر، وما ذهب منها لمشاريع العملاء وما كان عملاً داخلياً.';
    }

    public function allowed(User $u): bool
    {
        return $u->hasPermission('tasks.view');
    }

    public function filters(User $u): array
    {
        return [
            ['type' => 'period', 'default' => 'month'],
            ['type' => 'select', 'key' => 'group', 'label' => 'حسب', 'options' => self::GROUP_BY, 'default' => 'user', 'always' => true],
            ['type' => 'select', 'key' => 'client', 'label' => 'العميل', 'options' => self::clientOptions(), 'all' => 'كل العملاء'],
            ['type' => 'select', 'key' => 'project', 'label' => 'المشروع', 'options' => self::projectOptions($u), 'all' => 'كل المشاريع'],
            ['type' => 'select', 'key' => 'user', 'label' => 'الموظف', 'options' => self::peopleOptions(), 'all' => 'كل الموظفين'],
        ];
    }

    /** Finished entries the person may see. */
    public static function visible(User $u): Builder
    {
        $q = TimeEntry::query()->whereNotNull('ended_at');
        $scope = $u->permissionScope('tasks.view');
        if ($scope === 'all') {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('time_entries.user_id', $u->id)
            ->when($scope === 'assigned', fn ($w) => $w->orWhereIn('time_entries.project_id', Task::projectsOf($u))));
    }

    public function build(array $p, User $u): array
    {
        $entries = self::visible($u)
            ->whereBetween('started_at', [$p['from'].' 00:00:00', $p['to'].' 23:59:59'])
            ->when($p['client'], fn ($q, $v) => $q->where('client_id', $v))
            ->when($p['project'], fn ($q, $v) => $q->where('project_id', $v))
            ->when($p['user'], fn ($q, $v) => $q->where('user_id', $v))
            ->get(['id', 'user_id', 'task_id', 'project_id', 'client_id', 'started_at', 'minutes', 'cost_rate']);
        $costs = $u->seesCosts();
        $cost = $costs ? LaborCost::coster($entries) : null;

        $key = fn (TimeEntry $e) => match ($p['group']) {
            'project' => $e->project_id ?: 0,
            'client' => $e->client_id ?: 0,
            'task' => $e->task_id ?: 0,
            'month' => $e->started_at->format('Y-m'),
            default => $e->user_id,
        };
        $rows = $entries->groupBy($key)->map(fn ($g, $k) => [
            'key' => $k,
            'hours' => self::hours($g->sum('minutes')),
            'project_hours' => self::hours($g->whereNotNull('project_id')->sum('minutes')),
            'internal_hours' => self::hours($g->whereNull('project_id')->sum('minutes')),
            'people' => $g->pluck('user_id')->unique()->count(),
            'entries' => $g->count(),
            'cost' => $cost ? round($g->sum(fn ($e) => $cost($e)), 2) : null,
        ]);
        $labels = $this->labels($p['group'], $rows->keys()->all());
        $rows = $rows->map(fn ($r) => ['label' => $labels[$r['key']][0], 'url' => $labels[$r['key']][1]] + $r)
            ->sortBy($p['group'] === 'month' ? [['key', 'asc']] : [['hours', 'desc']])->values();
        $limited = $p['group'] === 'task' && $rows->count() > 300;

        $totalMin = (int) $entries->sum('minutes');
        $projectMin = (int) $entries->whereNotNull('project_id')->sum('minutes');
        $columns = [
            self::col('label', self::GROUP_BY[$p['group']], 'text', 'url'),
            self::col('hours', 'الساعات', 'hours'),
            self::col('project_hours', 'على مشاريع', 'hours'),
            self::col('internal_hours', 'داخلية', 'hours'),
            ...($p['group'] === 'user' ? [] : [self::col('people', 'الأشخاص', 'int')]),
            self::col('entries', 'التسجيلات', 'int'),
            ...($costs ? [self::col('cost', 'تكلفة الساعات', 'money')] : []),
        ];
        $totals = ['label' => 'المجموع', 'hours' => self::hours($totalMin), 'project_hours' => self::hours($projectMin), 'internal_hours' => self::hours($totalMin - $projectMin),
            'people' => $entries->pluck('user_id')->unique()->count(), 'entries' => $entries->count(), 'cost' => $cost ? round($entries->sum(fn ($e) => $cost($e)), 2) : null];

        $notes = ['الساعات الداخلية = وقت على مهام بلا مشروع. التسجيلات الجارية (المؤقت يعمل) لا تُحسب حتى تتوقف.'];
        if ($costs) {
            $notes[] = 'تكلفة الساعة = راتب الشهر (الأساسي + البدلات) ÷ ساعات الموظف المسجّلة فيه'.(LaborCost::estimated($p['to']) ? '؛ أرقام الشهر الجاري تقديرية حتى نهايته.' : '.');
        }

        return [
            'summary' => array_values(array_filter([
                self::stat('مجموع الساعات', self::hours($totalMin), 'hours'),
                self::stat('على مشاريع العملاء', self::pct($projectMin, $totalMin), 'percent', null, self::hours($projectMin).' ساعة'),
                self::stat('عمل داخلي', self::hours($totalMin - $projectMin), 'hours'),
                self::stat('الأشخاص', $totals['people']),
                $costs ? self::stat('تكلفة الساعات', $totals['cost'], 'money') : null,
            ])),
            'sections' => [
                self::section('by_group', 'حسب '.self::GROUP_BY[$p['group']], $columns, $rows->take(300)->all(), $totals, $limited ? 'أعلى 300 مهمة فقط؛ المجموع يشمل الكل.' : null),
            ],
            'notes' => $notes,
        ];
    }

    /** @param list<int|string> $keys @return array<int|string, array{0: string, 1: ?string}> */
    private function labels(string $group, array $keys): array
    {
        $ids = array_filter($keys, fn ($k) => is_int($k) && $k > 0);
        $names = match ($group) {
            'user' => User::whereIn('id', $ids)->pluck('name', 'id'),
            'project' => Project::withTrashed()->whereIn('id', $ids)->pluck('name', 'id'),
            'client' => Client::withTrashed()->whereIn('id', $ids)->pluck('name', 'id'),
            'task' => Task::withTrashed()->with('client:id,task_prefix')->whereIn('id', $ids)->get(['id', 'seq', 'title', 'client_id'])
                ->mapWithKeys(fn (Task $t) => [$t->id => $t->code().' · '.$t->title]),
            default => collect(),
        };
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = match (true) {
                $group === 'month' => [(string) $k, null],
                $k === 0 => [match ($group) {
                    'project' => 'بلا مشروع (أعمال داخلية)', 'task' => 'بلا مهمة', default => '—'
                }, null],
                $group === 'project' => [$names[$k] ?? 'مشروع محذوف', "/projects/$k"],
                $group === 'client' => [$names[$k] ?? 'عميل محذوف', "/crm/clients/$k"],
                $group === 'task' => [$names[$k] ?? 'مهمة محذوفة', "/tasks/$k"],
                default => [$names[$k] ?? '—', null],
            };
        }

        return $out;
    }
}
