<?php

namespace App\Services\Mail;

use App\Models\Employee;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

/**
 * SMTP set from the interface («الإعدادات ← البريد الصادر»): Plesk mail, from no-reply@insightpromedia.com.
 * Stored settings win over .env; with none stored the .env mailer is used (log on a fresh install).
 * The password is kept encrypted with APP_KEY and never sent back to the browser.
 */
class MailSettings
{
    public const MAILER = 'bos';

    /** @return array{enabled: bool, host: string, port: int, encryption: string, username: string, has_password: bool, from_address: string, from_name: string} */
    public static function smtp(): array
    {
        $s = (array) Setting::get('mail.smtp', []);

        return [
            'enabled' => (bool) ($s['enabled'] ?? false),
            'host' => (string) ($s['host'] ?? ''),
            'port' => (int) ($s['port'] ?? 465),
            'encryption' => in_array($s['encryption'] ?? 'ssl', ['ssl', 'tls'], true) ? ($s['encryption'] ?? 'ssl') : 'ssl',
            'username' => (string) ($s['username'] ?? ''),
            'has_password' => ! empty($s['password']),
            'from_address' => (string) ($s['from_address'] ?? '') ?: (string) config('notify.from_address'),
            'from_name' => (string) ($s['from_name'] ?? '') ?: (string) config('notify.from_name'),
        ];
    }

    /** Save the form; an empty password keeps the stored one. @param array<string, mixed> $data */
    public static function save(array $data): void
    {
        $old = (array) Setting::get('mail.smtp', []);
        $password = isset($data['password']) && $data['password'] !== '' ? Crypt::encryptString((string) $data['password']) : ($old['password'] ?? null);
        Setting::put('mail.smtp', [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'host' => trim((string) ($data['host'] ?? '')),
            'port' => (int) ($data['port'] ?? 465),
            'encryption' => ($data['encryption'] ?? 'ssl') === 'tls' ? 'tls' : 'ssl',
            'username' => trim((string) ($data['username'] ?? '')),
            'password' => $password,
            'from_address' => trim((string) ($data['from_address'] ?? '')),
            'from_name' => trim((string) ($data['from_name'] ?? '')),
        ]);
        Mail::purge(self::MAILER);
    }

    /** Is mail actually going out (SMTP from the interface, or a real mailer in .env)? */
    public static function live(): bool
    {
        $s = self::smtp();

        return ($s['enabled'] && $s['host'] !== '') || ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    /** Point the «bos» mailer at the stored SMTP and return the mailer name to send with. */
    public static function mailer(): string
    {
        $s = self::smtp();
        if (! $s['enabled'] || $s['host'] === '') {
            return (string) config('mail.default');
        }
        $stored = (array) Setting::get('mail.smtp', []);
        try {
            $password = ! empty($stored['password']) ? Crypt::decryptString($stored['password']) : null;
        } catch (\Throwable) {
            $password = null; // APP_KEY changed: the admin re-enters the password
        }
        config(['mail.mailers.'.self::MAILER => [
            'transport' => 'smtp',
            'scheme' => $s['encryption'] === 'ssl' ? 'smtps' : 'smtp',
            'host' => $s['host'],
            'port' => $s['port'],
            'username' => $s['username'] ?: null,
            'password' => $password,
            'timeout' => 20,
            'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: null,
        ]]);
        Mail::purge(self::MAILER);

        return self::MAILER;
    }

    /** @return array{address: string, name: string} */
    public static function from(): array
    {
        $s = self::smtp();

        return ['address' => $s['from_address'], 'name' => $s['from_name']];
    }

    /**
     * «الرسائل التلقائية»: the admin's switches over automatic email (account links and documents sent by hand are not affected).
     * enabled = all automatic email; groups = who may get each notification group by email (all | managers | off);
     * digest = who may choose the daily digest. Chat is in-app only, always.
     *
     * @return array{enabled: bool, groups: array<string, string>, digest: string}
     */
    public static function automation(): array
    {
        $s = (array) Setting::get('mail.automation', []);
        $ok = fn ($v, $d) => in_array($v, ['all', 'managers', 'off'], true) ? $v : $d;
        $groups = [];
        foreach ((array) config('notify.groups') as $key => $g) {
            $groups[$key] = ! empty($g['locked']) ? 'off' : $ok($s['groups'][$key] ?? null, config('notify.automation.audience', 'all'));
        }

        return [
            'enabled' => (bool) ($s['enabled'] ?? config('notify.automation.enabled', true)),
            'groups' => $groups,
            'digest' => $ok($s['digest'] ?? null, config('notify.automation.digest', 'managers')),
        ];
    }

    /** @param array{enabled?: bool, groups?: array<string, string>, digest?: string} $data */
    public static function saveAutomation(array $data): void
    {
        $groups = [];
        foreach ((array) config('notify.groups') as $key => $g) {
            if (empty($g['locked']) && in_array($data['groups'][$key] ?? null, ['all', 'managers', 'off'], true)) {
                $groups[$key] = $data['groups'][$key];
            }
        }
        Setting::put('mail.automation', [
            'enabled' => (bool) ($data['enabled'] ?? true),
            'groups' => $groups,
            'digest' => in_array($data['digest'] ?? null, ['all', 'managers', 'off'], true) ? $data['digest'] : 'managers',
        ]);
    }

    /** May this audience setting reach this person? */
    public static function reaches(string $audience, User $user): bool
    {
        return $audience === 'all' || ($audience === 'managers' && self::isManager($user));
    }

    /**
     * «المدراء»: the general manager (system admin) and anyone who manages people — a direct manager,
     * a department head, a team leader (App\Models\Employee::managedUserIds).
     */
    public static function isManager(User $user): bool
    {
        return $user->is_super_admin || Employee::managedUserIds($user)->isNotEmpty();
    }

    /** Client reminder switches. @return array{deliverables: bool, invoices: bool, monthly_report: bool} */
    public static function clientReminders(): array
    {
        $s = (array) Setting::get('mail.client_reminders', []);

        return [
            'deliverables' => (bool) ($s['deliverables'] ?? config('notify.client_reminders.deliverables')),
            'invoices' => (bool) ($s['invoices'] ?? config('notify.client_reminders.invoices')),
            'monthly_report' => (bool) ($s['monthly_report'] ?? config('notify.client_reminders.monthly_report')),
        ];
    }
}
