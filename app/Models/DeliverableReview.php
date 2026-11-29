<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The client's decision on a sent version: approved, or changes requested (a revision round). */
class DeliverableReview extends Model
{
    protected $fillable = ['deliverable_id', 'attachment_id', 'decision', 'note', 'user_id', 'author_name', 'via'];

    public function deliverable(): BelongsTo
    {
        return $this->belongsTo(Deliverable::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function authorName(): string
    {
        return $this->user?->name ?? $this->author_name ?? '—';
    }
}
