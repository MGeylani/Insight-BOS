<?php

namespace App\Services\Dashboard;

use App\Models\AssetMaintenance;
use Illuminate\Support\Facades\Cache;
use App\Models\AttendanceSession;
use App\Models\ChangeRequest;
use App\Models\Currency;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Opportunity;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\User;
use App\Services\Comms\Announcements;
use App\Services\Comms\Chat;
use App\Services\ExchangeRates;
use App\Services\Finance\Expenses;
use App\Services\Finance\FinanceReports;
use App\Services\Hr\Attendance;
use App\Services\Hr\Employees;
use App\Services\Hr\Leaves;
use App\Services\Hr\Schedule;
use App\Services\Tasks\TaskPresenter;
use Illuminate\Support\Carbon;

/**
 * Dashboard cards. Each card has a permission test and its own data method; the page shows the cards the
 * person may see, in the order they chose (users.dashboard_layout: {order: [...], hidden: [...]}).
 * Every card's data is loaded separately (deferred), so a slow card never holds up the page.
 */
class Widgets
{
    /** key => [label, group, size (1|2 columns), shown by default] */
    public const CARDS = [
        'my_tasks' => ['مهامي', 'personal', 2, true],
        'my_day' => ['يومي', 'personal', 1, true],
        'approvals' => ['بانتظار اعتمادي', 'personal', 1, true],
        'announcements' => ['الإعلانات', 'personal', 1, true],
        'chat' => ['رسائل غير مقروءة', 'personal', 1, true],
        'finance' => ['المؤشرات المالية', 'management', 2, true],
        'revenue_trend' => ['الإيراد والصافي (12 شهراً)', 'management', 2, true],
        'pipeline' => ['المبيعات والفرص', 'management', 1, true],
        'projects' => ['صحة المشاريع', 'management', 1, true],
        'utilization' => ['استغلال الفريق هذا الأسبوع', 'management', 2, true],
        'attendance' => ['حضور اليوم', 'management', 1, true],
        'assets' => ['تنبيهات الأصول', 'management', 1, false],
        'rates' => ['أسعار الصرف', 'management', 1, false],
    ];

    public static function allowed(User $u, string $key): bool
    {
        if ($u->is_guest) {
            return false;
        }

        return match ($key) {
            'my_tasks' => $u->hasPermission('tasks.view'),
            'my_day', 'announcements' => true,
            'approvals' => $u->hasPermission('hr.approve_leave') || $u->hasPermission('finance.approve') || $u->hasPermission('tasks.approve_time') || $u->hasPermission('projects.approve_changes'),
            'chat' => Chat::canUse($u),
            'finance', 'revenue_trend' => $u->permissionScope('finance.view') === 'all',
            'pipeline' => $u->hasPermission('crm.view'),
            'projects' => $u->hasPermission('projects.view'),
            'utilization' => $u->permissionScope('tasks.approve_time') === 'all' || $u->permissionScope('reports.view') === 'all',
            'attendance' => $u->hasPermission('hr.view'),
            'assets' => $u->hasPermission('assets.edit'),
            'rates' => $u->hasPermission('settings.exchange_rates') || $u->hasPermission('finance.view'),
            default => false,
        };
    }

    /**
     * The cards for this person, in their order, with whether each is hidden.
     *
     * @return list<array<string, mixed>>
     */
    public static function layout(User $u): array
    {
        $saved = (array) ($u->dashboard_layout ?? []);
        $order = array_values(array_unique([...array_intersect((array) ($saved['order'] ?? []), array_keys(self::CARDS)), ...array_keys(self::CARDS)]));
        $hidden = (array) ($saved['hidden'] ?? array_keys(array_filter(self::CARDS, fn ($c) => ! $c[3])));

        return collect($order)->filter(fn ($k) => self::allowed($u, $k))->map(fn ($k) => [
            'key' => $k, 'label' => self::CARDS[$k][0], 'group' => self::CARDS[$k][1], 'size' => self::CARDS[$k][2], 'hidden' => in_array($k, $hidden, true),
        ])->values()->all();
    }

    /** @param array{order: list<string>, hidden: list<string>} $layout */
    public static function save(User $u, array $layout): void
    {
        $keys = array_keys(self::CARDS);
        $u->forceFill(['dashboard_layout' => [
            'order' => array_values(array_intersect($layout['order'] ?? [], $keys)),
            'hidden' => array_values(array_intersect($layout['hidden'] ?? [], $keys)),
        ]])->save();
    }

    /**
     * Management cards that read a year of records, cached per person (their scope decides what they see).
     * The key carries a version that any change to the records behind them bumps (AppServiceProvider), so a new
     * invoice or payment shows at once; the minutes are a ceiling for everything else (rates, settings).
     */
    public const CACHED = ['finance' => 5, 'revenue_trend' => 10, 'projects' => 5, 'utilization' => 5];

