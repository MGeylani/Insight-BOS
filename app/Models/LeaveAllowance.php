<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveAllowance extends Model
{
    protected $fillable = ['user_id', 'leave_type_id', 'year', 'days', 'note'];

    protected function casts(): array
    {
        return ['days' => 'float'];
    }
}
