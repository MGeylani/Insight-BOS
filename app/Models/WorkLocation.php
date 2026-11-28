<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkLocation extends Model
{
    protected $fillable = ['name', 'user_id', 'lat', 'lng', 'radius_m'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'radius_m' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