    /** @return array<string, mixed>|null */
    public static function data(User $u, string $key): ?array
    {
        if (! self::allowed($u, $key)) {
            return null;
        }
        $build = fn () => self::{'card'.str_replace('_', '', ucwords($key, '_'))}($u);
        if (! isset(self::CACHED[$key])) {
            return $build();
        }

        return Cache::remember("dash.$key.{$u->id}.v".self::version(), now()->addMinutes(self::CACHED[$key]), $build);
    }

    public static function version(): int
    {
        return (int) Cache::get('dash.version', 1);
    }

    /** Something behind the management cards changed: the next request computes them again. */
    public static function bump(): void
    {
        Cache::add('dash.version', 1);
        Cache::increment('dash.version');
    }

    // ---------------------------------------------------------------- personal

    private static function cardMyTasks(User $u): array
    {
        $mine = fn () => Task::query()->whereIn('tasks.id', fn ($q) => $q->select('task_id')->from('task_assignees')->where('user_id', $u->id))->open();
        $today = $mine()->whereDate('tasks.due_at', today());
        $rows = TaskPresenter::rows($mine()->where(fn ($q) => $q->whereDate('tasks.due_at', '<=', today()->addDays(2))->orWhere('tasks.priority', 'urgent'))
            ->orderByRaw('tasks.due_at is null')->orderBy('tasks.due_at'), 8);

        return [
            'overdue' => $mine()->overdue()->count(),
            'today' => $today->count(),
            'week' => $mine()->whereDate('tasks.due_at', '>', today())->whereDate('tasks.due_at', '<=', today()->addDays(7))->count(),
            'open' => $mine()->count(),
            'tasks' => collect($rows)->map(fn ($t) => collect($t)->only('id', 'code', 'title', 'due', 'overdue', 'priority', 'status', 'client', 'project')->all())->values(),
        ];
    }

    private static function cardMyDay(User $u): array
    {
        $open = Attendance::open($u);
        $weekStart = Schedule::weekStart();
        $entries = TimeEntry::where('user_id', $u->id)->whereNotNull('ended_at')->where('started_at', '>=', $weekStart)->get();
        $balances = collect(Leaves::balances($u, today()))->filter(fn ($b) => $b['allowance'] !== null)->take(3)
            ->map(fn ($b) => ['name' => $b['name'], 'remaining' => $b['remaining'], 'unit' => $b['unit'], 'period' => $b['period']])->values();

        return [
            'workday' => Schedule::isWorkDay($u, today()),
            'holiday' => Schedule::holiday(today()),
            'checked_in' => $open?->check_in_at->toIso8601String(),
            'today_minutes' => Attendance::todayMinutes($u),
            'schedule' => ($s = Schedule::forDate(today())) ? ['start' => substr((string) $s->start_time, 0, 5), 'end' => substr((string) $s->end_time, 0, 5)] : null,
            'week_minutes' => (int) $entries->sum('minutes'),
            'week_billable' => (int) $entries->where('billable', true)->sum('minutes'),
            'leave' => $balances,
            'pending_ack' => Announcements::pendingAck($u)->count(),
        ];
    }

    private static function cardApprovals(User $u): array
    {
        $items = [];
        if ($u->hasPermission('hr.approve_leave')) {
            $n = LeaveRequest::where('status', 'pending')->where('user_id', '!=', $u->id)->with('user')->get()->filter(fn ($r) => Leaves::canDecide($u, $r))->count();
            $items[] = ['key' => 'leave', 'label' => 'طلبات إجازة', 'count' => $n, 'url' => '/hr/leaves?status=pending'];
        }
        if ($u->hasPermission('finance.approve')) {
            $n = Expense::where('status', 'pending')->get()->filter(fn ($e) => Expenses::canDecide($u, $e))->count();
            $items[] = ['key' => 'expense', 'label' => 'مصروفات', 'count' => $n, 'url' => '/finance/expenses?status=pending'];
        }
        if ($u->hasPermission('tasks.approve_time')) {
            $q = Timesheet::where('status', 'submitted')->where('user_id', '!=', $u->id);
            if ($u->permissionScope('tasks.approve_time') !== 'all') {
                $q->whereIn('user_id', Employee::managedUserIds($u));
            }
            $items[] = ['key' => 'timesheet', 'label' => 'جداول ساعات', 'count' => $q->count(), 'url' => '/tasks/timesheets'];
        }
        if ($u->hasPermission('projects.approve_changes')) {
            $n = ChangeRequest::where('status', 'pending')->whereIn('project_id', Project::visibleTo($u, 'projects.approve_changes')->select('projects.id'))->count();
            $items[] = ['key' => 'change', 'label' => 'طلبات تغيير', 'count' => $n, 'url' => '/projects'];
        }

        return ['items' => $items, 'total' => array_sum(array_column($items, 'count'))];
    }

