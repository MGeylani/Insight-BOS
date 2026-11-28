<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $fillable = ['name', 'starts_on', 'ends_on'];

    protected static function booted(): void
    {
        static::saved(fn () => \App\Services\Hr\Schedule::flush());
        static::deleted(fn () => \App\Services\Hr\Schedule::flush());
    }

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }
}
