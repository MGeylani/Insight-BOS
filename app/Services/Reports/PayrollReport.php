<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\Hr\PayrollCost;

/**
 * Payroll over a range of months, from the approved (and paid) runs: by month, person and department.
 * The same numbers as «الرواتب ← تقرير التكلفة», which also spreads the cost over projects. Needs payroll.view.
 */
class PayrollReport extends Report
{
    public function key(): string
    {
        return 'payroll';
    }

    public function label(): string
    {
        return 'الرواتب';
    }

    public function group(): string
    {
        return 'team';
    }

    public function description(): string
    {
        return 'كشوف الرواتب المعتمدة لفترة من الأشهر: الأساسي والبدلات، المكافآت والعمولات، الخصومات، الصافي والتكلفة، حسب الشهر والموظف والقسم.';
    }

    public function allowed(User $u): bool
    {
        return $u->hasPermission('payroll.view');
    }

    public function filters(User $u): array
    {
        return [
            ['type' => 'period', 'default' => 'year', 'unit' => 'month'],
            ['type' => 'select', 'key' => 'drafts', 'label' => 'الكشوف', 'options' => ['0' => 'المعتمدة فقط', '1' => 'مع غير المعتمدة'], 'default' => '0'],
        ];
    }

    public function build(array $p, User $u): array
    {
        $r = PayrollCost::report($p['from'], $p['to'], $p['drafts'] === '1');
        $money = ['salary', 'bonus', 'commission', 'deductions', 'net', 'cost'];
        $cols = fn (string $first, bool $people = true) => [
            self::col('label', $first),
            ...($people ? [self::col('people', 'الموظفون', 'int')] : []),
            self::col('salary', 'الأساسي والبدلات', 'money'),
            self::col('bonus', 'مكافآت', 'money'),
            self::col('commission', 'عمولات', 'money'),
            self::col('deductions', 'خصومات', 'money'),
            self::col('net', 'الصافي', 'money'),
            self::col('cost', 'التكلفة', 'money'),
        ];
        $t = $r['totals'];
        $total = ['label' => 'المجموع'] + array_intersect_key($t, array_flip([...$money, 'people']));
        $statuses = ['draft' => 'مسودة', 'review' => 'بانتظار الاعتماد', 'approved' => 'معتمد', 'paid' => 'مُسلَّم'];
        $months = array_map(function ($m) use ($r, $statuses) {
            $status = collect($r['runs'])->firstWhere('month', $m['month'])['status'] ?? null;

            return ['label' => $m['month'].($status && ! in_array($status, ['approved', 'paid'], true) ? ' ('.$statuses[$status].')' : '')] + $m;
        }, $r['months']);

        return [
            'summary' => [
                self::stat('صافي الرواتب', $t['net'], 'money'),
                self::stat('التكلفة على الشركة', $t['cost'], 'money', null, 'المستحق قبل أقساط السلف'),
                self::stat('مكافآت وعمولات', round($t['bonus'] + $t['commission'], 2), 'money'),
                self::stat('خصومات', $t['deductions'], 'money'),
                self::stat('الكشوف', count($r['runs'])),
                self::stat('الموظفون', $t['people']),
            ],
            'sections' => [
                self::section('months', 'حسب الشهر', $cols('الشهر'), $months, $total),
                self::section('people', 'حسب الموظف', [self::col('label', 'الموظف'), self::col('department', 'القسم'), ...array_slice($cols('', false), 1)],
                    array_map(fn ($x) => ['label' => $x['name']] + $x, $r['people']), $total),
                self::section('departments', 'حسب القسم', $cols('القسم'), array_map(fn ($x) => ['label' => $x['name']] + $x, $r['departments']), $total),
            ],
            'notes' => [
                'التكلفة = المستحقات (الأساسي والبدلات والمكافآت والعمولات) ناقص خصومات الراتب. الصافي بعد أقساط السلف أيضاً.',
                'توزيع التكلفة على المشاريع في «الرواتب ← تقرير التكلفة».',
            ],
            'links' => [['label' => 'تقرير تكلفة الرواتب حسب المشروع', 'href' => "/hr/payroll/report?from={$p['from']}&to={$p['to']}"]],
        ];
    }
}