    private static function cardAnnouncements(User $u): array
    {
        $read = \App\Models\AnnouncementRead::where('user_id', $u->id)->whereNotNull('read_at')->pluck('announcement_id')->flip();
        $list = Announcements::visibleTo($u)->filter(fn ($a) => $a->isPublished() && (Announcements::inAudience($u, $a) || (int) $a->created_by === $u->id));

        return ['items' => $list->sortByDesc(fn ($a) => [$a->isPinned() ? 1 : 0, $a->id])->take(4)->map(fn ($a) => [
            'id' => $a->id, 'title' => $a->title, 'kind' => \App\Models\Announcement::KINDS[$a->kind] ?? '', 'pinned' => $a->isPinned(),
            'unread' => ! isset($read[$a->id]), 'created_at' => $a->created_at->toIso8601String(),
        ])->values()];
    }

    private static function cardChat(User $u): array
    {
        $rows = collect(Chat::sidebar($u))->filter(fn ($c) => $c['unread'] > 0 && ! $c['muted'])->sortByDesc('unread')->take(5)->values();

        return ['channels' => $rows->map(fn ($c) => collect($c)->only('id', 'type', 'name', 'unread', 'mention')->all()), 'total' => Chat::unreadTotal($u)];
    }

    // ---------------------------------------------------------------- management

    private static function cardFinance(User $u): array
    {
        $d = FinanceReports::dashboard($u);

        return collect($d)->only('cash', 'receivables', 'overdue', 'payables', 'month', 'pending_expenses', 'budgets')->all();
    }

    private static function cardRevenueTrend(User $u): array
    {
        return ['trend' => FinanceReports::dashboard($u)['trend']];
    }

    private static function cardPipeline(User $u): array
    {
        $open = Opportunity::open()->visibleTo($u)->get();
        $stages = collect(config('crm.opportunity_stages'))->except(Opportunity::CLOSED)->map(fn ($s, $k) => [
            'key' => $k, 'label' => $s['label'],
            'count' => $open->where('stage', $k)->count(),
            'value' => round($open->where('stage', $k)->sum(fn ($o) => $o->amountInBase() ?? 0), 2),
        ])->values();
        $monthStart = today()->startOfMonth();
        $closed = Opportunity::visibleTo($u)->whereIn('stage', Opportunity::CLOSED)->where('closed_at', '>=', $monthStart)->get();

        return [
            'open_count' => $open->count(),
            'open_value' => round($open->sum(fn ($o) => $o->amountInBase() ?? 0), 2),
            'weighted' => round($open->sum(fn ($o) => $o->weightedInBase() ?? 0), 2),
            'stages' => $stages,
            'won_month' => round($closed->where('stage', 'won')->sum(fn ($o) => $o->amountInBase() ?? 0), 2),
            'won_count' => $closed->where('stage', 'won')->count(),
            'lost_count' => $closed->where('stage', 'lost')->count(),
            'new_leads' => Lead::visibleTo($u)->where('created_at', '>=', $monthStart)->count(),
            'closing_soon' => $open->filter(fn ($o) => $o->expected_close_date && $o->expected_close_date->lte(today()->addDays(14)))->sortBy('expected_close_date')->take(4)
                ->map(fn ($o) => ['id' => $o->id, 'title' => $o->title, 'date' => $o->expected_close_date->toDateString(), 'late' => $o->expected_close_date->lt(today())])->values(),
        ];
    }

