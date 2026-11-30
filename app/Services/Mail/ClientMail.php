<?php

namespace App\Services\Mail;

use App\Models\Client;
use App\Models\Contract;
use App\Models\Deliverable;
use App\Models\Invoice;
use App\Models\OutboxMail;
use App\Models\Quote;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Finance\InvoicePdf;
use App\Services\Finance\Receivables;
use App\Services\Finance\StatementPdf;
use App\Services\Portal\Portal;
use App\Services\Sales\ContractPdf;
use App\Services\Sales\QuotePdf;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Email to clients: an invoice, a quote, a contract or the account statement with its PDF (sent by hand from their pages),
 * and the daily reminders (deliverables waiting for the client's decision, overdue invoices). Replies go to the person who sent it.
 * Automatic emails stop when the admin turns automatic email off, or for a client that does not use email (mail_opt_out,
 * set by the team or by the client from the link in a reminder). Emails sent by hand are not affected.
 */
class ClientMail
{
    /** Who can receive it: the document's contact first, then the client's other contacts and its own email. @return list<array{email: string, name: string}> */
    public static function recipients(Client $client, ?int $contactId = null): array
    {
        $out = [];
        $contacts = $client->contacts()->whereNotNull('email')->where('email', '!=', '')->orderByDesc('is_primary')->orderBy('name')->get();
        foreach ($contacts->sortBy(fn ($c) => (int) $c->id === (int) $contactId ? 0 : 1) as $c) {
            $out[strtolower($c->email)] = ['email' => strtolower($c->email), 'name' => $c->name];
        }
        if ($client->email) {
            $out[strtolower($client->email)] ??= ['email' => strtolower($client->email), 'name' => $client->name];
        }

        return array_values($out);
    }

    /** Form defaults for «إرسال بالبريد» (subject and message from «نصوص الرسائل»). @return array<string, mixed> */
    public static function draft(Invoice|Quote|Contract $doc, User $by): array
    {
        // The page may have loaded the client with a few columns only.
        $client = Client::findOrFail($doc->client_id);
        $c = MailTexts::compose(self::textKey($doc), self::vars($doc, $client));

        return self::form($client, $doc->contact_id, $c['subject'], $c['text'], Outbox::forRecord($doc), $by);
    }

    /** Form defaults for sending the client's statement. @return array<string, mixed> */
    public static function statementDraft(Client $client, User $by, string $from, string $to): array
    {
        $c = MailTexts::compose('client.statement', self::statementVars($client, $from, $to));

        return self::form($client, null, $c['subject'], $c['text'], Outbox::forRecord($client, 'client.statement'), $by);
    }

    /** The «نصوص الرسائل» message for a document. */
    public static function textKey(Invoice|Quote|Contract $doc): string
    {
        return match (true) {
            $doc instanceof Invoice => 'client.invoice',
            $doc instanceof Quote => 'client.quote',
            default => $doc->status === 'sent' ? 'client.contract_sign' : 'client.contract',
        };
    }

    /** Variables of a document's texts. @return array<string, string> */
    public static function vars(Invoice|Quote|Contract $doc, ?Client $client = null): array
    {
        $money = fn ($v) => number_format((float) $v, 2).' '.$doc->currency;
        $base = ['العميل' => ($client ?? Client::find($doc->client_id))?->name ?? ''];
        if ($doc instanceof Invoice) {
            return $base + [
                'رقم_الفاتورة' => (string) $doc->number,
                'عنوان_الفاتورة' => (string) $doc->title,
                'المبلغ' => $money($doc->grandTotal()),
                'المدفوع' => $doc->paidAmount() > 0 ? $money($doc->paidAmount()) : '',
                'المتبقي' => $money($doc->balance()),
                'تاريخ_الاستحقاق' => $doc->due_date ? Outbox::ltr($doc->due_date) : '',
            ];
        }
        if ($doc instanceof Quote) {
            return $base + [
                'رقم_العرض' => (string) $doc->number,
                'عنوان_العرض' => (string) $doc->title,
                'المبلغ' => $money($doc->totals()['total'] ?? 0),
                'صالح_حتى' => $doc->valid_until ? Outbox::ltr($doc->valid_until) : '',
            ];
        }
        $value = $doc->totalValue();

        return $base + [
            'رقم_العقد' => (string) $doc->number,
            'عنوان_العقد' => (string) $doc->title,
            'المبلغ' => $value > 0 ? $money($value) : '',
        ];
    }

    /** @return array<string, string> */
    private static function statementVars(Client $client, string $from, string $to): array
    {
        $st = Receivables::statement($client, $from, $to);

        return [
            'العميل' => $client->name,
            'من_تاريخ' => Outbox::ltr($from),
            'إلى_تاريخ' => Outbox::ltr($to),
            'الرصيد' => number_format($st['closing'], 2).' USD',
        ];
    }

    /** @param list<array<string, mixed>> $sent @return array<string, mixed> */
    private static function form(Client $client, ?int $contactId, string $subject, string $message, array $sent, User $by): array
    {
        $to = self::recipients($client, $contactId);

        return [
            'to' => $to[0]['email'] ?? '',
            'cc' => [],
            'subject' => $subject,
            'message' => $message,
            'recipients' => $to,
            'sent' => $sent,
            'from' => MailSettings::from()['address'],
            'reply_to' => $by->email,
            'opted_out' => $client->mail_opt_out,
        ];
    }

    /** @param array{to: string, cc?: list<string>, subject: string, message: string} $data */
    public static function sendInvoice(Invoice $invoice, User $by, array $data): OutboxMail
    {
        if ($invoice->isDraft() || $invoice->status === 'cancelled') {
            throw ValidationException::withMessages(['to' => 'أصدر الفاتورة أولاً؛ المسودة والملغاة لا تُرسلان.']);
        }
        $invoice->loadMissing('client');
        $mail = Outbox::queue($data['to'], $data['subject'], self::body($invoice, $by, $data['message'], [
            ['title' => 'المبلغ', 'meta' => number_format($invoice->grandTotal(), 2).' '.$invoice->currency],
            ...($invoice->balance() > 0 && $invoice->paidAmount() > 0 ? [['title' => 'المتبقي', 'meta' => number_format($invoice->balance(), 2).' '.$invoice->currency]] : []),
            ...($invoice->due_date ? [['title' => 'تاريخ الاستحقاق', 'meta' => Outbox::ltr($invoice->due_date)]] : []),
        ], '/portal/invoices'), [
            'cc' => $data['cc'] ?? [], 'reply_to' => $by->email, 'record' => $invoice, 'by' => $by, 'kind' => 'client.invoice',
            'name' => self::nameFor($invoice->client, $data['to']),
            'attachments' => [['name' => InvoicePdf::filename($invoice), 'content' => InvoicePdf::render($invoice), 'mime' => 'application/pdf']],
        ]) ?? throw ValidationException::withMessages(['to' => 'بريد المستلم غير صحيح.']);
        ActivityLogger::log('finance.invoice_emailed', $invoice, "إرسال الفاتورة {$invoice->number} بالبريد إلى {$mail->to_email}", ['cc' => $mail->cc]);

        return $mail;
    }

    /** @param array{to: string, cc?: list<string>, subject: string, message: string} $data */
    public static function sendQuote(Quote $quote, User $by, array $data): OutboxMail
    {
        if ($quote->isDraft() || $quote->status === 'cancelled') {
            throw ValidationException::withMessages(['to' => 'أصدر العرض أولاً؛ المسودة والملغى لا يُرسلان.']);
        }
        $quote->loadMissing('client');
        $mail = Outbox::queue($data['to'], $data['subject'], self::body($quote, $by, $data['message'], [
            ['title' => 'الإجمالي', 'meta' => number_format((float) ($quote->totals()['total'] ?? 0), 2).' '.$quote->currency],
            ...($quote->valid_until ? [['title' => 'صالح حتى', 'meta' => Outbox::ltr($quote->valid_until)]] : []),
        ]), [
            'cc' => $data['cc'] ?? [], 'reply_to' => $by->email, 'record' => $quote, 'by' => $by, 'kind' => 'client.quote',
            'name' => self::nameFor($quote->client, $data['to']),
            'attachments' => [['name' => QuotePdf::filename($quote), 'content' => QuotePdf::render($quote), 'mime' => 'application/pdf']],
        ]) ?? throw ValidationException::withMessages(['to' => 'بريد المستلم غير صحيح.']);
        ActivityLogger::log('crm.quote_emailed', $quote, "إرسال عرض السعر {$quote->number} بالبريد إلى {$mail->to_email}", ['cc' => $mail->cc]);

        return $mail;
    }

    /** @param array{to: string, cc?: list<string>, subject: string, message: string} $data */
    public static function sendContract(Contract $contract, User $by, array $data): OutboxMail
    {
        if ($contract->isDraft() || $contract->status === 'cancelled') {
            throw ValidationException::withMessages(['to' => 'أصدر العقد للتوقيع أولاً؛ المسودة والملغى لا يُرسلان.']);
        }
        $value = $contract->totalValue();
        $mail = Outbox::queue($data['to'], $data['subject'], [
            'title' => MailTexts::compose(self::textKey($contract), self::vars($contract))['title'],
            'preview' => $contract->title,
            'lines' => [trim($data['message'])],
            'items' => array_values(array_filter([
                ['title' => 'العقد', 'meta' => $contract->title],
                $value > 0 ? ['title' => 'القيمة', 'meta' => number_format($value, 2).' '.$contract->currency] : null,
                $contract->start_date ? ['title' => 'المدة', 'meta' => 'من '.Outbox::ltr($contract->start_date).($contract->end_date ? ' إلى '.Outbox::ltr($contract->end_date) : '')] : null,
            ])),
            'after' => ['المستند مرفق بصيغة PDF.'],
            'signature' => self::signature($by),
        ], [
            'cc' => $data['cc'] ?? [], 'reply_to' => $by->email, 'record' => $contract, 'by' => $by, 'kind' => 'client.contract',
            'name' => self::nameFor(Client::find($contract->client_id), $data['to']),
            'attachments' => [['name' => ContractPdf::filename($contract), 'content' => ContractPdf::render($contract), 'mime' => 'application/pdf']],
        ]) ?? throw ValidationException::withMessages(['to' => 'بريد المستلم غير صحيح.']);
        ActivityLogger::log('crm.contract_emailed', $contract, "إرسال العقد {$contract->number} بالبريد إلى {$mail->to_email}", ['cc' => $mail->cc]);

        return $mail;
    }

    /** @param array{to: string, cc?: list<string>, subject: string, message: string} $data */
    public static function sendStatement(Client $client, User $by, string $from, string $to, array $data): OutboxMail
    {
        $st = Receivables::statement($client, $from, $to);
        $mail = Outbox::queue($data['to'], $data['subject'], [
            'title' => MailTexts::compose('client.statement', self::statementVars($client, $from, $to))['title'],
            'preview' => $client->name,
            'lines' => [trim($data['message'])],
            'items' => [
                ['title' => 'الفترة', 'meta' => 'من '.Outbox::ltr($from).' إلى '.Outbox::ltr($to)],
                ['title' => 'الرصيد المستحق', 'meta' => number_format($st['closing'], 2).' USD'],
            ],
            'button' => self::portalButton($client, '/portal/invoices', 'فواتيركم في بوابة العملاء'),
            'after' => ['الكشف مرفق بصيغة PDF.'],
            'signature' => self::signature($by),
        ], [
            'cc' => $data['cc'] ?? [], 'reply_to' => $by->email, 'record' => $client, 'by' => $by, 'kind' => 'client.statement',
            'name' => self::nameFor($client, $data['to']),
            'attachments' => [['name' => StatementPdf::filename($client, $to), 'content' => StatementPdf::render($client, $from, $to), 'mime' => 'application/pdf']],
        ]) ?? throw ValidationException::withMessages(['to' => 'بريد المستلم غير صحيح.']);
        ActivityLogger::log('finance.statement_emailed', $client, "إرسال كشف حساب {$client->name} ({$from} — {$to}) بالبريد إلى {$mail->to_email}", ['cc' => $mail->cc]);

        return $mail;
    }

    /** Automatic emails to this client allowed? (admin master switch + the client did not stop them) */
    public static function automaticAllowed(?Client $client): bool
    {
        return MailSettings::automation()['enabled'] && $client && ! $client->mail_opt_out;
    }

    /** The «stop these emails» link (signed, no login) carried by automatic client emails. */
    public static function unsubscribeUrl(Client $client): string
    {
        return URL::signedRoute('mail.unsubscribe', ['client' => $client->id]);
    }

    /** Stop (or resume) automatic emails to a client. $source: team | link */
    public static function optOut(Client $client, bool $out, string $source, ?User $by = null): void
    {
        if ($client->mail_opt_out === $out) {
            return;
        }
        $client->forceFill(['mail_opt_out' => $out, 'mail_opt_out_at' => $out ? now() : null, 'mail_opt_out_source' => $out ? $source : null])->saveQuietly();
        ActivityLogger::log($out ? 'crm.client_mail_stopped' : 'crm.client_mail_resumed', $client,
            ($out ? 'إيقاف البريد التلقائي للعميل' : 'إعادة البريد التلقائي للعميل').($source === 'link' ? ' (من رابط الإيقاف في البريد)' : ($by ? " بواسطة {$by->name}" : '')));
    }

    /**
     * Daily: remind clients of deliverables waiting for their decision (first after N days, then every M days),
     * one email per portal account with everything waiting. @return int emails queued
     */
    public static function remindDeliverables(): int
    {
        if (! MailSettings::clientReminders()['deliverables'] || ! MailSettings::automation()['enabled']) {
            return 0;
        }
        $after = (int) config('notify.client_reminders.deliverables_after_days', 2);
        $every = (int) config('notify.client_reminders.deliverables_every_days', 3);
        $n = 0;
        $clientIds = Deliverable::where('status', 'sent')->whereNotNull('sent_at')->where('sent_at', '<=', now()->subDays($after))->distinct()->pluck('client_id');
        foreach (Client::whereIn('id', $clientIds)->where('mail_opt_out', false)->get() as $client) {
            $recent = OutboxMail::where('kind', 'client.deliverables')->where('subject_type', $client->getMorphClass())->where('subject_id', $client->id)
                ->where('created_at', '>', now()->subDays($every)->addHour())->exists();
            if ($recent) {
                continue;
            }
            $waiting = Deliverable::forClient($client->id)->where('status', 'sent')->with('project:id,name')->orderBy('sent_at')->get();
            if ($waiting->isEmpty() || $waiting->first()->sent_at->gt(now()->subDays($after))) {
                continue;
            }
            $accounts = User::where('client_id', $client->id)->where('is_guest', true)->where('is_active', true)->get();
            foreach ($accounts as $u) {
                $count = $waiting->count();
                [$subject, $m] = MailTexts::mail('client.deliverables', [
                    'الاسم' => $u->name,
                    'العميل' => $client->name,
                    'العدد' => $count,
                    'التسليمات' => MailTexts::count($count, ['تسليم واحد', 'تسليمان', 'تسليمات', 'تسليماً']),
                    'أول_تسليم' => $waiting->first()->title,
                ], [
                    'items' => $waiting->map(fn (Deliverable $d) => [
                        'title' => $d->title,
                        'meta' => implode(' · ', array_filter([$d->project?->name, 'أُرسل '.Outbox::ltr($d->sent_at)])),
                        'url' => url("/portal/deliverables/{$d->id}"),
                    ])->values()->all(),
                    'button' => ['label' => 'المراجعة في بوابة العملاء', 'url' => url('/portal/deliverables')],
                ]);
                $mail = Outbox::toUser($u, $subject, $m, 'client.deliverables', ['record' => $client, 'reply_to' => $waiting->first()->project?->manager?->email, 'unsubscribe' => self::unsubscribeUrl($client)]);
                $mail && $n++;
            }
        }

        return $n;
    }

    /** Daily: email the client about overdue invoices on set days past due, with the PDF. @return int */
    public static function remindInvoices(): int
    {
        if (! MailSettings::clientReminders()['invoices'] || ! MailSettings::automation()['enabled']) {
            return 0;
        }
        $days = (array) config('notify.client_reminders.invoice_days', [3, 14, 30]);
        $n = 0;
        Invoice::with('client', 'contact', 'owner')->withPaid()->unpaid()->whereDate('due_date', '<', today())
            ->where(fn ($q) => $q->whereNull('client_reminded_on')->orWhereDate('client_reminded_on', '<', today()))
            ->get()->each(function (Invoice $i) use ($days, &$n) {
                $late = (int) $i->due_date->diffInDays(today());
                if (! in_array($late, $days, true) || ! $i->client || $i->client->mail_opt_out) {
                    return;
                }
                $to = self::recipients($i->client, $i->contact_id)[0] ?? null;
                if (! $to) {
                    return;
                }
                [$subject, $m] = MailTexts::mail('client.invoice_overdue', ['الاسم' => $to['name'], 'أيام_التأخير' => $late] + self::vars($i, $i->client), [
                    'button' => self::portalButton($i->client, '/portal/invoices', 'الفواتير في بوابة العملاء'),
                    'signature' => trim(($i->owner?->name ?? '')."\n".MailTexts::company()),
                ]);
                $mail = Outbox::queue($to['email'], $subject, $m, [
                    'name' => $to['name'], 'record' => $i, 'kind' => 'client.invoice_overdue', 'reply_to' => $i->owner?->email, 'unsubscribe' => self::unsubscribeUrl($i->client),
                    'attachments' => [['name' => InvoicePdf::filename($i), 'content' => InvoicePdf::render($i), 'mime' => 'application/pdf']],
                ]);
                $i->forceFill(['client_reminded_on' => today()])->saveQuietly();
                if ($mail) {
                    ActivityLogger::log('finance.invoice_client_reminded', $i, "تذكير العميل بالفاتورة {$i->number} (متأخرة {$late} يوماً) إلى {$mail->to_email}");
                    $n++;
                }
            });

        return $n;
    }

    // ── internals ──────────────────────────────────────────────────────

    /** @param list<array{title: string, meta: string}> $facts @return array<string, mixed> */
    private static function body(Invoice|Quote $doc, User $by, string $message, array $facts, ?string $portalPath = null): array
    {
        return [
            'title' => MailTexts::compose(self::textKey($doc), self::vars($doc))['title'],
            'preview' => $doc->title,
            'lines' => [trim($message)],
            'items' => $facts,
            'button' => $portalPath ? self::portalButton($doc->client, $portalPath, 'عرضها في بوابة العملاء') : null,
            'after' => ['المستند مرفق بصيغة PDF.'],
            'signature' => self::signature($by),
        ];
    }

    private static function signature(User $by): string
    {
        return trim($by->name."\n".(QuotePdf::company()['name'] ?: 'Insight Media'));
    }

    /** A portal button only when the client has a portal account (and the portal shows finance for invoices). @return array{label: string, url: string}|null */
    private static function portalButton(?Client $client, string $path, string $label): ?array
    {
        if (! $client || ! User::where('client_id', $client->id)->where('is_guest', true)->where('is_active', true)->exists()) {
            return null;
        }
        if (str_starts_with($path, '/portal/invoices') && ! Portal::financeShown()) {
            return null;
        }

        return ['label' => $label, 'url' => url($path)];
    }

    private static function nameFor(?Client $client, string $email): ?string
    {
        if (! $client) {
            return null;
        }
        $hit = collect(self::recipients($client))->firstWhere('email', strtolower(trim($email)));

        return $hit['name'] ?? null;
    }
}
