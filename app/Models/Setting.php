<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    /** @var array<string, mixed> values already read in this process (cleared on put and at each app boot) */
    private static array $memo = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        if (! array_key_exists($key, self::$memo)) {
            // Wrapped, so a setting that was never saved is cached too (the cache treats a bare null as a miss,
            // which cost three queries per read on every page).
            self::$memo[$key] = Cache::rememberForever("setting.v2.$key", fn () => ['v' => static::find($key)?->value])['v'];
        }

        return self::$memo[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget("setting.v2.$key");
        unset(self::$memo[$key]);
    }

    public static function flushMemo(): void
    {
        self::$memo = [];
    }
}
