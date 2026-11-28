<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceSession extends Model
{
    protected $fillable = [
        'user_id', 'check_in_at', 'check_out_at', 'in_ip', 'out_ip', 'auto_closed', 'note', 'edited_by',
        'in_lat', 'in_lng', 'in_accuracy', 'in_place', 'in_distance_m', 'in_place_ok',
        'out_lat', 'out_lng', 'out_accuracy', 'out_place', 'out_distance_m', 'out_place_ok',
    ];

    protected function casts(): array
    {
        return ['check_in_at' => 'datetime', 'check_out_at' => 'datetime', 'auto_closed' => 'boolean', 'in_place_ok' => 'boolean', 'out_place_ok' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Minutes worked (an open session counts up to now). */
    public function minutes(): int
    {
        return max(0, (int) floor($this->check_in_at->diffInSeconds($this->check_out_at ?? now()) / 60));
    }
}
