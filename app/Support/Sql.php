<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Small SQL expressions that differ between MariaDB/MySQL (production) and SQLite (tests). */
class Sql
{
    /** "YYYY-MM" of a datetime column. */
    public static function month(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', $column)"
            : "DATE_FORMAT($column, '%Y-%m')";
    }
}
