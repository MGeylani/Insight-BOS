<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subscription extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'category', 'vendor_id', 'cost', 'currency', 'cycle', 'renews_on', 'auto_renew', 'seats', 'account', 'owner_id', 'status', 'notes', 'reminded_for', 'created_by'];

    protected function casts(): array
    {
        return ['renews_on' => 'date', 'reminded_for' => 'date', 'cost' => 'decimal:2', 'auto_renew' => 'boolean', 'seats' => 'integer'];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function renewals(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SubscriptionRenewal::class)->orderByDesc('period_end')->orderByDesc('id');
    }

    /** Cost per month in its own currency. */
    public function monthly(): float
    {
        return round((float) $this->cost / ($this->cycle === 'yearly' ? 12 : 1), 2);
    }
}
