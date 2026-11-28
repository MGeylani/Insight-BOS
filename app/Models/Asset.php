<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Equipment and devices. Book value is computed (straight-line by month), never stored.
 * Visibility (assets.view): own = what they hold or created; assigned/all = everything.
 */
class Asset extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tag', 'name', 'asset_category_id', 'brand', 'model', 'serial', 'purchase_date', 'cost', 'currency', 'fx_rate', 'useful_life_months',
        'vendor_id', 'status', 'condition', 'location', 'holder_id', 'warranty_provider', 'warranty_expires_at', 'warranty_reminded_for',
        'disposed_at', 'disposal_method', 'disposal_value', 'disposal_note', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date', 'warranty_expires_at' => 'date', 'warranty_reminded_for' => 'date', 'disposed_at' => 'date',
            'cost' => 'decimal:2', 'fx_rate' => 'decimal:6', 'disposal_value' => 'decimal:2', 'useful_life_months' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class)->latest('assigned_at')->latest('id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(AssetBooking::class);
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(AssetMaintenance::class);
    }

    public function openAssignment(): ?AssetAssignment
    {
        return $this->assignments()->whereNull('returned_at')->first();
    }

    public function scopeVisibleTo(Builder $q, User $user, string $permission = 'assets.view'): Builder
    {
        return match ($user->permissionScope($permission)) {
            'all', 'assigned' => $q,
            'own' => $q->where(fn ($q) => $q->where('assets.holder_id', $user->id)->orWhere('assets.created_by', $user->id)),
            default => $q->whereRaw('1 = 0'),
        };
    }

    public function isVisibleTo(User $user, string $permission = 'assets.view'): bool
    {
        return self::query()->visibleTo($user, $permission)->whereKey($this->id)->exists();
    }

    public function lifeMonths(): ?int
    {
        return $this->useful_life_months ?? $this->category?->useful_life_months;
    }

    /** Book value in the purchase currency on a date (straight-line, monthly, down to the salvage value). */
    public function bookValue(?CarbonInterface $on = null): float
    {
        $cost = (float) $this->cost;
        $life = $this->lifeMonths();
        if (! $life || ! $this->purchase_date) {
            return $cost;
        }
        $on = Carbon::parse($this->disposed_at && (! $on || $this->disposed_at->lt($on)) ? $this->disposed_at : ($on ?? today()));
        $months = max(0, (int) floor($this->purchase_date->diffInMonths($on)));
        $salvage = $cost * (float) ($this->category?->salvage_percent ?? 0) / 100;

        return round(max($salvage, $cost - ($cost - $salvage) * min($months, $life) / $life), 2);
    }

    public function toUsd(float $amount): float
    {
        return round($amount / max((float) $this->fx_rate, 0.000001), 2);
    }

    public function warrantyState(): ?string
    {
        if (! $this->warranty_expires_at) {
            return null;
        }
        if ($this->warranty_expires_at->lt(today())) {
            return 'expired';
        }

        return $this->warranty_expires_at->lte(today()->addDays((int) config('assets.warranty_warning_days'))) ? 'soon' : 'active';
    }

    public function label(): string
    {
        return "{$this->tag} · {$this->name}";
    }
}
