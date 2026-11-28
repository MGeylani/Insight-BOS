<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetMaintenance extends Model
{
    protected $fillable = ['asset_id', 'type', 'title', 'vendor_id', 'scheduled_on', 'done_on', 'cost', 'currency', 'status', 'interval_months', 'notes', 'reminded_on', 'created_by'];

    protected function casts(): array
    {
        return ['scheduled_on' => 'date', 'done_on' => 'date', 'reminded_on' => 'date', 'cost' => 'decimal:2', 'interval_months' => 'integer'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withTrashed();
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    public function isOverdue(): bool
    {
        return $this->status === 'scheduled' && $this->scheduled_on->lt(today());
    }
}
