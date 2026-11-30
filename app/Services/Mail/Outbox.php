<?php

namespace App\Services\Mail;

use App\Models\OutboxMail;
use App\Models\User;
use App\Services\Sales\QuotePdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Every email goes through the outbox (outbox_mails): it is rendered with the company template and stored,
 * then `mail:send` (scheduler, every minute) sends it. No queue worker is needed on the hosting, a slow SMTP
 * never slows a page, and failures are retried (1, 5, 15, 60 minutes) and shown in «حالة النظام».
 */
class Outbox
{
    private const BACKOFF = [1, 5, 15, 60];

    /**
     * Queue one email.
     *
     * @param  array<string, mixed>  $m  template content: title, greeting, lines[], items[{title, meta, url}], button{label, url}, after[], signature, preview, footer
     * @param  array{name?: ?string, user?: ?User, kind?: string, cc?: list<string>, reply_to?: ?string, record?: ?Model, by?: ?User, unsubscribe?: ?string, attachments?: list<array{name: string, content: string, mime?: string}>}  $opts
     */
    public static function queue(string $to, string $subject, array $m, array $opts = []): ?OutboxMail
    {
        $to = Str::lower(trim($to));
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $files = [];
        foreach ($opts['attachments'] ?? [] as $a) {
            $path = 'outbox/'.Str::uuid().'/'.self::safeName($a['name']);
            Storage::disk('local')->put($path, $a['content']);
            $files[] = ['name' => $a['name'], 'path' => $path, 'mime' => $a['mime'] ?? 'application/octet-stream'];
        }
        $record = $opts['record'] ?? null;

        return OutboxMail::create([
            'to_email' => $to,
            'to_name' => $opts['name'] ?? ($opts['user'] ?? null)?->name,
            'cc' => array_values(array_filter(array_map(fn ($c) => Str::lower(trim((string) $c)), $opts['cc'] ?? []), fn ($c) => filter_var($c, FILTER_VALIDATE_EMAIL))) ?: null,
            'reply_to' => $opts['reply_to'] ?? null,
            'user_id' => ($opts['user'] ?? null)?->id,
            'kind' => $opts['kind'] ?? 'general',
            'subject' => mb_substr($subject, 0, 250),
            'html' => self::render(['subject' => $subject, 'unsubscribe' => $opts['unsubscribe'] ?? null] + $m),
            'unsubscribe_url' => $opts['unsubscribe'] ?? null,
            'attachments' => $files ?: null,
            'subject_type' => $record ? $record->getMorphClass() : null,
            'subject_id' => $record?->getKey(),
            'status' => 'pending',
            'available_at' => now(),
            'created_by' => ($opts['by'] ?? null)?->id,
        ]);
    }

    /** Queue to a team member or portal account (skipped when inactive or without an address). @param array<string, mixed> $m @param array<string, mixed> $opts */
    public static function toUser(User $user, string $subject, array $m, string $kind, array $opts = []): ?OutboxMail
    {
        if (! $user->is_active || $user->trashed() || ! $user->email) {
            return null;
        }

        return self::queue($user->email, $subject, $m, ['user' => $user, 'kind' => $kind] + $opts);
    }

    /** A date (or number) kept left-to-right inside Arabic text (bidi isolate), so 2026-11-28 does not flip. */
    public static function ltr(\DateTimeInterface|string $v, string $format = 'Y-m-d'): string
    {
        return "\u{2066}".($v instanceof \DateTimeInterface ? $v->format($format) : $v)."\u{2069}";
    }

    /** The company template around the content. @param array<string, mixed> $m */
    public static function render(array $m): string
    {
        $co = QuotePdf::company();

        return view('mail.branded', [
            'm' => $m,
            'company' => $co['name'] ?: 'Insight Media',
            'contact' => implode(' · ', array_filter([$co['website'] ?? null, $co['email'] ?? null, $co['phone'] ?? null])),
        ])->render();
    }

