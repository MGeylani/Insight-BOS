<?php

namespace App\Services\Reports;

use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Tasks: what was opened and finished in the period, how much was on time, and what is open and late now.
 * Grouped by person (a task with two assignees counts for each), project or client. Tasks the person may see only.
 */
class TasksReport extends Report
{
    public const GROUP_BY = ['assignee' => 'المسؤول', 'project' => 'المشروع', 'client' => 'العميل'];

    public function key(): string
    {
        return 'tasks';
    }

    public function label(): string
    {
        return 'المهام والإنجاز';
    }

    public function group(): string
    {
        return 'work';
    }

    public function description(): string
    {
        return 'المهام المنشأة والمنجزة في الفترة، نسبة الإنجاز في الموعد، والمفتوح والمتأخر الآن، حسب المسؤول أو المشروع أو العميل.';
    }

    public function allowed(User $u): bool
    {
        return $u->hasPermission('tasks.view');
    }

    public function filters(User $u): array
    {
        return [
            ['type' => 'period', 'default' => 'month'],
            ['type' => 'select', 'key' => 'group', 'label' => 'حسب', 'options' => self::GROUP_BY, 'default' => 'assignee', 'always' => true],
            ['type' => 'select', 'key' => 'client', 'label' => 'العميل', 'options' => self::clientOptions(), 'all' => 'كل العملاء'],
            ['type' => 'select', 'key' => 'project', 'label' => 'المشروع', 'options' => self::projectOptions($u), 'all' => 'كل المشاريع'],
            ['type' => 'select', 'key' => 'user', 'label' => 'الموظف', 'options' => self::peopleOptions(), 'all' => 'كل الموظفين'],
        ];
    }

