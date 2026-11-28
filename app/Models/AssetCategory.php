<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssetCategory extends Model
{
    protected $fillable = ['name', 'useful_life_months', 'salvage_percent', 'sort'];

    protected function casts(): array
    {
        return ['useful_life_months' => 'integer', 'salvage_percent' => 'float'];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }
}
