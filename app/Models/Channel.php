<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A chat channel. general / public: every chat user can read and join; private: members only;
 * department / project: members follow the department / project (kept in sync by Chat::syncAuto);
 * dm: two people (or one person's notes to self), keyed by dm_key.
 */
class Channel extends Model
{
    public const TYPES = [
        'general' => 'عامة للجميع',
        'public' => 'قناة عامة',
        'private' => 'قناة خاصة',
        'department' => 'قناة قسم',
        'project' => 'قناة مشروع',
        'dm' => 'رسالة خاصة',
    ];

    protected $fillable = ['type', 'name', 'topic', 'department_id', 'project_id', 'dm_key', 'created_by', 'archived_at', 'last_message_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'last_message_at' => 'datetime'];
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'channel_members')->withPivot(['is_admin', 'muted', 'last_read_message_id'])->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(ChannelMember::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Anyone with chat access may read it without being a member. */
    public function isOpen(): bool
    {
        return in_array($this->type, ['general', 'public'], true);
    }

    /** Members come from the department / project / the two people, not from manual adds. */
    public function isAuto(): bool
    {
        return in_array($this->type, ['general', 'department', 'project', 'dm'], true);
    }

    /** Display name; direct messages are named after the other person. */
    public function label(?User $viewer = null): string
    {
        if ($this->type !== 'dm') {
            return (string) $this->name;
        }
        $others = $this->relationLoaded('members') ? $this->members : $this->members()->get(['users.id', 'users.name']);
        $other = $others->firstWhere('id', '!=', $viewer?->id);

        return $other?->name ?? ($others->first()?->name ?? 'رسالة خاصة').($other ? '' : ' (ملاحظاتي)');
    }

    public static function dmKey(int $a, int $b): string
    {
        return min($a, $b).':'.max($a, $b);
    }
}
