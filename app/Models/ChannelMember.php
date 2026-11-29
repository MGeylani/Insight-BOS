<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChannelMember extends Model
{
    protected $fillable = ['channel_id', 'user_id', 'is_admin', 'muted', 'last_read_message_id'];

    protected function casts(): array
    {
        return ['is_admin' => 'boolean', 'muted' => 'boolean'];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
