<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A discretionary bonus (or a one-off deduction) for a person in a month: amount (USD) and reason. */
class PayrollAdjustment extends Model
{
    protected $fillable = ['user_id', 'period', 'kind', 'amount', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['period' => 'date', 'amount' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
