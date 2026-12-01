<?php

namespace App\Services\Ops;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Phase 11 monitoring, kept on the server itself (no outside service):
 *  - every request is timed (MeasureRequests middleware); one slower than ops.slow_request_ms is written to
 *    storage/logs/slow.log and kept (the last KEEP) for «حالة النظام», with its query count and slowest query;
 *  - a query slower than ops.slow_query_ms is logged too, with the page that ran it (SQL without the values);
 *  - the queue: waiting jobs, the oldest one's age, failed jobs.
 */
class Performance
{
    public const KEEP = 40;

    private const CACHE = 'ops.slow_requests';

    private static int $queries = 0;

    /** @var array{0: float, 1: string} */
    private static array $slowest = [0.0, ''];

    /** Called once at boot: counts queries for the request and logs the slow ones. */
    public static function listen(): void
    {
        DB::listen(function (QueryExecuted $q) {
            self::$queries++;
            if ($q->time > self::$slowest[0]) {
                self::$slowest = [$q->time, $q->sql];
            }
            if ($q->time >= (int) config('ops.slow_query_ms', 500)) {
                self::log('slow query', ['ms' => round($q->time), 'sql' => Str::limit($q->sql, 1000), 'path' => self::path()]);
            }
        });
    }

    public static function begin(): void
    {
        self::$queries = 0;
        self::$slowest = [0.0, ''];
    }

    public static function finish(Request $request, float $ms, int $status): void
    {
        if ($ms < (int) config('ops.slow_request_ms', 2000)) {
            return;
        }
        $row = [
            'at' => now()->toIso8601String(), 'method' => $request->method(), 'path' => self::path($request), 'status' => $status,
            'ms' => (int) round($ms), 'queries' => self::$queries,
            'slowest_ms' => (int) round(self::$slowest[0]), 'slowest' => Str::limit(self::$slowest[1], 300),
            'user_id' => $request->user()?->id,
        ];
        self::log('slow request', $row);
        try {
            $list = (array) Cache::get(self::CACHE, []);
            array_unshift($list, $row);
            Cache::forever(self::CACHE, array_slice($list, 0, self::KEEP));
        } catch (\Throwable) {
            // monitoring never breaks the page
        }
    }

    /** @return array{count_24h: int, recent: list<array<string, mixed>>} */
    public static function slowRequests(): array
    {
        $list = (array) Cache::get(self::CACHE, []);
        $since = now()->subDay();

        return [
            'count_24h' => count(array_filter($list, fn ($r) => Carbon::parse($r['at'])->gte($since))),
            'recent' => array_slice($list, 0, 15),
        ];
    }

    /** @return array{pending: int, oldest_minutes: ?int, failed: int, failed_24h: int, last_failure: ?string} */
    public static function queue(): array
    {
        try {
            $oldest = DB::table('jobs')->min('created_at');
            $last = DB::table('failed_jobs')->latest('failed_at')->first(['failed_at', 'exception']);

            return [
                'pending' => DB::table('jobs')->count(),
                'oldest_minutes' => $oldest ? (int) floor((time() - (int) $oldest) / 60) : null,
                'failed' => DB::table('failed_jobs')->count(),
                'failed_24h' => DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count(),
                'last_failure' => $last ? Str::limit(strtok((string) $last->exception, "\n"), 300) : null,
            ];
        } catch (\Throwable) {
            return ['pending' => 0, 'oldest_minutes' => null, 'failed' => 0, 'failed_24h' => 0, 'last_failure' => null];
        }
    }

    public static function clear(): void
    {
        Cache::forget(self::CACHE);
    }

    private static function path(?Request $request = null): string
    {
        $request ??= app()->runningInConsole() ? null : request();
        if (! $request) {
            return 'console';
        }
        $route = $request->route();

        // The route's pattern (/finance/invoices/{invoice}), not ids or query strings: groups alike, no personal data.
        return $route ? '/'.ltrim($route->uri(), '/') : '/'.ltrim($request->path(), '/');
    }

    private static function log(string $what, array $context): void
    {
        try {
            Log::build(['driver' => 'daily', 'path' => storage_path('logs/slow.log'), 'days' => 14, 'level' => 'info'])->info($what, $context);
        } catch (\Throwable) {
            // never break the page for a log line
        }
    }
}
