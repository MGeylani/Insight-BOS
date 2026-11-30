<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An earning or deduction on a payroll line, in USD. `edited` = changed by hand; recalculation keeps it. */
class PayrollItem extends Model
{
    protected $fillable = [
        'payroll_line_id', 'kind', 'direction', 'label', 'amount', 'quantity', 'rate', 'meta', 'advance_id', 'adjustment_id', 'edited', 'suggested', 'note', 'edited_by',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'quantity' => 'decimal:2', 'rate' => 'decimal:4', 'suggested' => 'decimal:2', 'meta' => 'array', 'edited' => 'boolean'];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(PayrollLine::class, 'payroll_line_id');
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(Advance::class);
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(PayrollAdjustment::class, 'adjustment_id');
    }

    /** Identity of an automatic item across recalculations. */
    public function key(): string
    {
        return $this->kind.':'.($this->advance_id ?? $this->adjustment_id ?? '');
    }
}
