<?php

namespace App\Services\Mail;

use App\Models\Setting;
use App\Services\Sales\QuotePdf;

/**
 * Editable email texts: subject + title + body per message (config/mail_texts.php = the defaults;
 * Setting `mail.texts` = what the admin changed). Variables are written {name} and filled at send time.
 * The branded template stays fixed (see resources/views/mail/branded.blade.php).
 */
class MailTexts
{
    public const SETTING = 'mail.texts';

    public const BUTTON = 'الزر';

    private const VAR = '/\{([\p{L}\p{N}_]+)\}/u';

    /** @return array<string, array<string, mixed>> */
    public static function catalog(): array
    {
        return (array) config('mail_texts.messages', []);
    }

    public static function exists(string $key): bool
    {
        return isset(self::catalog()[$key]);
    }

    /** @return array{subject: string, title: string, body: string} */
    public static function defaults(string $key): array
    {
        $m = self::catalog()[$key] ?? throw new \InvalidArgumentException("Unknown mail text: $key");

        return ['subject' => (string) $m['subject'], 'title' => (string) ($m['title'] ?? ''), 'body' => (string) $m['body']];
    }

    /** What the admin saved, by message. @return array<string, array{subject: string, title: string, body: string}> */
    public static function overrides(): array
    {
        return array_intersect_key((array) Setting::get(self::SETTING, []), self::catalog());
    }

    /** The texts in force for a message. @return array{subject: string, title: string, body: string} */
    public static function get(string $key): array
    {
        return array_merge(self::defaults($key), array_intersect_key(self::overrides()[$key] ?? [], array_flip(['subject', 'title', 'body'])));
    }

    /** Variables a message offers (its own + the company name). @return list<string> */
    public static function varsFor(string $key): array
    {
        return array_values(array_unique([...(self::catalog()[$key]['vars'] ?? []), 'الشركة']));
    }

    /** Names written in braces that this message does not know (they are sent as written). @param array<string, string> $texts @return list<string> */
    public static function unknown(string $key, array $texts): array
    {
        $known = [...self::varsFor($key), self::BUTTON];
        $found = [];
        foreach ($texts as $t) {
            preg_match_all(self::VAR, (string) $t, $mm);
            $found = [...$found, ...$mm[1]];
        }

        return array_values(array_unique(array_diff($found, $known)));
    }

    /** Save a message's texts. Same as the default = no override. @param array{subject: string, title?: ?string, body: string} $data */
    public static function save(string $key, array $data): void
    {
        $texts = ['subject' => trim((string) $data['subject']), 'title' => trim((string) ($data['title'] ?? '')), 'body' => self::normalize((string) $data['body'])];
        $all = (array) Setting::get(self::SETTING, []);
        if ($texts == self::defaults($key)) {
            unset($all[$key]);
        } else {
            $all[$key] = $texts;
        }
        Setting::put(self::SETTING, $all);
    }

    public static function reset(string $key): void
    {
        $all = (array) Setting::get(self::SETTING, []);
        unset($all[$key]);
        Setting::put(self::SETTING, $all);
    }

    /**
     * Fill a message: subject and title as one line each; the body into paragraphs before the button (`lines`) and under it (`after`).
     * A body line holding a variable with no value is dropped.
     *
     * @param  array<string, string|int|float|null>  $vars
     * @param  array{subject?: string, title?: ?string, body?: string}|null  $texts  other texts (the preview); default = in force
     * @return array{subject: string, title: string, lines: list<string>, after: list<string>, text: string}
     */
    public static function compose(string $key, array $vars, ?array $texts = null): array
    {
        $t = $texts ? array_merge(self::get($key), array_filter($texts, fn ($v) => $v !== null)) : self::get($key);
        $vars = self::withCommon($vars);
        $subject = self::line($t['subject'], $vars);
        if ($subject === '') {
            $subject = self::line(self::defaults($key)['subject'], $vars);
        }
        [$before, $after] = self::splitAtButton(self::normalize($t['body']));
        $lines = self::paragraphs($before, $vars);
        $under = self::paragraphs($after, $vars);

        return [
            'subject' => $subject,
            'title' => self::line((string) $t['title'], $vars),
            'lines' => $lines,
            'after' => $under,
            'text' => implode("\n\n", [...$lines, ...$under]),
        ];
    }

