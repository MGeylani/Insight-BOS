<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * `once` on routes that create money records (a receipt, a vendor payment, an advance, a refund, a bonus…):
 * the same person sending the same form with the same values again within SECONDS (a double click, a
 * resubmitted page) gets it recorded once. Status changes (issue, approve, deliver) are guarded by row
 * locks in their services instead (App\Support\RowLock); this covers what creates a new row each time.
 *
 * A request that fails (validation errors, 4xx/5xx) frees the key at once, so fixing the form and sending
 * it again is never blocked. The key lives in the cache (database store on the server; Cache::add is atomic).
 */
class PreventDuplicateSubmit
{
    public const SECONDS = 10;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }
        $key = 'submit:'.sha1(json_encode([
            $request->user()?->id ?? $request->ip(), $request->method(), $request->path(), self::fingerprint($request->except('_token')),
        ]));
        if (! Cache::add($key, 1, self::SECONDS)) {
            $message = 'الطلب نفسه أُرسل قبل ثوانٍ وسُجّل مرة واحدة؛ لم يُكرَّر. تأكد من النتيجة في الصفحة.';
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $message], 409);
            }

            return back()->with('error', $message);
        }

        $response = $next($request);
        $failed = $response->getStatusCode() >= 400
            // Errors flashed by this request (not ones left from the previous page).
            || ($response instanceof RedirectResponse && $request->hasSession() && in_array('errors', $request->session()->get('_flash.new', []), true));
        if ($failed) {
            Cache::forget($key);
        }

        return $response;
    }

    private static function fingerprint(mixed $value): mixed
    {
        if ($value instanceof UploadedFile) {
            return ['file', $value->getClientOriginalName(), $value->getSize()];
        }
        if (is_array($value)) {
            ksort($value);

            return array_map(self::fingerprint(...), $value);
        }

        return $value;
    }
}
