<?php

namespace App\Services\Reports;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Hr\Schedule;
use Illuminate\Support\Carbon;

/**
 * Team utilization: logged hours against each person's capacity (their daily hours on their working days,
 * up to today, less approved leave). Who has room and who is overloaded, and how much of the time went to clients.
 * Company-wide numbers: tasks.approve_time or reports.view with scope «الكل» (as the dashboard card).
 */
class UtilizationReport extends Report
{
    public function key(): string
    {
        return 'utilization';
    }

    public function label(): string
    {
        return 'استغلال الفريق';
    }

    public function group(): string
    {
        return 'work';
    }

    public function description(): string
    {
        return 'ساعات كل شخص المسجّلة مقابل سعته المتاحة (أيام عمله ناقص الإجازات)، ونسبة ما ذهب لمشاريع العملاء.';
    }

    public function allowed(User $u): bool
    {
        return $u->permissionScope('tasks.approve_time') === 'all' || $u->permissionScope('reports.view') === 'all';
    }

    public function maxDays(): ?int
    {
        return 366;
    }

    public function filters(User $u): array
    {
        return [
            ['type' => 'period', 'default' => 'month'],
            ['type' => 'select', 'key' => 'department', 'label' => 'القسم', 'options' => self::departmentOptions(), 'all' => 'كل الأقسام'],
        ];
    }

    public function build(array $p, User $u): array
    {
        $from = Carbon::parse($p['from']);
        $to = Carbon::parse($p['to']);
        $capTo = $to->copy()->min(today());
        $people = User::where('is_active', true)->where('is_guest', false)->where('capacity_hours', '>', 0)
            ->when($p['department'], fn ($q, $d) => $q->whereIn('id', Employee::where('department_id', $d)->select('user_id')))
            ->orderBy('name')->get(['id', 'name', 'capacity_hours', 'work_days']);
        $contractors = Employee::where('employment_type', 'freelancer')->pluck('user_id')->flip();
        $entries = TimeEntry::whereNotNull('ended_at')->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->whereIn('user_id', $people->pluck('id'))->get(['user_id', 'project_id', 'minutes'])->groupBy('user_id');
        $leaves = LeaveRequest::with('type:id,unit')->where('status', 'approved')->whereIn('user_id', $people->pluck('id'))
            ->whereDate('starts_on', '<=', $capTo)->whereDate('ends_on', '>=', $from)->get()->groupBy('user_id');

        $rows = $people->map(function (User $person) use ($from, $capTo, $entries, $leaves, $contractors) {
            $daily = (float) $person->capacity_hours * 60;
            $capacity = 0.0;
            $leave = 0.0;
            $mine = $leaves->get($person->id, collect());
            for ($d = $from->copy(); $d->lte($capTo); $d->addDay()) {
                if (! Schedule::isWorkDay($person, $d)) {
                    continue;
                }
                $capacity += $daily;
                foreach ($mine as $l) {
                    if ($l->starts_on->gt($d) || $l->ends_on->lt($d)) {
                        continue;
                    }
                    $leave += $l->type?->unit === 'hour' ? min($daily, (float) $l->minutes) : ($l->half_day ? $daily / 2 : $daily);
                }
            }
            $leave = min($leave, $capacity);
            $g = $entries->get($person->id, collect());
            $tracked = (int) $g->sum('minutes');
            $project = (int) $g->whereNotNull('project_id')->sum('minutes');
            $available = $capacity - $leave;

            return [
                'label' => $person->name, 'contractor' => $contractors->has($person->id),
                'capacity' => self::hours($capacity), 'leave' => self::hours($leave), 'available' => self::hours($available),
                'tracked' => self::hours($tracked), 'project' => self::hours($project),
                'utilization' => self::pct($tracked, $available),
                'project_pct' => self::pct($project, $tracked),
                'remaining' => self::hours(max(0, $available - $tracked)),
                '_t' => $tracked, '_a' => $available, '_p' => $project,
            ];
        })->filter(fn ($r) => $r['_a'] > 0 || $r['_t'] > 0)->sortByDesc('utilization')->values();

        $tracked = $rows->sum('_t');
        $available = $rows->sum('_a');
        $project = $rows->sum('_p');
        $over = $rows->filter(fn ($r) => ($r['utilization'] ?? 0) > 100)->count();
        $low = $rows->filter(fn ($r) => $r['utilization'] !== null && $r['utilization'] < 50)->count();
        $rows = $rows->map(fn ($r) => ['label' => $r['label'].($r['contractor'] ? ' (متعاقد)' : '')] + array_diff_key($r, ['_t' => 1, '_a' => 1, '_p' => 1, 'label' => 1, 'contractor' => 1]))->all();

        return [
            'summary' => [
                self::stat('نسبة الاستغلال', self::pct($tracked, $available), 'percent', null, 'المسجَّل ÷ المتاح'),
                self::stat('الساعات المسجّلة', self::hours($tracked), 'hours'),
                self::stat('الساعات المتاحة', self::hours($available), 'hours', null, 'بعد الإجازات'),
                self::stat('على مشاريع العملاء', self::pct($project, $tracked), 'percent'),
                self::stat('فوق 100%', $over, 'int', $over ? 'bad' : null),
                self::stat('أقل من 50%', $low, 'int', $low ? 'bad' : null),
            ],
            'sections' => [
                self::section('people', 'حسب الموظف', [
                    self::col('label', 'الموظف'),
                    self::col('capacity', 'السعة', 'hours'),
                    self::col('leave', 'إجازات', 'hours'),
                    self::col('available', 'المتاح', 'hours'),
                    self::col('tracked', 'المسجَّل', 'hours'),
                    self::col('utilization', 'الاستغلال', 'percent'),
                    self::col('project', 'على مشاريع', 'hours'),
                    self::col('project_pct', 'نسبة المشاريع', 'percent'),
                    self::col('remaining', 'متسع', 'hours'),
                ], $rows, [
                    'label' => 'المجموع', 'capacity' => round(array_sum(array_column($rows, 'capacity')), 1), 'leave' => round(array_sum(array_column($rows, 'leave')), 1),
                    'available' => self::hours($available), 'tracked' => self::hours($tracked), 'utilization' => self::pct($tracked, $available),
                    'project' => self::hours($project), 'project_pct' => self::pct($project, $tracked), 'remaining' => round(array_sum(array_column($rows, 'remaining')), 1),
                ]),
            ],
            'notes' => [
                'السعة = ساعات الشخص اليومية (من حسابه) × أيام عمله في الفترة حتى اليوم، بلا العطل الرسمية. الإجازات المعتمدة تُطرح منها، والإذن بالساعات بمدته.',
                'من ليس له ساعات يومية في حسابه لا يظهر هنا.',
            ],
        ];
    }
}
