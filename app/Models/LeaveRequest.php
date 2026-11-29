<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LeaveRequest extends Model
{
    protected $fillable = ['user_id', 'leave_type_id', 'starts_on', 'ends_on', 'half_day', 'half_part', 'start_time', 'end_time', 'days', 'minutes', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note', 'created_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'half_day' => 'boolean', 'days' => 'float', 'minutes' => 'integer', 'decided_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function timeOff(): HasOne
    {
        return $this->hasOne(TimeOff::class);
    }
}
