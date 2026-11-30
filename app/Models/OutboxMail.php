<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One email waiting in (or sent from) the outbox. See App\Services\Mail\Outbox. */
class OutboxMail extends Model
{
    protected $fillable = [
        'to_email', 'to_name', 'cc', 'reply_to', 'user_id', 'kind', 'subject', 'html', 'attachments',
        'subject_type', 'subject_id', 'status', 'attempts', 'error', 'available_at', 'sent_at', 'created_by', 'unsubscribe_url',
    ];

    protected function casts(): array
    {
        return [
            'cc' => 'array',
            'attachments' => 'array',
            'attempts' => 'integer',
            'available_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
