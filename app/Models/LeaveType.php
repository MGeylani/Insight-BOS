<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    protected $fillable = ['name', 'kind', 'color', 'days_per_year', 'period', 'unit', 'counts_lateness', 'is_paid', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['days_per_year' => 'float', 'is_paid' => 'boolean', 'counts_lateness' => 'boolean', 'is_active' => 'boolean'];
    }
}
