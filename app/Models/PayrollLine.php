<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One person in a payroll run. Net = earnings − deductions (computed from the items). */
class PayrollLine extends Model
{
    protected $fillable = [
        'payroll_run_id', 'user_id', 'employee_id', 'department_id', 'job_title', 'base_salary', 'allowances', 'pay_currency', 'fx_rate',
        'work_days', 'employed_days', 'day_rate', 'day_minutes', 'payment_method', 'account_id', 'payout', 'note', 'payslip_sent_at',
    ];

    protected function casts(): array
    {
        return ['base_salary' => 'decimal:2', 'allowances' => 'decimal:2', 'fx_rate' => 'decimal:6', 'day_rate' => 'decimal:4', 'payslip_sent_at' => 'datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class)->orderBy('id');
    }

    public function earnings(): float
    {
        return round((float) $this->items->where('direction', 'earning')->sum('amount'), 2);
    }

    public function deductions(): float
    {
        return round((float) $this->items->where('direction', 'deduction')->sum('amount'), 2);
    }

    public function net(): float
    {
        return round($this->earnings() - $this->deductions(), 2);
    }

    /** What the person cost the company this month: earnings less salary deductions (advance instalments are repayments, not savings). */
    public function cost(): float
    {
        return round($this->earnings() - (float) $this->items->where('direction', 'deduction')->where('kind', '!=', 'advance')->sum('amount'), 2);
    }
}
