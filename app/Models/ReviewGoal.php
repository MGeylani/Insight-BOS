<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewGoal extends Model
{
    protected $fillable = ['performance_review_id', 'title', 'target', 'weight', 'self_score', 'manager_score', 'comment', 'sort'];

    protected function casts(): array
    {
        return ['weight' => 'integer', 'self_score' => 'integer', 'manager_score' => 'integer'];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(PerformanceReview::class, 'performance_review_id');
    }
}
