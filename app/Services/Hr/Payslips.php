<?php

namespace App\Services\Hr;

use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;

/**
 * Payslips stay with finance: staff never see payslips, runs or receipts. Whoever hands salaries over
 * (payroll.pay: the accountant and the finance manager; the system admin passes every check) prints them once
 * the run is approved; the employee signs the printed payslip on receipt and it is archived in finance
 * (its photo is the proof of the handover, see Payroll::deliver).
 */
class Payslips
{
    public static function canPrint(User $user, PayrollRun $run): bool
    {
        return $user->hasPermission('payroll.pay') && in_array($run->status, ['approved', 'paid'], true);
    }
}