    private static function cardProjects(User $u): array
    {
        $active = Project::visibleTo($u)->whereIn('status', ['planning', 'active', 'on_hold'])->with('client:id,name')->get();
        $late = $active->filter(fn ($p) => $p->due_date && $p->due_date->lt(today()) && $p->status !== 'on_hold');
        $soon = $active->filter(fn ($p) => $p->due_date && $p->due_date->between(today(), today()->addDays(7)));
        $taskLate = Task::query()->overdue()->whereIn('tasks.project_id', $active->pluck('id'))->selectRaw('tasks.project_id, count(*) as n')->groupBy('tasks.project_id')->pluck('n', 'tasks.project_id');

        return [
            'active' => $active->where('status', 'active')->count(),
            'planning' => $active->where('status', 'planning')->count(),
            'on_hold' => $active->where('status', 'on_hold')->count(),
            'late' => $late->count(),
            'due_soon' => $soon->count(),
            'attention' => $active->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'client' => $p->client?->name, 'due' => $p->due_date?->toDateString(),
                'late' => $late->contains('id', $p->id), 'late_tasks' => (int) ($taskLate[$p->id] ?? 0),
            ])->filter(fn ($p) => $p['late'] || $p['late_tasks'] > 0)->sortByDesc(fn ($p) => [$p['late'] ? 1 : 0, $p['late_tasks']])->take(5)->values(),
        ];
    }

    private static function cardUtilization(User $u): array
    {
        $from = Schedule::weekStart();
        $people = User::where('is_active', true)->where('is_guest', false)->where('capacity_hours', '>', 0)->orderBy('name')->get();
        $entries = TimeEntry::whereNotNull('ended_at')->where('started_at', '>=', $from)->whereIn('user_id', $people->pluck('id'))->get()->groupBy('user_id');
        $rows = $people->map(function (User $p) use ($from, $entries) {
            $capacity = 0.0;
            for ($d = $from->copy(); $d->lte(today()); $d->addDay()) {
                $capacity += Schedule::isWorkDay($p, $d) ? (float) $p->capacity_hours * 60 : 0;
            }
            $mine = $entries->get($p->id, collect());
            $tracked = (int) $mine->sum('minutes');

            return [
                'id' => $p->id, 'name' => $p->name, 'tracked' => $tracked, 'billable' => (int) $mine->where('billable', true)->sum('minutes'),
                'capacity' => (int) $capacity, 'percent' => $capacity > 0 ? (int) round($tracked / $capacity * 100) : null,
            ];
        })->filter(fn ($r) => $r['capacity'] > 0 || $r['tracked'] > 0)->sortByDesc('tracked')->values();
        $tracked = $rows->sum('tracked');

        return [
            'from' => $from->toDateString(),
            'people' => $rows->take(12)->values(),
            'tracked' => $tracked,
            'billable_percent' => $tracked ? (int) round($rows->sum('billable') / $tracked * 100) : 0,
            'utilization' => $rows->sum('capacity') ? (int) round($tracked / $rows->sum('capacity') * 100) : 0,
        ];
    }

    private static function cardAttendance(User $u): array
    {
        $people = Employees::visibleUsers($u, ['hr.view'], true);
        $days = Attendance::days($people, today(), today());
        $counts = ['present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0, 'off' => 0, 'pending' => 0];
        $late = [];
        foreach ($days as $userId => $byDay) {
            $d = is_array($byDay) ? (array_values($byDay)[0] ?? []) : [];
            if (! empty($d['leave'])) {
                $counts['leave']++;
            } elseif (! empty($d['first_in'])) {
                $counts['present']++;
                if (($d['late_minutes'] ?? 0) > 0) {
                    $counts['late']++;
                    $late[] = ['id' => $userId, 'minutes' => $d['late_minutes']];
                }
            } elseif (empty($d['work_day'])) {
                $counts['off']++;
            } else {
                $counts['pending']++;
            }
        }
        $names = User::whereIn('id', array_column($late, 'id'))->pluck('name', 'id');

        return [
            'total' => $people->count(), 'counts' => $counts,
            'late' => collect($late)->map(fn ($l) => $l + ['name' => $names[$l['id']] ?? ''])->sortByDesc('minutes')->take(5)->values(),
            'online' => $people->filter->isOnline()->count(),
            'open_now' => AttendanceSession::whereNull('check_out_at')->whereIn('user_id', $people->pluck('id'))->count(),
        ];
    }

    private static function cardAssets(User $u): array
    {
        $soon = today()->addDays((int) config('assets.renewal_warning_days', 7));

        return [
            'renewals' => Subscription::where('status', 'active')->whereDate('renews_on', '<=', $soon)->orderBy('renews_on')->limit(5)->get(['id', 'name', 'renews_on'])
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'date' => $s->renews_on->toDateString(), 'late' => $s->renews_on->lt(today())]),
            'maintenance' => AssetMaintenance::with('asset:id,name,tag')->where('status', 'scheduled')->whereDate('scheduled_on', '<=', today()->addDays(7))->orderBy('scheduled_on')->limit(5)->get()
                ->map(fn ($m) => ['id' => $m->id, 'title' => $m->title, 'asset' => $m->asset?->name, 'date' => $m->scheduled_on?->toDateString()]),
        ];
    }

    private static function cardRates(User $u): array
    {
        return ['rates' => Currency::where('is_active', true)->where('is_base', false)->orderBy('code')->get()
            ->map(fn (Currency $c) => ['code' => $c->code, 'name' => $c->name] + (ExchangeRates::rateFor($c->code) ?? ['rate' => null, 'date' => null, 'stale' => true]))];
    }
}
