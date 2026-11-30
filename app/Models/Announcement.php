<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Announcement extends Model
{
    use SoftDeletes;

    public const KINDS = ['news' => 'خبر', 'circular' => 'تعميم', 'policy' => 'سياسة', 'event' => 'مناسبة'];

    public const AUDIENCES = ['all' => 'الجميع', 'departments' => 'أقسام', 'teams' => 'فرق', 'users' => 'أشخاص'];

    protected $fillable = ['title', 'body', 'body_text', 'kind', 'audience', 'audience_ids', 'pinned', 'requires_ack', 'ack_due', 'pinned_until', 'created_by', 'edited_at', 'published_at', 'publish_at'];

    protected function casts(): array
    {
        return [
            'body' => 'array', 'audience_ids' => 'array', 'pinned' => 'boolean', 'requires_ack' => 'boolean',
            'ack_due' => 'date', 'pinned_until' => 'datetime', 'edited_at' => 'datetime', 'published_at' => 'datetime', 'publish_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /** draft | scheduled | published */
    public function state(): string
    {
        return $this->published_at ? 'published' : ($this->publish_at ? 'scheduled' : 'draft');
    }

    /** Pinned and not past its pin date. */
    public function isPinned(): bool
    {
        return $this->pinned && ($this->pinned_until === null || $this->pinned_until->isFuture());
    }

    public function isVisibleTo(User $user): bool
    {
        return \App\Services\Comms\Announcements::canSee($user, $this);
    }
}
