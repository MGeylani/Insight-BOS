<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    protected $fillable = ['name', 'kind', 'color', 'days_per_year', 'is_paid', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['days_per_year' => 'float', 'is_paid' => 'boolean', 'is_active' => 'boolean'];
    }
}