    /**
     * The email content array for Outbox: the composed texts + the fixed parts (items, button, signature, footer…).
     *
     * @param  array<string, string|int|float|null>  $vars
     * @param  array<string, mixed>  $parts  items, button, signature, footer, preview, after (added under the text's own)
     * @return array{0: string, 1: array<string, mixed>} [subject, content]
     */
    public static function mail(string $key, array $vars, array $parts = []): array
    {
        $c = self::compose($key, $vars);

        return [$c['subject'], array_filter([
            'title' => $c['title'],
            'preview' => $parts['preview'] ?? null,
            'lines' => $c['lines'],
            'items' => $parts['items'] ?? [],
            'button' => $parts['button'] ?? null,
            'after' => [...$c['after'], ...($parts['after'] ?? [])],
            'signature' => $parts['signature'] ?? null,
            'footer' => $parts['footer'] ?? null,
        ], fn ($v) => $v !== null && $v !== '' && $v !== [])];
    }

    /** Sample values for the preview. @return array<string, string> */
    public static function samples(string $key): array
    {
        $vars = (array) config('mail_texts.vars', []);
        $out = [];
        foreach (self::varsFor($key) as $v) {
            $out[$v] = (string) ($vars[$v]['sample'] ?? $v);
        }
        $out['الشركة'] = self::company();

        return $out;
    }

    /** The fixed parts the preview shows around the texts (as the real message has them). @return array<string, mixed> */
    public static function sampleParts(string $key): array
    {
        $by = "أحمد الخطيب\n".self::company();
        $url = url('/');

        return match ($key) {
            'account.invite_team', 'account.invite_guest', 'account.invite_portal' => ['button' => ['label' => $key === 'account.invite_portal' ? 'تعيين كلمة المرور والدخول' : 'تعيين كلمة المرور', 'url' => $url.'/reset-password/…']],
            'account.reset' => ['button' => ['label' => 'تعيين كلمة مرور جديدة', 'url' => $url.'/reset-password/…']],
            'client.deliverables' => [
                'items' => [
                    ['title' => 'تصاميم معرض STK', 'meta' => 'معرض STK Fuarı · أُرسل 2026-11-24', 'url' => $url.'/portal/deliverables/1'],
                    ['title' => 'فيديو الافتتاح', 'meta' => 'معرض STK Fuarı · أُرسل 2026-11-26', 'url' => $url.'/portal/deliverables/2'],
                    ['title' => 'كاروسيل التعريف', 'meta' => 'حملة كانون الأول · أُرسل 2026-11-27', 'url' => $url.'/portal/deliverables/3'],
                ],
                'button' => ['label' => 'المراجعة في بوابة العملاء', 'url' => $url.'/portal/deliverables'],
            ],
            'client.monthly_report' => [
                'items' => [['title' => 'المشاريع', 'meta' => '3 مشروع خلال الشهر'], ['title' => 'التسليمات', 'meta' => 'أُرسل 8 · اعتُمد 6'], ['title' => 'مراحل أُنجزت', 'meta' => '2']],
                'button' => ['label' => 'التقارير في بوابة العملاء', 'url' => $url.'/portal/reports'], 'after' => ['التقرير مرفق بصيغة PDF.'], 'signature' => self::company(),
            ],
            'report.weekly' => [
                'items' => [
                    ['title' => 'صحة المشاريع', 'meta' => 'مفتوحة 7 · على المسار 4 · بحاجة لانتباه 2 · متأخرة 1 — معرض STK Fuarı', 'url' => $url.'/reports/projects'],
                    ['title' => 'المهام', 'meta' => 'أُنجزت 46 · في الموعد 82% · أُنشئت 51 · متأخرة الآن 5', 'url' => $url.'/reports/tasks'],
                    ['title' => 'استغلال الفريق', 'meta' => 'الاستغلال 74% · المسجَّل 212 ساعة · على مشاريع العملاء 88%', 'url' => $url.'/reports/utilization'],
                ],
                'button' => ['label' => 'كل التقارير', 'url' => $url.'/reports'],
                'footer' => 'يصلك هذا التقرير كل أسبوع حسب «البريد الصادر ← التقارير المجدولة».',
            ],
            'client.invoice_overdue' => ['button' => ['label' => 'الفواتير في بوابة العملاء', 'url' => $url.'/portal/invoices'], 'signature' => $by],
            'notify.instant' => ['button' => ['label' => 'فتح في Insight BOS', 'url' => $url.'/tasks/1'], 'footer' => 'تصلك هذه الرسالة حسب تفضيلات الإشعار في ملفك الشخصي.'],
            'notify.digest' => [
                'items' => [
                    ['title' => 'أُسندت إليك مهمة: تصميم بوست الإطلاق', 'meta' => 'الإسناد والإشارات · 2026-11-29 16:20', 'url' => $url.'/tasks/1'],
                    ['title' => 'طلب إجازة من سامر', 'meta' => 'بانتظار اعتمادي · 2026-11-29 18:05', 'url' => $url.'/hr/leave'],
                ],
                'button' => ['label' => 'فتح Insight BOS', 'url' => $url.'/dashboard'],
                'footer' => 'غيّر ما يصلك بالبريد من ملفك الشخصي ← تفضيلات الإشعار.',
            ],
            'client.invoice' => ['items' => [['title' => 'المبلغ', 'meta' => '1,250.00 USD'], ['title' => 'تاريخ الاستحقاق', 'meta' => '2026-12-15']], 'after' => ['المستند مرفق بصيغة PDF.'], 'signature' => $by],
            'client.quote' => ['items' => [['title' => 'الإجمالي', 'meta' => '1,250.00 USD'], ['title' => 'صالح حتى', 'meta' => '2026-12-31']], 'after' => ['المستند مرفق بصيغة PDF.'], 'signature' => $by],
            'client.contract', 'client.contract_sign' => ['items' => [['title' => 'العقد', 'meta' => 'إدارة التسويق الرقمي 2027'], ['title' => 'القيمة', 'meta' => '12,000.00 USD']], 'after' => ['المستند مرفق بصيغة PDF.'], 'signature' => $by],
            'client.statement' => ['items' => [['title' => 'الفترة', 'meta' => 'من 2026-01-01 إلى 2026-11-30'], ['title' => 'الرصيد المستحق', 'meta' => '2,400.00 USD']], 'after' => ['الكشف مرفق بصيغة PDF.'], 'signature' => $by],
            default => [],
        };
    }

