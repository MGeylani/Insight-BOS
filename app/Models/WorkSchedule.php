<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkSchedule extends Model
{
    protected $fillable = ['effective_from', 'work_days', 'start_time', 'end_time', 'grace_minutes', 'created_by'];

    protected static function booted(): void
    {
        static::saved(fn () => \App\Services\Hr\Schedule::flush());
        static::deleted(fn () => \App\Services\Hr\Schedule::flush());
    }

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'work_days' => 'array', 'grace_minutes' => 'integer'];
    }

    /** Scheduled minutes in a working day (end − start). */
    public function dayMinutes(): int
    {
        [$sh, $sm] = array_map('intval', explode(':', $this->start_time));
        [$eh, $em] = array_map('intval', explode(':', $this->end_time));

        return max(0, ($eh * 60 + $em) - ($sh * 60 + $sm));
    }
}
