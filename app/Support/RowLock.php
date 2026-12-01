<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Guards one-time operations (issue, pay, approve, deliver…) against running twice: a double click,
 * two tabs, two people at once. Call inside the operation's DB::transaction, before checking the status:
 * the row is read again with SELECT … FOR UPDATE (a second request waits here until the first commits)
 * and the model instance is refreshed in place, so the status check sees what the first request did.
 *
 * MariaDB/MySQL take a real row lock; SQLite (tests) locks the whole database for the write anyway.
 */
class RowLock
{
    public static function refresh(?Model ...$models): void
    {
        foreach ($models as $m) {
            if (! $m || ! $m->exists) {
                continue;
            }
            $row = $m->newQueryWithoutScopes()->whereKey($m->getKey())->lockForUpdate()->first();
            if ($row) {
                $m->setRawAttributes($row->getAttributes(), true);
                $m->setRelations([]);
            }
        }
    }

    /**
     * @template T
     *
     * @param  Model|list<Model|null>  $models
     * @param  Closure(): T  $fn
     * @return T
     */
    public static function run(Model|array $models, Closure $fn): mixed
    {
        return DB::transaction(function () use ($models, $fn) {
            self::refresh(...(is_array($models) ? $models : [$models]));

            return $fn();
        });
    }
}
