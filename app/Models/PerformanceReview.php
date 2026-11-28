<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PerformanceReview extends Model
{
    protected $fillable = [
        'review_cycle_id', 'user_id', 'reviewer_id', 'title', 'period_start', 'period_end', 'status',
        'self_assessment', 'self_submitted_at', 'strengths', 'improvements', 'summary', 'overall_rating',
        'shared_at', 'acknowledged_at', 'employee_comment', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date', 'period_end' => 'date', 'self_submitted_at' => 'datetime',
            'shared_at' => 'datetime', 'acknowledged_at' => 'datetime', 'overall_rating' => 'integer',
        ];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'review_cycle_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function goals(): HasMany
    {
        return $this->hasMany(ReviewGoal::class)->orderBy('sort')->orderBy('id');
    }

    /** Weighted average of the reviewer's goal scores (1–5), or null while none are scored. */
    public function goalScore(string $field = 'manager_score'): ?float
    {
        $scored = $this->goals->whereNotNull($field);
        $w = $scored->sum('weight');

        return $w ? round($scored->sum(fn ($g) => $g->$field * $g->weight) / $w, 2) : null;
    }
}
