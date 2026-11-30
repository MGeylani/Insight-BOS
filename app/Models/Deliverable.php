<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Something the agency hands to the client for approval (a design, a video, a document). Its files are
 * attachments (type `deliverable`) chained into versions by previous_id; the client reviews the version
 * that was last sent, comments on it and approves it or asks for changes (one revision round each time).
 */
class Deliverable extends Model
{
    use SoftDeletes;

    public const STATUSES = ['draft', 'sent', 'changes', 'approved', 'cancelled'];

    protected $fillable = ['project_id', 'client_id', 'task_id', 'contract_schedule_id', 'title', 'description', 'due_date', 'revisions_allowed', 'created_by'];

    protected $hidden = ['link_hash'];

    protected function casts(): array
    {
        return [
            'due_date' => 'date', 'sent_at' => 'datetime', 'approved_at' => 'datetime', 'link_expires_at' => 'datetime',
            'revisions_allowed' => 'integer', 'revision_count' => 'integer', 'sent_version' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ContractSchedule::class, 'contract_schedule_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(DeliverableReview::class)->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** All files of the deliverable (every version). */
    public function files(): HasMany
    {
        return $this->hasMany(Attachment::class, 'attachable_id')->where('attachable_type', 'deliverable');
    }

    /** Is it waiting for the client's decision? */
    public function awaitsClient(): bool
    {
        return $this->status === 'sent';
    }

    /** More rounds of changes than the contract allows. */
    public function overRevisions(): bool
    {
        return $this->revisions_allowed !== null && $this->revision_count > $this->revisions_allowed;
    }

    public function isOverdue(): bool
    {
        return $this->due_date && in_array($this->status, ['draft', 'changes'], true) && $this->due_date->lt(today());
    }

    /** The client sees what was sent to them at least once. */
    public function scopeForClient(Builder $q, int $clientId): Builder
    {
        return $q->where('deliverables.client_id', $clientId)->whereNotNull('deliverables.sent_at')->where('deliverables.status', '!=', 'cancelled');
    }

    /** Staff see a deliverable when they see its project. */
    public function isVisibleTo(User $user, string $permission = 'projects.view'): bool
    {
        return $this->project !== null && $this->project->isVisibleTo($user, $permission);
    }
}
