<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Failed sign-in limits (staff and client portal share the same login page):
 *  - 5 failures a minute for one email from one IP address;
 *  - 20 failures in 15 minutes for one email from anywhere (guessing from many addresses);
 *  - 5 wrong two-step codes a minute for one account.
 * The route also keeps `throttle:20,1` per IP for everything. A success clears the email+IP counter.
 */
class LoginThrottle
{
    public const PER_EMAIL_IP = [5, 60];

    public const PER_EMAIL = [20, 900];

    public const TWO_FACTOR = [5, 60];

    public static function ensureCanTry(string $email, string $ip): void
    {
        foreach (self::keys($email, $ip) as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                self::fail('email', RateLimiter::availableIn($key));
            }
        }
    }

    public static function failed(string $email, string $ip): void
    {
        foreach (self::keys($email, $ip) as $key => [, $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }

    public static function succeeded(string $email, string $ip): void
    {
        RateLimiter::clear(array_key_first(self::keys($email, $ip)));
    }

    public static function ensureCanTryCode(int $userId): void
    {
        $key = "login-2fa:$userId";
        if (RateLimiter::tooManyAttempts($key, self::TWO_FACTOR[0])) {
            self::fail('code', RateLimiter::availableIn($key));
        }
    }

    public static function failedCode(int $userId): void
    {
        RateLimiter::hit("login-2fa:$userId", self::TWO_FACTOR[1]);
    }

    public static function clearCode(int $userId): void
    {
        RateLimiter::clear("login-2fa:$userId");
    }

    /** @return array<string, array{int, int}> */
    private static function keys(string $email, string $ip): array
    {
        $email = Str::lower(trim($email));

        return [
            "login:$email|$ip" => self::PER_EMAIL_IP,
            "login-email:$email" => self::PER_EMAIL,
        ];
    }

    /** The message under the field (a redirect back on the page; 429 for a JSON request). */
    private static function fail(string $field, int $seconds): never
    {
        $wait = $seconds >= 120 ? ceil($seconds / 60).' دقيقة' : $seconds.' ثانية';
        $e = ValidationException::withMessages([$field => "محاولات كثيرة. حاول بعد $wait."]);
        $e->status = 429;

        throw $e;
    }
}
