<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A person's own working days from a date on (see Services\Hr\Schedule::workDays). */
class UserSchedule extends Model
{
    protected $fillable = ['user_id', 'effective_from', 'work_days', 'created_by'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'work_days' => 'array'];
    }
}
