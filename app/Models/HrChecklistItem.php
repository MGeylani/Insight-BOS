<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrChecklistItem extends Model
{
    protected $fillable = ['hr_checklist_id', 'title', 'owner', 'due_date', 'done_at', 'done_by', 'sort'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'done_at' => 'datetime'];
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(HrChecklist::class, 'hr_checklist_id');
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
