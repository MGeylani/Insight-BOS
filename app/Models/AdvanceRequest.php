<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An employee asking for a salary advance (only when payroll allows requests). Approval hands out an Advance. */
class AdvanceRequest extends Model
{
    protected $fillable = ['user_id', 'amount', 'reason', 'repay_mode', 'instalments'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'decided_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(Advance::class);
    }
}
