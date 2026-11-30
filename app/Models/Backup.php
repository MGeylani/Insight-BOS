<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Backup extends Model
{
    protected $fillable = ['name', 'size', 'status', 'storage_connection_id', 'provider', 'external_id', 'url', 'local_path', 'tables', 'rows', 'encrypted', 'error', 'created_by'];

    protected $hidden = ['local_path'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'tables' => 'integer', 'rows' => 'integer', 'encrypted' => 'boolean'];
    }

    public function storageConnection(): BelongsTo
    {
        return $this->belongsTo(StorageConnection::class);
    }
}
