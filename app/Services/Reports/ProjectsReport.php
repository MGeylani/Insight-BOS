<?php

namespace App\Services\Reports;

use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Finance\Profitability;

/**
 * Project health: progress, dates, late tasks and milestones, hours, and (for those who see internal costs)
 * the cost against the agreed value. Each project is «على المسار», «بحاجة لانتباه» or «متأخر».
 */
class ProjectsReport extends Report
{
    public const HEALTH = ['late' => 'متأخر', 'attention' => 'بحاجة لانتباه', 'on_track' => 'على المسار', 'done' => 'منتهٍ'];

    public const SCOPES = ['open' => 'المفتوحة', 'late' => 'المتأخرة فقط', 'completed' => 'المكتملة', 'all' => 'الكل'];

    public function key(): string
    {
        return 'projects';
    }

    public function label(): string
    {
        return 'صحة المشاريع';
    }

    public function group(): string
    {
        return 'work';
    }

    public function description(): string
    {
        return 'لكل مشروع: التقدم والموعد، المهام والمراحل المتأخرة، الساعات، والتكلفة مقابل القيمة المتفق عليها.';
    }

    public function allowed(User $u): bool
    {
        return $u->hasPermission('projects.view');
    }

    public function filters(User $u): array
    {
        return [
            ['type' => 'select', 'key' => 'status', 'label' => 'المشاريع', 'options' => self::SCOPES, 'default' => 'open', 'always' => true],
            ['type' => 'select', 'key' => 'client', 'label' => 'العميل', 'options' => self::clientOptions(), 'all' => 'كل العملاء'],
            ['type' => 'select', 'key' => 'manager', 'label' => 'المدير', 'options' => self::peopleOptions(), 'all' => 'كل المدراء'],
        ];
    }