    /** Send what is due. Called by `mail:send` every minute. @return array{sent: int, failed: int} */
    public static function deliver(?int $limit = null): array
    {
        $sent = $failed = 0;
        $due = OutboxMail::where('status', 'pending')->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->orderBy('id')->limit($limit ?? (int) config('notify.batch', 40))->get();
        foreach ($due as $mail) {
            self::attempt($mail) ? $sent++ : $failed++;
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /** One try. On failure the next try is scheduled, and after the last one the mail stays «failed». */
    public static function attempt(OutboxMail $mail): bool
    {
        try {
            self::transmit($mail);
        } catch (\Throwable $e) {
            $tries = $mail->attempts + 1;
            $last = $tries >= (int) config('notify.max_attempts', 5);
            $mail->forceFill([
                'attempts' => $tries,
                'status' => $last ? 'failed' : 'pending',
                'error' => mb_substr($e->getMessage(), 0, 1000),
                'available_at' => $last ? null : now()->addMinutes(self::BACKOFF[min($tries - 1, count(self::BACKOFF) - 1)]),
            ])->save();
            if ($last) {
                report($e);
            }

            return false;
        }
        $mail->forceFill(['attempts' => $mail->attempts + 1, 'status' => 'sent', 'sent_at' => now(), 'error' => null])->save();
        self::dropFiles($mail);

        return true;
    }

    /** Send a failed (or stuck) mail again now. */
    public static function retry(OutboxMail $mail): bool
    {
        abort_if($mail->status === 'sent', 422);
        $mail->forceFill(['status' => 'pending', 'attempts' => 0, 'available_at' => now()])->save();

        return self::attempt($mail);
    }

    /** Send right away, not through the outbox (the SMTP test). Throws on failure. @param array<string, mixed> $m */
    public static function sendNow(string $to, string $subject, array $m): void
    {
        self::transmit(new OutboxMail(['to_email' => $to, 'subject' => $subject, 'html' => self::render(['subject' => $subject] + $m)]));
    }

    /** Delete sent and failed mail older than keep_days (366: a year of history), and any temporary files left. */
    public static function prune(): int
    {
        $old = OutboxMail::where('created_at', '<', now()->subDays((int) config('notify.keep_days', 30)))->whereIn('status', ['sent', 'failed'])->get();
        foreach ($old as $mail) {
            self::dropFiles($mail);
            $mail->delete();
        }

        return $old->count();
    }

    /** For «حالة النظام». @return array<string, mixed> */
    public static function report(): array
    {
        return [
            'pending' => OutboxMail::where('status', 'pending')->count(),
            'failed' => OutboxMail::where('status', 'failed')->count(),
            'sent_24h' => OutboxMail::where('status', 'sent')->where('sent_at', '>=', now()->subDay())->count(),
            'failed_24h' => OutboxMail::where('status', 'failed')->where('updated_at', '>=', now()->subDay())->count(),
            'oldest_pending' => OutboxMail::where('status', 'pending')->min('created_at'),
            'recent' => OutboxMail::latest('id')->limit(40)->get()->map(fn (OutboxMail $m) => [
                ...$m->only('id', 'to_email', 'to_name', 'kind', 'subject', 'status', 'attempts', 'error'),
                'files' => count($m->attachments ?? []),
                'created_at' => $m->created_at->toIso8601String(),
                'sent_at' => $m->sent_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /** Mail already sent about a record (shown on invoices and quotes). @return list<array<string, mixed>> */
    public static function forRecord(Model $record, ?string $kind = null): array
    {
        return OutboxMail::where('subject_type', $record->getMorphClass())->where('subject_id', $record->getKey())
            ->when($kind, fn ($q) => $q->where('kind', $kind))->latest('id')->limit(20)->get()
            ->map(fn (OutboxMail $m) => [
                ...$m->only('id', 'to_email', 'kind', 'status', 'error'),
                'cc' => $m->cc ?? [],
                'created_at' => $m->created_at->toIso8601String(),
                'sent_at' => $m->sent_at?->toIso8601String(),
            ])->all();
    }

    // ── internals ──────────────────────────────────────────────────────

    private static function transmit(OutboxMail $mail): void
    {
        $from = MailSettings::from();
        Mail::mailer(MailSettings::mailer())->send([], [], function (Message $msg) use ($mail, $from) {
            $msg->from($from['address'], $from['name'])->to($mail->to_email, $mail->to_name)->subject($mail->subject);
            if ($mail->cc) {
                $msg->cc($mail->cc);
            }
            if ($mail->reply_to) {
                $msg->replyTo($mail->reply_to);
            }
            if ($mail->unsubscribe_url) {
                // One-click unsubscribe (RFC 8058): Gmail and others show «إلغاء الاشتراك» next to the sender.
                $msg->getSymfonyMessage()->getHeaders()->addTextHeader('List-Unsubscribe', "<{$mail->unsubscribe_url}>");
                $msg->getSymfonyMessage()->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            }
            $html = $mail->html;
            if (str_contains($html, 'cid:logo')) {
                $html = str_replace('cid:logo', $msg->embed(resource_path('pdf/logo-white.png')), $html);
            }
            $msg->html($html);
            $msg->text(self::plain($mail->html));
            foreach ($mail->attachments ?? [] as $a) {
                if (! Storage::disk('local')->exists($a['path'])) {
                    throw new \RuntimeException("المرفق {$a['name']} لم يعد موجوداً على الخادم.");
                }
                $msg->attach(Storage::disk('local')->path($a['path']), ['as' => $a['name'], 'mime' => $a['mime'] ?? null]);
            }
        });
    }

    /** A plain-text copy for clients that do not show HTML. */
    private static function plain(string $html): string
    {
        $html = preg_replace('/<(head|style|title)[^>]*>.*?<\/\1>/is', '', $html) ?? $html;
        $html = preg_replace('/<a [^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/is', '$2 ($1)', $html) ?? $html;
        $html = preg_replace('/<(br|\/p|\/tr|\/h1|\/div)[^>]*>/i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/[ \t]+/", ' ', preg_replace("/\n\s*\n+/", "\n\n", $text) ?? $text) ?? $text);
    }

    private static function dropFiles(OutboxMail $mail): void
    {
        foreach ($mail->attachments ?? [] as $a) {
            Storage::disk('local')->deleteDirectory(dirname($a['path']));
        }
    }

    private static function safeName(string $name): string
    {
        $name = preg_replace('/[\\\\\/:*?"<>|]+/u', '-', $name) ?: 'file';

        return mb_substr($name, 0, 120);
    }
}
