<?php

namespace App\Services\Auth;

use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Two-step sign-in: the password, then a 6-digit code from an authenticator app (or a one-time recovery code).
 *
 * Required (while the «security.two_factor_managers» switch is on, the default) for the system admin and for
 * anyone holding a permission that can change money, salaries, users or settings (MANAGER_PERMISSIONS).
 * Everyone else may turn it on from «حسابي». Guests and portal accounts are never asked.
 */
class TwoFactor
{
    /** Holding any of these (at any scope) makes two-step sign-in required. */
    public const MANAGER_PERMISSIONS = [
        'users.manage', 'settings.manage', 'settings.storage',
        'finance.edit', 'finance.delete', 'finance.approve',
        'payroll.prepare', 'payroll.approve', 'payroll.pay',
    ];

    public const RECOVERY_CODES = 8;

    public static function enforced(): bool
    {
        return (bool) Setting::get('security.two_factor_managers', config('security.two_factor_managers', true));
    }

    public static function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && $user->two_factor_secret !== null;
    }

    /** Must this person set up two-step sign-in before using the system? */
    public static function required(User $user): bool
    {
        if ($user->is_guest || ! self::enforced()) {
            return false;
        }
        if ($user->is_super_admin) {
            return true;
        }
        foreach (self::MANAGER_PERMISSIONS as $p) {
            if ($user->hasPermission($p)) {
                return true;
            }
        }

        return false;
    }

    /** Starts (or restarts) setup: a new secret, not active until a code from it is confirmed. */
    public static function begin(User $user): string
    {
        $secret = Totp::newSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();

        return $secret;
    }

    /** @return array{secret: string, uri: string, qr: string}|null the pending setup to show */
    public static function pending(User $user): ?array
    {
        if (self::enabled($user) || ! $user->two_factor_secret) {
            return null;
        }
        $uri = Totp::uri($user->two_factor_secret, $user->email, self::issuer());

        return ['secret' => trim(chunk_split($user->two_factor_secret, 4, ' ')), 'uri' => $uri, 'qr' => Totp::qrSvg($uri)];
    }

    /**
     * @return list<string> the recovery codes, shown once
     */
    public static function confirm(User $user, string $code): array
    {
        if (self::enabled($user) || ! $user->two_factor_secret) {
            throw ValidationException::withMessages(['code' => 'ابدأ الإعداد أولاً.']);
        }
        $step = Totp::verify($user->two_factor_secret, $code);
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'الرمز غير صحيح. تأكد من وقت الهاتف وأعد المحاولة.']);
        }
        $codes = self::newRecoveryCodes();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step, 'two_factor_recovery_codes' => $codes])->save();
        ActivityLogger::log('auth.two_factor_enabled', $user, 'تفعيل التحقق بخطوتين');

        return $codes;
    }

    /** @return list<string> */
    public static function regenerateRecoveryCodes(User $user): array
    {
        $codes = self::newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();
        ActivityLogger::log('auth.two_factor_codes', $user, 'رموز استرداد جديدة للتحقق بخطوتين');

        return $codes;
    }

    public static function disable(User $user, ?User $by = null): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
        ActivityLogger::log('auth.two_factor_disabled', $user, $by && $by->id !== $user->id
            ? "إعادة ضبط التحقق بخطوتين بواسطة {$by->name}" : 'إيقاف التحقق بخطوتين');
    }

    /**
     * Checks a code at sign-in: an authenticator code (each one once) or a recovery code (consumed).
     */
    public static function check(User $user, string $code): bool
    {
        if (! self::enabled($user)) {
            return false;
        }
        $code = trim($code);
        $step = Totp::verify($user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step !== null) {
            $user->forceFill(['two_factor_last_step' => $step])->save();

            return true;
        }
        $codes = $user->two_factor_recovery_codes ?? [];
        $typed = Str::upper(preg_replace('/\s+/', '', $code));
        foreach ($codes as $i => $c) {
            if (hash_equals($c, $typed)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                ActivityLogger::log('auth.two_factor_recovery', $user, 'دخول برمز استرداد (بقي '.count($codes).')');

                return true;
            }
        }

        return false;
    }

    public static function recoveryLeft(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    /** @return list<string> */
    private static function newRecoveryCodes(): array
    {
        return collect(range(1, self::RECOVERY_CODES))
            ->map(fn () => Str::upper(Str::random(5)).'-'.Str::upper(Str::random(5)))
            ->all();
    }

    private static function issuer(): string
    {
        return (string) Setting::get('company.name', 'Insight Media').' BOS';
    }
}
