<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A month's payroll (USD): draft → review → approved → paid. */
class PayrollRun extends Model
{
    protected $fillable = ['period', 'pay_date', 'status', 'notes', 'created_by'];

    protected function casts(): array
    {
        return [
            'period' => 'date', 'pay_date' => 'date', 'paid_on' => 'date',
            'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'paid_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isLocked(): bool
    {
        return in_array($this->status, ['approved', 'paid'], true);
    }

    /** "2026-12" */
    public function month(): string
    {
        return $this->period->format('Y-m');
    }

    public function label(): string
    {
        return 'رواتب '.$this->month();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by')->withTrashed();
    }
}