    public function build(array $p, User $u): array
    {
        $projects = Project::visibleTo($u)->with(['client:id,name', 'manager:id,name'])
            ->when($p['status'] === 'open' || $p['status'] === 'late', fn ($q) => $q->open())
            ->when($p['status'] === 'completed', fn ($q) => $q->where('status', 'completed'))
            ->when($p['client'], fn ($q, $v) => $q->where('client_id', $v))
            ->when($p['manager'], fn ($q, $v) => $q->where('manager_id', $v))
            ->orderBy('due_date')->get();
        $ids = $projects->pluck('id');
        $openTasks = Task::query()->open()->whereIn('tasks.project_id', $ids)->selectRaw('tasks.project_id, count(*) as n')->groupBy('tasks.project_id')->pluck('n', 'tasks.project_id');
        $lateTasks = Task::query()->overdue()->whereIn('tasks.project_id', $ids)->selectRaw('tasks.project_id, count(*) as n')->groupBy('tasks.project_id')->pluck('n', 'tasks.project_id');
        $lateMilestones = ProjectMilestone::whereIn('project_id', $ids)->where('status', '!=', 'done')->whereNotNull('due_date')->whereDate('due_date', '<', today())
            ->selectRaw('project_id, count(*) as n')->groupBy('project_id')->pluck('n', 'project_id');
        $minutes = TimeEntry::whereIn('project_id', $ids)->whereNotNull('ended_at')->selectRaw('project_id, sum(minutes) as m')->groupBy('project_id')->pluck('m', 'project_id');
        $costs = $u->seesCosts();
        $statuses = config('projects.statuses');
        // In bulk, not per project (it was ~6 queries per project).
        Project::loadProgress($projects);
        $profit = $costs ? Profitability::projects($projects) : [];

        $rows = $projects->map(function (Project $pr) use ($openTasks, $lateTasks, $lateMilestones, $minutes, $costs, $statuses, $profit) {
            $value = $pr->budgetInBase();
            $fin = $costs ? $profit[$pr->id] : null;
            $used = $fin && $value ? round($fin['cost'] / $value * 100, 1) : null;
            $late = $pr->isOverdue();
            $lt = (int) ($lateTasks[$pr->id] ?? 0);
            $lm = (int) ($lateMilestones[$pr->id] ?? 0);
            $health = match (true) {
                ! $pr->isOpen() => 'done',
                $late => 'late',
                $lt > 0 || $lm > 0 || ($used !== null && $used >= 90) || ($pr->due_date && $pr->due_date->diffInDays(today(), true) <= 7 && ($pr->progress() ?? 0) < 75) => 'attention',
                default => 'on_track',
            };

            return [
                'label' => $pr->name, 'url' => "/projects/{$pr->id}", 'number' => $pr->number,
                'client' => $pr->client?->name, 'manager' => $pr->manager?->name,
                'status' => $statuses[$pr->status] ?? $pr->status,
                'health' => self::HEALTH[$health], '_health' => $health,
                'tone' => ['late' => 'bad', 'attention' => 'warn', 'on_track' => 'good', 'done' => null][$health],
                'progress' => $pr->progress(),
                'due' => $pr->due_date?->toDateString(),
                'days' => $pr->due_date && $pr->isOpen() ? (int) today()->diffInDays($pr->due_date, false) : null,
                'open_tasks' => (int) ($openTasks[$pr->id] ?? 0), 'late_tasks' => $lt, 'late_milestones' => $lm,
                'hours' => self::hours((int) ($minutes[$pr->id] ?? 0)),
                'value' => $value,
                'cost' => $fin['cost'] ?? null, 'used' => $used,
                'revenue' => $fin['revenue'] ?? null, 'profit' => $fin['profit'] ?? null,
            ];
        });
        if ($p['status'] === 'late') {
            $rows = $rows->where('_health', 'late');
        }
        $order = ['late' => 0, 'attention' => 1, 'on_track' => 2, 'done' => 3];
        $rows = $rows->sortBy(fn ($r) => [$order[$r['_health']], $r['due'] ?? '9999'])->values();
        $count = fn ($h) => $rows->where('_health', $h)->count();
        $progress = $rows->whereNotNull('progress')->avg('progress');

        $columns = [
            self::col('label', 'المشروع', 'text', 'url'),
            self::col('client', 'العميل'),
            self::col('manager', 'المدير'),
            self::col('status', 'الحالة'),
            self::col('health', 'الصحة', 'badge'),
            self::col('progress', 'التقدم', 'percent'),
            self::col('due', 'الموعد', 'date'),
            self::col('days', 'أيام متبقية', 'int'),
            self::col('open_tasks', 'مهام مفتوحة', 'int'),
            self::col('late_tasks', 'مهام متأخرة', 'int'),
            self::col('late_milestones', 'مراحل متأخرة', 'int'),
            self::col('hours', 'الساعات', 'hours'),
            ...($costs ? [
                self::col('value', 'القيمة المتفق عليها', 'money'),
                self::col('cost', 'التكلفة حتى الآن', 'money'),
                self::col('used', 'من القيمة', 'percent'),
                self::col('profit', 'الربح (من المفوتر)', 'money'),
            ] : []),
        ];
        $notes = ['«متأخر»: تجاوز موعد التسليم وهو مفتوح. «بحاجة لانتباه»: فيه مهام أو مراحل متأخرة، أو بقي على موعده أسبوع وتقدمه دون 75%'.($costs ? '، أو بلغت تكلفته 90% من قيمته.' : '.'), 'الأيام المتبقية بالسالب = أيام التأخير.'];
        if ($costs) {
            $notes[] = 'التكلفة = المصروفات المحمّلة على المشروع + تكلفة الساعات المسجّلة عليه (بالدولار). الربح من الفواتير الصادرة صافية من الضريبة.';
        }

        return [
            'summary' => [
                self::stat('المشاريع', $rows->count()),
                self::stat('على المسار', $count('on_track'), 'int', 'good'),
                self::stat('بحاجة لانتباه', $count('attention'), 'int', $count('attention') ? 'bad' : null),
                self::stat('متأخرة', $count('late'), 'int', $count('late') ? 'bad' : null),
                self::stat('متوسط التقدم', $progress === null ? null : round($progress), 'percent'),
                self::stat('مهام متأخرة', $rows->sum('late_tasks'), 'int', $rows->sum('late_tasks') ? 'bad' : null),
            ],
            'sections' => [
                self::section('projects', 'المشاريع', $columns, $rows->map(fn ($r) => array_diff_key($r, ['_health' => 1]))->all(), $costs ? [
                    'label' => 'المجموع', 'open_tasks' => $rows->sum('open_tasks'), 'late_tasks' => $rows->sum('late_tasks'), 'late_milestones' => $rows->sum('late_milestones'),
                    'hours' => round($rows->sum('hours'), 1), 'value' => round($rows->sum('value'), 2), 'cost' => round($rows->sum('cost'), 2), 'profit' => round($rows->sum('profit'), 2),
                ] : ['label' => 'المجموع', 'open_tasks' => $rows->sum('open_tasks'), 'late_tasks' => $rows->sum('late_tasks'), 'late_milestones' => $rows->sum('late_milestones'), 'hours' => round($rows->sum('hours'), 1)]),
            ],
            'notes' => $notes,
        ];
    }
}
