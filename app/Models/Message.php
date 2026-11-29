<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A chat message. Replies have parent_id (one level: a reply to a reply joins the root's thread). */
class Message extends Model
{
    use SoftDeletes;

    protected $fillable = ['channel_id', 'user_id', 'parent_id', 'body', 'body_text', 'attachment_ids', 'task_id', 'edited_at', 'last_reply_at'];

    protected function casts(): array
    {
        return ['body' => 'array', 'attachment_ids' => 'array', 'edited_at' => 'datetime', 'last_reply_at' => 'datetime'];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withTrashed();
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(MessageReaction::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class)->withTrashed();
    }
}
