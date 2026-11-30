<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A reusable review form: items with weights, copied (editable) into the reviews of a cycle. */
class ReviewTemplate extends Model
{
    protected $fillable = ['name', 'description', 'items', 'created_by'];

    protected function casts(): array
    {
        return ['items' => 'array'];
    }
}