    public function build(array $p, User $u): array
    {
        $from = $p['from'].' 00:00:00';
        $to = $p['to'].' 23:59:59';
        $tasks = Task::query()->visibleTo($u)
            ->when($p['client'], fn ($q, $v) => $q->where('tasks.client_id', $v))
            ->when($p['project'], fn ($q, $v) => $q->where('tasks.project_id', $v))
            ->when($p['user'], fn ($q, $v) => $q->whereIn('tasks.id', DB::table('task_assignees')->select('task_id')->where('user_id', $v)))
            ->where(fn ($q) => $q->whereBetween('tasks.created_at', [$from, $to])->orWhereBetween('tasks.completed_at', [$from, $to])->orWhereNull('tasks.completed_at'))
            ->get(['tasks.id', 'tasks.seq', 'tasks.title', 'tasks.client_id', 'tasks.project_id', 'tasks.created_at', 'tasks.completed_at', 'tasks.due_at', 'tasks.due_has_time']);

        $assignees = [];
        foreach ($tasks->pluck('id')->chunk(500) as $ids) {
            DB::table('task_assignees')->whereIn('task_id', $ids->all())->get(['task_id', 'user_id'])
                ->each(function ($r) use (&$assignees) {
                    $assignees[$r->task_id][] = (int) $r->user_id;
                });
        }

        $blank = fn (string $label, ?string $url = null) => ['label' => $label, 'url' => $url, 'created' => 0, 'completed' => 0, 'with_due' => 0, 'on_time' => 0, 'days' => 0.0, 'open' => 0, 'overdue' => 0];
        $groups = [];
        $total = $blank('المجموع');
        $overdue = [];

        foreach ($tasks as $t) {
            $created = $t->created_at->between($from, $to);
            $done = $t->completed_at && $t->completed_at->between($from, $to);
            $late = $t->isOverdue();
            $withDue = $done && $t->due_at;
            // A date-only due date allows the whole day.
            $onTime = $withDue && $t->completed_at->lte($t->due_has_time ? $t->due_at : $t->due_at->copy()->endOfDay());
            $keys = match ($p['group']) {
                'project' => [$t->project_id ? 'p'.$t->project_id : 'none'],
                'client' => ['c'.$t->client_id],
                default => array_map(fn ($id) => 'u'.$id, $assignees[$t->id] ?? []) ?: ['none'],
            };
            if ($p['group'] === 'assignee' && $p['user']) {
                $keys = ['u'.$p['user']];
            }
            foreach ([...$keys, '*'] as $k) {
                if ($k === '*') {
                    $row = &$total;
                } else {
                    $groups[$k] ??= $blank($k);
                    $row = &$groups[$k];
                }
                $row['created'] += $created ? 1 : 0;
                $row['completed'] += $done ? 1 : 0;
                $row['with_due'] += $withDue ? 1 : 0;
                $row['on_time'] += $onTime ? 1 : 0;
                $row['days'] += $done ? $t->created_at->diffInMinutes($t->completed_at) / 1440 : 0;
                $row['open'] += $t->completed_at ? 0 : 1;
                $row['overdue'] += $late ? 1 : 0;
                unset($row);
            }
            if ($late) {
                $overdue[] = $t;
            }
        }

        $names = $this->names(array_keys($groups), $p['group']);
        $finish = fn (array $r) => [
            'label' => $r['label'], 'url' => $r['url'],
            'created' => $r['created'], 'completed' => $r['completed'],
            'on_time_pct' => self::pct($r['on_time'], $r['with_due']),
            'avg_days' => $r['completed'] ? round($r['days'] / $r['completed'], 1) : null,
            'open' => $r['open'], 'overdue' => $r['overdue'],
        ];
        $rows = collect($groups)->map(fn ($r, $k) => $finish(['label' => $names[$k][0], 'url' => $names[$k][1]] + $r))
            ->sortBy([['overdue', 'desc'], ['open', 'desc'], ['label', 'asc']])->values()->all();
        $t = $finish($total);

        // The late ones, oldest due date first.
        $clients = Client::withTrashed()->whereIn('id', collect($overdue)->pluck('client_id')->unique())->get(['id', 'name', 'task_prefix'])->keyBy('id');
        $projects = Project::withTrashed()->whereIn('id', collect($overdue)->pluck('project_id')->filter()->unique())->pluck('name', 'id');
        $people = User::whereIn('id', collect($overdue)->flatMap(fn ($t) => $assignees[$t->id] ?? [])->unique())->pluck('name', 'id');
        $lateRows = collect($overdue)->sortBy('due_at')->take(200)->map(fn (Task $t) => [
            'code' => ($clients[$t->client_id]?->task_prefix ?: 'T').'-'.$t->seq,
            'title' => $t->title, 'url' => "/tasks/{$t->id}",
            'client' => $clients[$t->client_id]?->name, 'project' => $projects[$t->project_id] ?? null,
            'assignees' => collect($assignees[$t->id] ?? [])->map(fn ($id) => $people[$id] ?? null)->filter()->join('، ') ?: '—',
            'due' => $t->due_at->toDateString(),
            'days_late' => (int) $t->due_at->copy()->startOfDay()->diffInDays(today()),
        ])->values()->all();

        $groupLabel = self::GROUP_BY[$p['group']];

        return [
            'summary' => [
                self::stat('أُنشئت في الفترة', $t['created']),
                self::stat('أُنجزت في الفترة', $t['completed'], 'int', 'good'),
                self::stat('الإنجاز في الموعد', $t['on_time_pct'], 'percent', $t['on_time_pct'] !== null && $t['on_time_pct'] < 70 ? 'bad' : null, 'من المنجزة التي لها موعد'),
                self::stat('متوسط مدة الإنجاز', $t['avg_days'], 'days', null, 'من الإنشاء حتى الإنجاز'),
                self::stat('مفتوحة الآن', $t['open']),
                self::stat('متأخرة الآن', $t['overdue'], 'int', $t['overdue'] ? 'bad' : null),
            ],
            'sections' => [
                self::section('by_group', "حسب {$groupLabel}", [
                    self::col('label', $groupLabel, 'text', 'url'),
                    self::col('created', 'أُنشئت', 'int'),
                    self::col('completed', 'أُنجزت', 'int'),
                    self::col('on_time_pct', 'في الموعد', 'percent'),
                    self::col('avg_days', 'متوسط الأيام', 'days'),
                    self::col('open', 'مفتوحة الآن', 'int'),
                    self::col('overdue', 'متأخرة الآن', 'int'),
                ], $rows, $t + ['label' => 'المجموع'], $p['group'] === 'assignee' ? 'المهمة المسندة لأكثر من شخص تُعدّ لكل منهم، فلا يساوي مجموع الصفوف المجموع.' : null),
                self::section('overdue', 'المهام المتأخرة الآن', [
                    self::col('code', 'الرمز'),
                    self::col('title', 'المهمة', 'text', 'url'),
                    self::col('client', 'العميل'),
                    self::col('project', 'المشروع'),
                    self::col('assignees', 'المسؤول'),
                    self::col('due', 'الموعد', 'date'),
                    self::col('days_late', 'أيام التأخير', 'int'),
                ], $lateRows, null, count($overdue) > 200 ? 'أقدم 200 مهمة متأخرة فقط.' : null),
            ],
            'notes' => ['«مفتوحة الآن» و«متأخرة الآن» حالة اليوم لا الفترة. الموعد بلا ساعة يُحسب حتى نهاية يومه.'],
        ];
    }

    /** Group keys (u12, p3, c4, none) → [label, url]. @param list<string> $keys @return array<string, array{0: string, 1: ?string}> */
    private function names(array $keys, string $group): array
    {
        $ids = fn (string $prefix) => collect($keys)->filter(fn ($k) => $k[0] === $prefix && $k !== 'none')->map(fn ($k) => (int) substr($k, 1))->all();
        $users = User::whereIn('id', $ids('u'))->pluck('name', 'id');
        $projects = Project::withTrashed()->whereIn('id', $ids('p'))->pluck('name', 'id');
        $clients = Client::withTrashed()->whereIn('id', $ids('c'))->pluck('name', 'id');
        $out = [];
        foreach ($keys as $k) {
            $id = (int) substr($k, 1);
            $out[$k] = match (true) {
                $k === 'none' => [$group === 'project' ? 'بلا مشروع (أعمال داخلية)' : 'بلا مسؤول', null],
                $k[0] === 'u' => [$users[$id] ?? '—', null],
                $k[0] === 'p' => [$projects[$id] ?? 'مشروع محذوف', "/projects/$id"],
                default => [$clients[$id] ?? 'عميل محذوف', "/crm/clients/$id"],
            };
        }

        return $out;
    }
}
