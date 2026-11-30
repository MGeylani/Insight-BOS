<?php

/*
| Payroll (phase 9). One monthly run in USD, paid at the start of the next month.
| The switches below are the defaults; the saved settings live in Setting `payroll.settings`.
*/

return [
    'currency' => 'USD',

    'statuses' => [
        'draft' => 'مسودة',
        'review' => 'بانتظار الاعتماد',
        'approved' => 'معتمد',
        'paid' => 'مصروف',
    ],

    // kind => [label, direction]
    'kinds' => [
        'base' => ['الراتب الأساسي', 'earning'],
        'allowances' => ['البدلات', 'earning'],
        'bonus' => ['مكافأة', 'earning'],
        'commission' => ['عمولة المبيعات', 'earning'],
        'absence' => ['غياب بلا إذن', 'deduction'],
        'unpaid_leave' => ['إجازة بدون أجر', 'deduction'],
        'lateness' => ['التأخير', 'deduction'],
        'advance' => ['قسط سلفة', 'deduction'],
        'deduction' => ['خصم', 'deduction'],
    ],

    'payment_methods' => ['transfer' => 'تحويل', 'cash' => 'نقداً'],

    'repay_modes' => ['once' => 'دفعة واحدة من الراتب التالي', 'instalments' => 'أقساط شهرية'],

    'defaults' => [
        'deduct_absence' => true,      // a working day with no attendance and no leave
        'deduct_unpaid_leave' => true, // approved leave of an unpaid type
        'deduct_lateness' => false,    // late minutes not covered by the monthly permission balance
        'advance_requests' => false,   // employees may request a salary advance themselves
        'email_payslips' => true,      // email each person their payslip (PDF) when the run is paid
        'cash_account_id' => null,     // where cash salaries are paid from
        'transfer_account_id' => null, // where transfers are paid from
        'expense_category_id' => null, // «رواتب وأجور» when empty
    ],
];
