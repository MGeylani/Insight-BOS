<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A share of an approved expense carried by a client / project (or by the company when both are empty). */
class ExpenseAllocation extends Model
{
    protected $fillable = ['expense_id', 'client_id', 'project_id', 'percent'];

    protected function casts(): array
    {
        return ['percent' => 'float'];
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }
}
