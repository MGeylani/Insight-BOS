<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkLog extends Model
{
    protected $fillable = ['user_id', 'date', 'summary', 'blockers', 'rating', 'rating_note', 'rated_by', 'rated_at'];

    protected function casts(): array
    {
        return ['date' => 'date', 'rated_at' => 'datetime', 'rating' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function rater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rated_by');
    }
}
