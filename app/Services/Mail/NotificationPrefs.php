<?php

namespace App\Services\Mail;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Each person chooses, per notification group, where it reaches them: in-app only, in-app + email now,
 * or in-app + a daily digest email (config/notify.php → groups). In-app is always on.
 */
class NotificationPrefs
{
    /** @return array<string, array{label: string, hint: string, default: string, locked: bool}> */
    public static function groups(): array
    {
        return collect(config('notify.groups'))->map(fn ($g) => ['label' => $g['label'], 'hint' => $g['hint'] ?? '', 'default' => $g['default'], 'locked' => ! empty($g['locked'])])->all();
    }

    /**
     * The channels this person may choose per group, after the admin's «الرسائل التلقائية»:
     * in-app always; email when automatic email is on and the group's audience reaches them; the digest likewise
     * and only when the digest's audience reaches them (managers by default).
     *
     * @return array<string, list<string>>
     */
    public static function allowed(User $user): array
    {
        $auto = MailSettings::automation();
        $digest = $auto['enabled'] && MailSettings::reaches($auto['digest'], $user);
        $out = [];
        foreach ($auto['groups'] as $key => $audience) {
            $mail = $auto['enabled'] && self::mailable($user) && MailSettings::reaches($audience, $user);
            $out[$key] = array_values(array_filter(['app', $mail ? 'mail' : null, $mail && $digest ? 'digest' : null]));
        }

        return $out;
    }

    /** The group a notification kind belongs to: listed kinds first, then the first matching prefix. */
    public static function groupOf(string $kind): string
    {
        $groups = (array) config('notify.groups');
        foreach ($groups as $key => $g) {
            if (in_array($kind, $g['kinds'] ?? [], true)) {
                return $key;
            }
        }
        foreach ($groups as $key => $g) {
            foreach ($g['prefixes'] ?? [] as $p) {
                if ($p === '' || str_starts_with($kind, $p)) {
                    return $key;
                }
            }
        }

        return 'other';
    }

    /** The person's choice per group (what they saved, else the default). @return array<string, string> group => app | mail | digest */
    public static function chosen(User $user): array
    {
        $mine = (array) ($user->notify_prefs ?? []);
        $out = [];
        foreach (self::groups() as $key => $g) {
            $v = $mine[$key] ?? $g['default'];
            $out[$key] = array_key_exists($v, config('notify.channels')) ? $v : $g['default'];
        }

        return $out;
    }

    /** What actually applies: the choice, or in-app only where the admin does not allow it. @return array<string, string> */
    public static function of(User $user): array
    {
        $allowed = self::allowed($user);
        $out = [];
        foreach (self::chosen($user) as $key => $c) {
            $out[$key] = in_array($c, $allowed[$key] ?? ['app'], true) ? $c : 'app';
        }

        return $out;
    }

    public static function channelFor(User $user, string $kind): string
    {
        return self::of($user)[self::groupOf($kind)] ?? 'app';
    }

    /** @param array<string, string> $prefs */
    public static function save(User $user, array $prefs): void
    {
        $allowed = self::allowed($user);
        $clean = array_intersect_key((array) ($user->notify_prefs ?? []), self::groups());
        foreach (self::groups() as $key => $g) {
            if (isset($prefs[$key]) && in_array($prefs[$key], $allowed[$key] ?? ['app'], true)) {
                $clean[$key] = $prefs[$key];
            }
        }
        $user->forceFill(['notify_prefs' => $clean])->saveQuietly();
    }

    /** Can this account receive notification emails at all? (Portal accounts get their own client emails.) */
    public static function mailable(User $user): bool
    {
        return $user->is_active && ! $user->trashed() && $user->email && ! $user->isPortal();
    }

    /** The email for one notification sent «now». @param array<string, mixed> $data */
    public static function mailNow(User $user, array $data): void
    {
        $kind = (string) ($data['kind'] ?? 'other');
        $title = (string) ($data['title'] ?? 'إشعار جديد');
        [$subject, $m] = MailTexts::mail('notify.instant', [
            'الاسم' => $user->name,
            'عنوان_الإشعار' => $title,
            'نص_الإشعار' => $data['body'] ?? '',
        ], [
            'preview' => $data['body'] ?? null,
            'button' => ['label' => 'فتح في Insight BOS', 'url' => url((string) ($data['url'] ?? '/dashboard'))],
            'footer' => 'تصلك هذه الرسالة حسب تفضيلات الإشعار في ملفك الشخصي ('.url('/profile').').',
        ]);
        Outbox::toUser($user, $subject, $m, 'notify.'.$kind);
    }

    /**
     * Daily: one email per person with the unread notifications of their «digest» groups since the last digest.
     */
    public static function sendDigests(): int
    {
        if (! MailSettings::automation()['enabled']) {
            return 0;
        }
        $n = 0;
        User::where('is_active', true)->whereNotNull('email')->get()->each(function (User $user) use (&$n) {
            if (! self::mailable($user)) {
                return;
            }
            $groups = array_keys(array_filter(self::of($user), fn ($c) => $c === 'digest'));
            if (! $groups) {
                return;
            }
            $since = $user->digest_sent_at ?? now()->subDay();
            $items = $user->unreadNotifications()->where('created_at', '>', $since)->oldest()->limit(300)->get()
                ->filter(fn (DatabaseNotification $x) => in_array(self::groupOf((string) ($x->data['kind'] ?? 'other')), $groups, true));
            $user->forceFill(['digest_sent_at' => now()])->saveQuietly();
            if ($items->isEmpty()) {
                return;
            }
            $labels = self::groups();
            $count = $items->count();
            [$subject, $m] = MailTexts::mail('notify.digest', [
                'الاسم' => $user->name,
                'العدد' => $count,
                'الإشعارات' => MailTexts::count($count, ['إشعار واحد', 'إشعاران', 'إشعارات', 'إشعاراً']),
            ], [
                'items' => $items->take(60)->map(fn (DatabaseNotification $x) => [
                    'title' => (string) ($x->data['title'] ?? 'إشعار'),
                    'meta' => implode(' · ', array_filter([$labels[self::groupOf((string) ($x->data['kind'] ?? 'other'))]['label'] ?? null,
                        isset($x->data['body']) ? mb_substr((string) $x->data['body'], 0, 120) : null, Outbox::ltr($x->created_at, 'Y-m-d H:i')])),
                    'url' => url((string) ($x->data['url'] ?? '/dashboard')),
                ])->values()->all(),
                'after' => $count > 60 ? ['والبقية في النظام.'] : [],
                'button' => ['label' => 'فتح Insight BOS', 'url' => url('/dashboard')],
                'footer' => 'غيّر ما يصلك بالبريد من ملفك الشخصي ← تفضيلات الإشعار.',
            ]);
            Outbox::toUser($user, $subject, $m, 'notify.digest');
            $n++;
        });

        return $n;
    }
}
