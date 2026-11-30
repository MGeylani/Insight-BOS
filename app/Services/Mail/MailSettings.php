<?php

namespace App\Services\Mail;

use App\Models\Setting;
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

    /** Client reminder switches. @return array{deliverables: bool, invoices: bool} */
    public static function clientReminders(): array
    {
        $s = (array) Setting::get('mail.client_reminders', []);

        return [
            'deliverables' => (bool) ($s['deliverables'] ?? config('notify.client_reminders.deliverables')),
            'invoices' => (bool) ($s['invoices'] ?? config('notify.client_reminders.invoices')),
        ];
    }
}