    /** Arabic count phrase: 1 «تسليم واحد», 2 «تسليمان», 3–10 «3 تسليمات», 11+ «11 تسليماً». @param array{0: string, 1: string, 2: string, 3: string} $forms one, two, few, many */
    public static function count(int $n, array $forms): string
    {
        return match (true) {
            $n === 1 => $forms[0],
            $n === 2 => $forms[1],
            $n >= 3 && $n <= 10 => "{$n} {$forms[2]}",
            default => "{$n} {$forms[3]}",
        };
    }

    public static function company(): string
    {
        return QuotePdf::company()['name'] ?: 'Insight Media';
    }

    // ── internals ──────────────────────────────────────────────────────

    /** @param array<string, mixed> $vars @return array<string, string> */
    private static function withCommon(array $vars): array
    {
        $vars += ['الشركة' => self::company()];

        return array_map(fn ($v) => trim((string) $v), $vars);
    }

    /** One line: fill the variables (an empty one leaves nothing), tidy the spaces. @param array<string, string> $vars */
    private static function line(string $text, array $vars): string
    {
        $out = preg_replace_callback(self::VAR, fn ($m) => array_key_exists($m[1], $vars) ? $vars[$m[1]] : $m[0], $text) ?? $text;

        return trim(preg_replace('/[ \t]{2,}/u', ' ', str_replace(["\r", "\n"], ' ', $out)) ?? $out);
    }

    /** Paragraphs from a body part: lines with an empty variable dropped, blank lines separate paragraphs. @param array<string, string> $vars @return list<string> */
    private static function paragraphs(string $body, array $vars): array
    {
        $out = [];
        foreach (preg_split('/\n[ \t]*\n/u', $body) ?: [] as $para) {
            $kept = [];
            foreach (explode("\n", $para) as $line) {
                preg_match_all(self::VAR, $line, $mm);
                $empty = array_filter($mm[1], fn ($n) => array_key_exists($n, $vars) && $vars[$n] === '');
                if (! $empty) {
                    $kept[] = rtrim(preg_replace_callback(self::VAR, fn ($m) => array_key_exists($m[1], $vars) ? $vars[$m[1]] : $m[0], $line) ?? $line);
                }
            }
            $p = trim(implode("\n", $kept));
            if ($p !== '') {
                $out[] = $p;
            }
        }

        return $out;
    }

    /** @return array{0: string, 1: string} body before the {الزر} line and after it */
    private static function splitAtButton(string $body): array
    {
        $parts = preg_split('/^[ \t]*\{'.self::BUTTON.'\}[ \t]*$/mu', $body, 2);

        $strip = fn (string $s) => str_replace('{'.self::BUTTON.'}', '', $s);

        return [$strip($parts[0] ?? ''), $strip($parts[1] ?? '')];
    }

    private static function normalize(string $body): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $body));
    }
}
