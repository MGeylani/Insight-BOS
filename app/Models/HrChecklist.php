<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrChecklist extends Model
{
    protected $fillable = ['employee_id', 'kind', 'title', 'completed_at', 'created_by'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(HrChecklistItem::class)->orderBy('sort')->orderBy('id');
    }
}
