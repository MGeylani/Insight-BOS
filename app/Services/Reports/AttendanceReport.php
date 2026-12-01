<?php

namespace App\Services\Reports;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Hr\Attendance;
use App\Services\Hr\Employees;
use Illuminate\Support\Carbon;

/**
 * Attendance and leave for the staff the person may see (hr.view; contractors keep no hours): working days,
 * presence, absence, lateness and early leaving, hours worked against the schedule, and leave taken by type.
 * Judged day by day by the schedule in force (the same rules as the HR pages and payroll).
 */
class AttendanceReport extends Report
{
    public function key(): string
    {
        return 'attendance';
    }

    public function label(): string
    {
        return 'الحضور والإجازات';
    }

    public function group(): string
    {
        return 'team';
    }

    public function description(): string
    {
        return 'لكل موظف: أيام العمل والحضور والغياب، التأخير والخروج المبكر بالدقائق، ساعات العمل مقابل الجدول، والإجازات المعتمدة حسب النوع.';
    }

    public function allowed(User $u): bool
    {
        return $u->hasPermission('hr.view');
    }

    public function maxDays(): ?int
    {
        return 93;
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
        $people = Employees::visibleUsers($u, ['hr.view'], true);
        if ($p['department']) {
            $people = $people->whereIn('id', Employee::where('department_id', $p['department'])->pluck('user_id'))->values();
        }
        $days = Attendance::days($people, $from, $to->copy()->min(today()->max($from)));

        $rows = $people->map(function (User $person) use ($days) {
            $mine = $days[$person->id] ?? [];
            $t = Attendance::totals($mine);
            $c = collect($mine);
            $workDays = $c->where('work_day', true)->count();
            $scheduled = (int) $c->sum('scheduled_minutes');

            return [
                'label' => $person->name,
                'work_days' => $workDays,
                'present' => $t['present'],
                'absent' => $t['absent'],
                'leave' => $t['leave'],
                'late' => $t['late'],
                'late_minutes' => $t['late_minutes'],
                'early_minutes' => $t['early_minutes'],
                'hours' => self::hours($t['minutes']),
                'scheduled' => self::hours($scheduled),
                'attendance_pct' => self::pct($t['present'], max(0, $workDays - $t['leave'])),
                'off_place' => $t['off_place'],
                'auto_closed' => $c->where('auto_closed', true)->count(),
            ];
        })->values()->all();

        $leaves = LeaveRequest::with(['type:id,name,unit', 'user:id,name'])->whereIn('user_id', $people->pluck('id'))
            ->whereIn('status', ['approved', 'pending'])->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->get();
        $approved = $leaves->where('status', 'approved');
        $byType = $approved->groupBy('leave_type_id')->map(fn ($g) => [
            'label' => $g->first()->type?->name ?? '—',
            'requests' => $g->count(),
            'people' => $g->pluck('user_id')->unique()->count(),
            'days' => $g->first()->type?->unit === 'hour' ? null : round($g->sum('days'), 1),
            'hours' => $g->first()->type?->unit === 'hour' ? self::hours($g->sum('minutes')) : null,
        ])->sortByDesc('requests')->values()->all();
        $requests = $leaves->sortBy('starts_on')->map(fn (LeaveRequest $l) => [
            'label' => $l->user?->name, 'type' => $l->type?->name,
            'from' => $l->starts_on->toDateString(), 'to' => $l->ends_on->toDateString(),
            'amount' => $l->type?->unit === 'hour' ? self::hours((int) $l->minutes).' ساعة' : rtrim(rtrim(number_format((float) $l->days, 1), '0'), '.').' يوم',
            'status' => $l->status === 'approved' ? 'معتمدة' : 'بانتظار الاعتماد',
            'tone' => $l->status === 'approved' ? 'good' : 'warn',
        ])->values()->all();

        $sum = fn ($k) => array_sum(array_column($rows, $k));
        $truncated = $to->gt(today());

        return [
            'summary' => [
                self::stat('الموظفون', count($rows)),
                self::stat('نسبة الحضور', self::pct($sum('present'), max(0, $sum('work_days') - $sum('leave'))), 'percent', null, 'أيام الحضور ÷ أيام العمل بلا الإجازات'),
                self::stat('أيام غياب', $sum('absent'), 'int', $sum('absent') ? 'bad' : null),
                self::stat('مرات التأخير', $sum('late'), 'int', $sum('late') ? 'bad' : null, $sum('late_minutes').' دقيقة'),
                self::stat('خروج مبكر', $sum('early_minutes'), 'int', null, 'دقيقة'),
                self::stat('أيام إجازة', $sum('leave')),
            ],
            'sections' => [
                self::section('people', 'حسب الموظف', [
                    self::col('label', 'الموظف'),
                    self::col('work_days', 'أيام العمل', 'int'),
                    self::col('present', 'حضور', 'int'),
                    self::col('absent', 'غياب', 'int'),
                    self::col('leave', 'إجازة', 'int'),
                    self::col('attendance_pct', 'نسبة الحضور', 'percent'),
                    self::col('late', 'مرات التأخير', 'int'),
                    self::col('late_minutes', 'دقائق التأخير', 'int'),
                    self::col('early_minutes', 'خروج مبكر (د)', 'int'),
                    self::col('hours', 'ساعات العمل', 'hours'),
                    self::col('scheduled', 'ساعات الجدول', 'hours'),
                    self::col('off_place', 'خارج أماكن العمل', 'int'),
                    self::col('auto_closed', 'إغلاق تلقائي', 'int'),
                ], $rows, self::sum($rows, ['work_days', 'present', 'absent', 'leave', 'late', 'late_minutes', 'early_minutes', 'hours', 'scheduled', 'off_place', 'auto_closed'], ['label' => 'المجموع'])
                    + ['attendance_pct' => self::pct($sum('present'), max(0, $sum('work_days') - $sum('leave')))]),
                self::section('leave_types', 'الإجازات المعتمدة حسب النوع', [
                    self::col('label', 'النوع'), self::col('requests', 'الطلبات', 'int'), self::col('people', 'الأشخاص', 'int'),
                    self::col('days', 'الأيام', 'days'), self::col('hours', 'الساعات', 'hours'),
                ], $byType, null, 'أيام الطلب كاملة ولو امتد خارج الفترة.'),
                self::section('leave_requests', 'طلبات الإجازة في الفترة', [
                    self::col('label', 'الموظف'), self::col('type', 'النوع'), self::col('from', 'من', 'date'), self::col('to', 'إلى', 'date'),
                    self::col('amount', 'المدة'), self::col('status', 'الحالة', 'badge'),
                ], $requests),
            ],
            'notes' => array_values(array_filter([
                'كل يوم يُحكم بجدول الدوام النافذ فيه وأيام عمل الشخص والعطل الرسمية، كما في صفحات الحضور والرواتب. التأخير بعد مهلة السماح، والوقت الذي يغطيه إذن معتمد لا يُحسب.',
                'المتعاقدون لا يظهرون (بلا حضور ولا إجازات).',
                $truncated ? 'الأيام بعد اليوم لا تُحسب بعد.' : null,
            ])),
        ];
    }
}
