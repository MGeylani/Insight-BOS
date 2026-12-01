<?php

namespace Tests\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Creates one valid row for any model straight from the database schema (SQLite in tests):
 * required columns get plausible values, enum columns a value their CHECK allows, and every
 * foreign key a forged parent row. Used by the route audit, which needs a real record behind
 * every route parameter without a factory per model.
 */
class RecordForge
{
    /** @var array<string, int> table => id */
    private array $made = [];

    /** @var array<string, class-string<Model>> */
    private array $models = [];

    /** @var array<string, true> tables being forged right now (cycle guard) */
    private array $stack = [];

    public function __construct()
    {
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (class_exists($class) && is_subclass_of($class, Model::class)) {
                $this->models[(new $class)->getTable()] = $class;
            }
        }
    }

    /**
     * @param  class-string<Model>  $class
     */
    public function make(string $class, array $overrides = []): Model
    {
        $model = new $class;
        $id = $this->row($model->getTable(), $overrides);
        $query = $class::query()->withoutGlobalScopes();
        if ($model->getKeyName() !== 'id') {
            $id = DB::table($model->getTable())->where('rowid', $id)->value($model->getKeyName());
        }

        return $query->findOrFail($id);
    }

    public function row(string $table, array $overrides = []): int
    {
        if (! $overrides && isset($this->made[$table])) {
            return $this->made[$table];
        }
        $this->stack[$table] = true;

        $columns = Schema::getColumns($table);
        $foreign = [];
        foreach (Schema::getForeignKeys($table) as $fk) {
            $foreign[$fk['columns'][0]] = $fk['foreign_table'];
        }
        $checks = $this->checks($table);
        $uniques = $this->uniqueColumns($table);

        $values = [];
        $later = [];
        foreach ($columns as $col) {
            $name = $col['name'];
            if (array_key_exists($name, $overrides) || $col['auto_increment'] || $name === 'id') {
                continue;
            }
            if (isset($foreign[$name])) {
                $parent = $foreign[$name];
                if ($col['nullable']) {
                    $later[$name] = $parent;

                    continue;
                }
                $values[$name] = isset($this->stack[$parent]) ? ($this->made[$parent] ?? 1) : $this->row($parent);

                continue;
            }
            if (str_ends_with($name, '_type') && ! isset($checks[$name]) && isset($values[substr($name, 0, -5).'_id']) === false
                && collect($columns)->contains('name', substr($name, 0, -5).'_id')) {
                if ($col['nullable']) {
                    continue;
                }
                $values[$name] = 'client';
                $values[substr($name, 0, -5).'_id'] = $this->row('clients');

                continue;
            }
            if (isset($values[$name])) {
                continue;
            }
            if ($col['nullable'] || $col['default'] !== null) {
                if (isset($checks[$name]) && ! $col['nullable'] && $col['default'] === null) {
                    $values[$name] = $checks[$name][0];
                }

                continue;
            }
            $values[$name] = isset($checks[$name]) ? $checks[$name][0] : $this->value($name, $col['type_name'], isset($uniques[$name]));
        }

        foreach ($values as $k => $v) {
            if (isset($uniques[$k]) && is_string($v) && ! isset($checks[$k])) {
                $values[$k] = $v.'-'.Str::lower(Str::random(6));
            }
        }

        $id = DB::table($table)->insertGetId(array_merge($values, $overrides));
        if (! $overrides) {
            $this->made[$table] = (int) $id;
        }
        unset($this->stack[$table]);
        // Optional parents last, so a cycle (client ↔ primary contact) finds this row already there.
        foreach ($later as $name => $parent) {
            if ($parent === $table || isset($this->stack[$parent])) {
                continue;
            }
            try {
                DB::table($table)->where('id', $id)->update([$name => $this->row($parent)]);
            } catch (\Throwable) {
                // leave it empty
            }
        }

        return (int) $id;
    }

    private function value(string $name, string $type, bool $unique): mixed
    {
        $type = strtolower($type);
        if (str_contains($name, 'email')) {
            return 'forge'.Str::lower(Str::random(8)).'@example.test';
        }
        if (str_contains($type, 'json')) {
            return '[]';
        }
        if (in_array($type, ['date'], true) || str_ends_with($name, '_on') || $name === 'date' || $name === 'month') {
            return $name === 'month' ? now()->format('Y-m') : now()->toDateString();
        }
        if (str_contains($type, 'datetime') || str_contains($type, 'timestamp') || str_ends_with($name, '_at')) {
            return now()->toDateTimeString();
        }
        if (str_contains($type, 'time')) {
            return '09:00:00';
        }
        if (str_contains($type, 'int') || str_contains($type, 'bool')) {
            return str_starts_with($name, 'is_') || str_contains($type, 'bool') ? 0 : 1;
        }
        if (str_contains($type, 'decimal') || str_contains($type, 'numeric') || str_contains($type, 'float') || str_contains($type, 'double') || str_contains($type, 'real')) {
            return 1;
        }
        if ($name === 'currency') {
            return 'USD';
        }
        if (in_array($name, ['token', 'code', 'key', 'slug', 'number'], true) || $unique) {
            return Str::lower(Str::random(16));
        }

        return 'Forge '.$name;
    }

    /** @return array<string, list<string>> column => allowed values from SQLite CHECK (... in (...)) */
    private function checks(string $table): array
    {
        $sql = (string) DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql');
        preg_match_all('/check\s*\(\s*"?(\w+)"?\s+in\s*\(([^)]*)\)\s*\)/i', $sql, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $hit) {
            preg_match_all("/'((?:[^']|'')*)'/", $hit[2], $vals);
            $out[$hit[1]] = array_map(fn ($v) => str_replace("''", "'", $v), $vals[1]);
        }

        return $out;
    }

    /** @return array<string, true> */
    private function uniqueColumns(string $table): array
    {
        $out = [];
        foreach (Schema::getIndexes($table) as $idx) {
            if ($idx['unique'] && ! $idx['primary']) {
                foreach ($idx['columns'] as $c) {
                    $out[$c] = true;
                }
            }
        }

        return $out;
    }

    /** The model class for a morph alias or class name (unused aliases fall back to the class). */
    public static function morphClass(string $alias): string
    {
        return Relation::getMorphedModel($alias) ?? $alias;
    }
}
