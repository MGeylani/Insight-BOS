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
use App\Services\Sales\ContractPdf;
use App\Services\Sales\QuotePdf;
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

    /** Form defaults for «إرسال بالبريد». @return array<string, mixed> */
    public static function draft(Invoice|Quote|Contract $doc, User $by): array
    {
        // The page may have loaded the client with a few columns only.
        $client = Client::findOrFail($doc->client_id);
        $money = fn ($v) => number_format((float) $v, 2).' '.$doc->currency;
        if ($doc instanceof Invoice) {
            $subject = "فاتورة {$doc->number} — {$doc->title}";
            $message = "مرفق فاتورة {$doc->number} ({$doc->title}) بمبلغ {$money($doc->grandTotal())}".($doc->due_date ? '، تستحق في '.Outbox::ltr($doc->due_date) : '').'.'
                .($doc->paidAmount() > 0 ? "\nالمدفوع {$money($doc->paidAmount())}، والمتبقي {$money($doc->balance())}." : '')
                ."\n\nشكراً لتعاملكم معنا.";
        } elseif ($doc instanceof Quote) {
            $subject = "عرض سعر {$doc->number} — {$doc->title}";
            $message = "مرفق عرض السعر {$doc->number} ({$doc->title}) بإجمالي {$money($doc->totals()['total'] ?? 0)}".($doc->valid_until ? '، صالح حتى '.Outbox::ltr($doc->valid_until) : '').'.'
                ."\n\nيسعدنا الرد على أي استفسار.";
        } else {
            $subject = "عقد {$doc->number} — {$doc->title}";
            $message = "مرفق العقد {$doc->number} ({$doc->title})".($doc->status === 'sent' ? ' للمراجعة والتوقيع' : '').'.'
                .($doc->status === 'sent' ? "\nنرجو توقيعه وإعادته إلينا ردّاً على هذه الرسالة، أو التواصل معنا لأي ملاحظة." : '')
                ."\n\nشكراً لثقتكم.";
        }

        return self::form($client, $doc->contact_id, $subject, $message, Outbox::forRecord($doc), $by);
    }

    /** Form defaults for sending the client's statement. @return array<string, mixed> */
    public static function statementDraft(Client $client, User $by, string $from, string $to): array
    {
        $st = Receivables::statement($client, $from, $to);
        $message = 'مرفق كشف حسابكم لدينا من '.Outbox::ltr($from).' إلى '.Outbox::ltr($to).'.'
            ."\nالرصيد المستحق في نهايته: ".number_format($st['closing'], 2).' USD.'
            ."\n\nإن كان لديكم أي ملاحظة على الكشف فيسعدنا مراجعتها معكم.";

        return self::form($client, null, "كشف حساب {$client->name} حتى {$to}", $message, Outbox::forRecord($client, 'client.statement'), $by);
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
            'title' => 'عقد '.$contract->number,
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
            'title' => 'كشف حساب',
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
        return \Illuminate\Support\Facades\URL::signedRoute('mail.unsubscribe', ['client' => $client->id]);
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
                $mail = Outbox::toUser($u, $count === 1 ? "تسليم بانتظار مراجعتك: {$waiting->first()->title}" : "{$count} تسليمات بانتظار مراجعتك", [
                    'title' => 'بانتظار مراجعتك',
                    'greeting' => "مرحباً {$u->name}،",
                    'lines' => [$count === 1 ? 'أرسلنا لك تسليماً ما زال بانتظار اعتمادك أو طلب تعديله:' : "أرسلنا لك {$count} تسليمات ما زالت بانتظار اعتمادك أو طلب تعديلها:"],
                    'items' => $waiting->map(fn (Deliverable $d) => [
                        'title' => $d->title,
                        'meta' => implode(' · ', array_filter([$d->project?->name, 'أُرسل '.Outbox::ltr($d->sent_at)])),
                        'url' => url("/portal/deliverables/{$d->id}"),
                    ])->values()->all(),
                    'button' => ['label' => 'المراجعة في بوابة العملاء', 'url' => url('/portal/deliverables')],
                    'after' => ['ملاحظاتك تساعدنا على التسليم في الموعد. إن احتجت مساعدة فردّ على هذه الرسالة.'],
                ], 'client.deliverables', ['record' => $client, 'reply_to' => $waiting->first()->project?->manager?->email, 'unsubscribe' => self::unsubscribeUrl($client)]);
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
                $money = fn ($v) => number_format((float) $v, 2).' '.$i->currency;
                $mail = Outbox::queue($to['email'], "تذكير بفاتورة مستحقة: {$i->number}", [
                    'title' => 'تذكير بفاتورة مستحقة',
                    'greeting' => "مرحباً {$to['name']}،",
                    'lines' => ["نذكّركم بأن الفاتورة {$i->number} ({$i->title}) استحقت في ".Outbox::ltr($i->due_date)." وما زال عليها {$money($i->balance())}.",
                        'مرفق نسخة من الفاتورة. إن كنتم سددتموها فنرجو إرسال إشعار الدفع ردّاً على هذه الرسالة، وشكراً لكم.'],
                    'button' => self::portalButton($i->client, '/portal/invoices', 'الفواتير في بوابة العملاء'),
                    'signature' => trim(($i->owner?->name ?? '')."\n".(QuotePdf::company()['name'] ?: 'Insight Media')),
                ], [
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
            'title' => ($doc instanceof Invoice ? 'فاتورة ' : 'عرض سعر ').$doc->number,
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
        if (str_starts_with($path, '/portal/invoices') && ! \App\Services\Portal\Portal::financeShown()) {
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
