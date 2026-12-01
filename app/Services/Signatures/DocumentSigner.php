<?php

namespace App\Services\Signatures;

use App\Models\Advance;
use App\Models\Client;
use App\Models\DocumentSignature;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PayrollLine;
use App\Models\Reimbursement;
use App\Models\User;
use App\Models\VendorPayment;
use App\Services\Finance\Receivables;
use App\Services\Hr\PayslipPdf;
use App\Services\Sales\QuotePdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * Digital signatures of financial documents. Every PDF of an issued invoice, a receipt or refund voucher, a client
 * statement, a payslip or a payout voucher (vendor payment, advance, reimbursement) is signed when it is rendered:
 *
 *  - the payload = what the paper shows that matters (number, date, party, amount, lines), canonical JSON;
 *  - digest = SHA-256 of the payload; hmac = HMAC-SHA256 over the code, the document and the digest with a key
 *    derived from APP_KEY (key_id tells which key, so a rotated APP_KEY reads «signed with an older key», not «forged»);
 *  - the same content printed again reuses its signature (same code); changed content gets a new version.
 *
 * The paper carries the code, a QR code to /verify/{code} and the fingerprint. Verification needs a login and is
 * scoped to the people concerned (canView): finance for its documents, a client's portal accounts for that client's
 * invoices, receipts and statements, a contractor for the vouchers paid to their vendor, an employee for their own
 * petty cash and reimbursements. Payslips are verified by those who hand salaries over only (payroll.pay).
 */
class DocumentSigner
{
    /** Code alphabet: no 0/O, 1/I/L, so a typed code is not misread. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const CODE_LENGTH = 12;

    public const KINDS = [
        'invoice' => 'فاتورة',
        'receipt' => 'سند قبض',
        'refund' => 'سند ردّ مبلغ',
        'statement' => 'كشف حساب',
        'payslip' => 'قسيمة راتب',
        'vendor_payment' => 'سند صرف لمورد',
        'advance' => 'سند صرف عهدة',
        'salary_advance' => 'سند صرف سلفة',
        'reimbursement' => 'سند صرف تعويض',
    ];

    /** kind => the model it signs (stored as its morph alias). */
    private const MODELS = [
        'invoice' => Invoice::class,
        'receipt' => Payment::class,
        'refund' => Payment::class,
        'statement' => Client::class,
        'payslip' => PayrollLine::class,
        'vendor_payment' => VendorPayment::class,
        'advance' => Advance::class,
        'salary_advance' => Advance::class,
        'reimbursement' => Reimbursement::class,
    ];

    // ── Signing ────────────────────────────────────────────────────────────────

    /** The kind of a document model (receipt/refund and petty cash/salary advance are told apart by the record). */
    public static function kindOf(Model $doc): string
    {
        return match (true) {
            $doc instanceof Invoice => 'invoice',
            $doc instanceof Payment => $doc->isReceipt() ? 'receipt' : 'refund',
            $doc instanceof Client => 'statement',
            $doc instanceof PayrollLine => 'payslip',
            $doc instanceof VendorPayment => 'vendor_payment',
            $doc instanceof Advance => $doc->kind === 'salary_advance' ? 'salary_advance' : 'advance',
            $doc instanceof Reimbursement => 'reimbursement',
            default => throw new \InvalidArgumentException('Not a signable document: '.$doc::class),
        };
    }

    /**
     * Sign what is about to be printed. Returns the signature this exact content already has, or a new version.
     *
     * @param  array{from?: string, to?: string}  $ctx  statements: the period
     */
    public static function sign(Model $doc, array $ctx = [], ?User $by = null): DocumentSignature
    {
        $kind = self::kindOf($doc);
        $scope = self::scope($kind, $ctx);
        $payload = self::payload($kind, $doc, $ctx);
        $digest = self::digest($payload);
        $type = $doc->getMorphClass();
        $by ??= auth()->user();

        return DB::transaction(function () use ($kind, $scope, $payload, $digest, $type, $doc, $by) {
            $latest = DocumentSignature::where('signable_type', $type)->where('signable_id', $doc->getKey())
                ->where('kind', $kind)->where('scope', $scope)->orderByDesc('version')->lockForUpdate()->first();
            if ($latest && $latest->digest === $digest && $latest->key_id === self::keyId()) {
                return $latest;
            }

            $sig = new DocumentSignature([
                'code' => self::newCode(),
                'kind' => $kind,
                'signable_type' => $type,
                'signable_id' => $doc->getKey(),
                'scope' => $scope,
                'version' => ($latest?->version ?? 0) + 1,
                'number' => $payload['number'] ?? null,
                'party_type' => $payload['party']['type'] ?? null,
                'party_id' => $payload['party']['id'] ?? null,
                'payload' => $payload,
                'digest' => $digest,
                'key_id' => self::keyId(),
                'signed_by' => $by?->id,
                'signed_at' => now(),
            ]);
            $sig->hmac = self::hmac($sig);
            $sig->save();

            return $sig;
        });
    }

    /** @param array{from?: string, to?: string} $ctx */
    private static function scope(string $kind, array $ctx): string
    {
        return $kind === 'statement' ? ($ctx['from'] ?? '').'..'.($ctx['to'] ?? '') : '';
    }

    /** @return array{from?: string, to?: string} */
    private static function ctxOf(DocumentSignature $sig): array
    {
        if ($sig->kind !== 'statement') {
            return [];
        }
        [$from, $to] = array_pad(explode('..', $sig->scope, 2), 2, '');

        return ['from' => $from, 'to' => $to];
    }

    private static function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (DocumentSignature::where('code', $code)->exists());

        return $code;
    }

    /** Typed or scanned input → the stored code (dashes, spaces and case ignored). */
    public static function normalize(string $input): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $input) ?? '');
    }

    public static function find(string $input): ?DocumentSignature
    {
        $code = self::normalize($input);

        return strlen($code) === self::CODE_LENGTH ? DocumentSignature::where('code', $code)->first() : null;
    }

    // ── Keys and digests ───────────────────────────────────────────────────────

    private static function key(): string
    {
        $appKey = (string) config('app.key');
        if (str_starts_with($appKey, 'base64:')) {
            $appKey = base64_decode(substr($appKey, 7));
        }

        return hash_hmac('sha256', 'insight-bos/document-signatures/v1', $appKey, true);
    }

    public static function keyId(): string
    {
        return substr(hash('sha256', self::key()), 0, 8);
    }

    /** @param array<string, mixed> $payload */
    public static function digest(array $payload): string
    {
        return hash('sha256', self::canonical($payload));
    }

    /** Keys sorted at every level, so the same content always gives the same digest. */
    private static function canonical(mixed $v): string
    {
        return json_encode(self::sorted($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    private static function sorted(mixed $v): mixed
    {
        if (! is_array($v)) {
            return $v;
        }
        if (! array_is_list($v)) {
            ksort($v, SORT_STRING);
        }

        return array_map(self::sorted(...), $v);
    }

    private static function hmac(DocumentSignature $sig): string
    {
        return hash_hmac('sha256', implode('|', [
            $sig->code, $sig->kind, $sig->signable_type, $sig->signable_id, $sig->scope, $sig->version, $sig->digest,
        ]), self::key());
    }

    // ── What each document signs ───────────────────────────────────────────────

    private static function money(float|string|null $v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    /**
     * The printed facts that matter. fields = [label, value] rows shown on the verification page.
     *
     * @param  array{from?: string, to?: string}  $ctx
     * @return array{title: string, number: ?string, date: ?string, party: array{type: string, id: int, name: string}|null, amount: string, currency: string, fields: list<array{0: string, 1: string}>}
     */
    public static function payload(string $kind, Model $doc, array $ctx = []): array
    {
        $m = self::money(...);

        switch ($kind) {
            case 'invoice':
                /** @var Invoice $doc */
                $doc->loadMissing('items', 'client:id,name');
                $lines = $doc->items->map(fn ($it) => trim($it->name).' — '.rtrim(rtrim(number_format((float) $it->quantity, 2, '.', ''), '0'), '.')
                    .' × '.$m($it->unit_price).($it->unit ? ' / '.$it->unit : ''))->implode("\n");
                $tax = $doc->totals()['tax'];

                return self::shape('فاتورة', $doc->number, $doc->issue_date?->toDateString(), ['client', $doc->client_id, $doc->client?->name],
                    $m($doc->grandTotal()), $doc->currency, array_filter([
                        ['العنوان', (string) $doc->title],
                        ['تاريخ الاستحقاق', (string) $doc->due_date?->toDateString()],
                        $tax > 0 ? ['الضريبة', $m($tax).' '.$doc->currency] : null,
                        ['البنود', $lines],
                    ]));

            case 'receipt':
            case 'refund':
                /** @var Payment $doc */
                $doc->loadMissing('client:id,name', 'account:id,name');

                return self::shape(self::KINDS[$kind], $doc->number, $doc->date->toDateString(), ['client', $doc->client_id, $doc->client?->name],
                    $m($doc->amount), $doc->currency, array_filter([
                        ['طريقة الدفع', (string) (config('finance.payment_methods')[$doc->method] ?? $doc->method)],
                        $doc->account ? ['الحساب', (string) $doc->account->name] : null,
                        $doc->reference ? ['المرجع', (string) $doc->reference] : null,
                    ]));

            case 'statement':
                /** @var Client $doc */
                $s = Receivables::statement($doc, (string) ($ctx['from'] ?? ''), (string) ($ctx['to'] ?? ''));

                return self::shape('كشف حساب', null, (string) ($ctx['to'] ?? ''), ['client', $doc->id, $doc->name],
                    $m($s['closing']), 'USD', [
                        ['الفترة', ($ctx['from'] ?? '').' — '.($ctx['to'] ?? '')],
                        ['الرصيد الافتتاحي', $m($s['opening']).' USD'],
                        ['مدين (فواتير ومردودات)', $m($s['debit']).' USD'],
                        ['دائن (مقبوضات)', $m($s['credit']).' USD'],
                        ['عدد الحركات', (string) count($s['rows'])],
                    ]);

            case 'payslip':
                /** @var PayrollLine $doc */
                $doc->loadMissing('items', 'run', 'user:id,name', 'employee');
                $cur = (string) config('payroll.currency');
                $items = fn (string $dir) => $doc->items->where('direction', $dir)->where('amount', '>', 0)
                    ->map(fn ($i) => $i->label.': '.$m($i->amount))->implode("\n");

                return self::shape('قسيمة راتب', $doc->employee?->employee_no, $doc->run->pay_date?->toDateString(),
                    ['user', $doc->user_id, $doc->user?->name], $m($doc->net()), $cur, array_filter([
                        ['الشهر', PayslipPdf::monthName($doc)],
                        ['المستحقات', $m($doc->earnings()).' '.$cur],
                        ['الخصومات', $m($doc->deductions()).' '.$cur],
                        ['طريقة الصرف', (string) config("payroll.payment_methods.{$doc->payment_method}")],
                        ['تفصيل المستحقات', $items('earning')],
                        ($d = $items('deduction')) !== '' ? ['تفصيل الخصومات', $d] : null,
                    ]));

            case 'vendor_payment':
                /** @var VendorPayment $doc */
                $doc->loadMissing('vendor:id,name', 'account:id,name');

                return self::shape(self::KINDS[$kind], $doc->number, $doc->date->toDateString(), ['vendor', $doc->vendor_id, $doc->vendor?->name],
                    $m($doc->amount), $doc->currency, array_filter([
                        ['طريقة الدفع', (string) (config('finance.payment_methods')[$doc->method] ?? $doc->method)],
                        $doc->account ? ['من حساب', (string) $doc->account->name] : null,
                        $doc->reference ? ['المرجع', (string) $doc->reference] : null,
                    ]));

            case 'advance':
            case 'salary_advance':
                /** @var Advance $doc */
                $doc->loadMissing('user:id,name', 'account:id,name');

                return self::shape(self::KINDS[$kind], $doc->number, $doc->date->toDateString(), ['user', $doc->user_id, $doc->user?->name],
                    $m($doc->amount), $doc->currency, array_filter([
                        ['النوع', (string) (config('finance.advance_kinds')[$doc->kind] ?? $doc->kind)],
                        $doc->account ? ['من حساب', (string) $doc->account->name] : null,
                    ]));

            case 'reimbursement':
                /** @var Reimbursement $doc */
                $doc->loadMissing('user:id,name', 'account:id,name', 'expenses:id,reimbursement_id,number');

                return self::shape(self::KINDS[$kind], self::reimbursementNumber($doc), $doc->date->toDateString(), ['user', $doc->user_id, $doc->user?->name],
                    $m($doc->amount), $doc->currency, array_filter([
                        $doc->account ? ['من حساب', (string) $doc->account->name] : null,
                        ['عن المصروفات', $doc->expenses->pluck('number')->filter()->implode('، ')],
                    ]));
        }

        throw new \InvalidArgumentException("Unknown kind $kind");
    }

    public static function reimbursementNumber(Reimbursement $r): string
    {
        return 'RMB-'.$r->date->format('Y').'-'.str_pad((string) $r->id, 4, '0', STR_PAD_LEFT);
    }

    /** @param array{0: string, 1: int|null, 2: string|null} $party @param list<array{0: string, 1: string}|false|null> $fields */
    private static function shape(string $title, ?string $number, ?string $date, array $party, string $amount, ?string $currency, array $fields): array
    {
        return [
            'title' => $title,
            'number' => $number,
            'date' => $date,
            'party' => $party[1] ? ['type' => $party[0], 'id' => (int) $party[1], 'name' => (string) $party[2]] : null,
            'amount' => $amount,
            'currency' => (string) $currency,
            'fields' => array_values(array_filter($fields)),
        ];
    }

    // ── Verification ───────────────────────────────────────────────────────────

    public static function document(DocumentSignature $sig): ?Model
    {
        $class = self::MODELS[$sig->kind] ?? null;
        if (! $class) {
            return null;
        }
        $q = $class::query();
        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $q->withTrashed();
        }

        return $q->find($sig->signable_id);
    }

    /**
     * May this person see the signature's details? Unknown codes and other people's documents get the same answer
     * on the page («not found»), so a code reveals nothing to someone it does not concern.
     */
    public static function canView(User $user, DocumentSignature $sig): bool
    {
        if ($user->is_super_admin) {
            return true;
        }
        $doc = self::document($sig);
        $financeAll = $user->permissionScope('finance.view') === 'all';

        if ($user->isPortal()) {
            return in_array($sig->kind, ['invoice', 'receipt', 'refund', 'statement'], true)
                && $sig->party_type === 'client' && (int) $sig->party_id === (int) $user->client_id;
        }
        if ($user->is_guest) {
            return false;
        }

        return match ($sig->kind) {
            'invoice', 'receipt', 'refund' => $doc && method_exists($doc, 'isVisibleTo') ? $doc->isVisibleTo($user, 'finance.view') : $financeAll,
            'statement', 'vendor_payment', 'salary_advance' => $financeAll || ($sig->kind === 'vendor_payment' && self::isVendorsContractor($user, (int) $sig->party_id)),
            'advance', 'reimbursement' => $financeAll || ($sig->party_type === 'user' && (int) $sig->party_id === $user->id),
            'payslip' => $user->hasPermission('payroll.pay'),
            default => false,
        };
    }

    private static function isVendorsContractor(User $user, int $vendorId): bool
    {
        return $vendorId > 0 && Employee::where('user_id', $user->id)->where('employment_type', 'freelancer')->where('vendor_id', $vendorId)->exists();
    }

    /**
     * The verdict for one code:
     *  valid      — authentic, and the document still says exactly this;
     *  superseded — authentic, but a newer version of the document was printed since;
     *  changed    — authentic, but the document's data no longer match this version;
     *  missing    — authentic, the document no longer exists;
     *  old_key    — signed with an earlier APP_KEY: the record cannot be re-checked cryptographically;
     *  tampered   — the stored signature does not match its own data.
     *
     * @return array<string, mixed>
     */
    public static function check(DocumentSignature $sig): array
    {
        $doc = self::document($sig);
        $oldKey = $sig->key_id !== self::keyId();
        $authentic = $oldKey || hash_equals(self::hmac($sig), (string) $sig->hmac);
        if ($authentic && ! $oldKey) {
            $authentic = hash_equals(self::digest($sig->payload ?? []), (string) $sig->digest);
        }
        $live = $doc ? rescue(fn () => self::payload($sig->kind, $doc, self::ctxOf($sig)), null, false) : null;
        $newer = DocumentSignature::where('signable_type', $sig->signable_type)->where('signable_id', $sig->signable_id)
            ->where('kind', $sig->kind)->where('scope', $sig->scope)->where('version', '>', $sig->version)
            ->orderByDesc('version')->first(['id', 'version', 'signed_at']);

        $state = match (true) {
            ! $authentic => 'tampered',
            $live === null => 'missing',
            self::digest($live) === $sig->digest => $oldKey ? 'old_key' : 'valid',
            $newer !== null => 'superseded',
            default => 'changed',
        };

        return [
            'state' => $state,
            'changes' => $live && $authentic && $state !== 'valid' && $state !== 'old_key' ? self::diff($sig->payload ?? [], $live) : [],
            'newer' => $newer ? ['version' => $newer->version, 'signed_at' => $newer->signed_at?->toDateTimeString()] : null,
            'status' => $doc ? self::status($sig->kind, $doc) : null,
        ];
    }

    /** @return list<array{label: string, signed: string, now: string}> */
    private static function diff(array $signed, array $live): array
    {
        $rows = fn (array $p) => collect([
            ['الرقم', (string) ($p['number'] ?? '')],
            ['التاريخ', (string) ($p['date'] ?? '')],
            ['الطرف', (string) ($p['party']['name'] ?? '')],
            ['المبلغ', trim(($p['amount'] ?? '').' '.($p['currency'] ?? ''))],
            ...($p['fields'] ?? []),
        ])->mapWithKeys(fn ($r) => [$r[0] => $r[1]]);
        $a = $rows($signed);
        $b = $rows($live);

        return $a->keys()->merge($b->keys())->unique()
            ->filter(fn ($k) => ($a[$k] ?? '') !== ($b[$k] ?? ''))
            ->map(fn ($k) => ['label' => $k, 'signed' => (string) ($a[$k] ?? '—'), 'now' => (string) ($b[$k] ?? '—')])
            ->values()->all();
    }

    /** The document's state today (not part of the signature: paying an invoice does not change what was printed). @return array{label: string, tone: string}|null */
    private static function status(string $kind, Model $doc): ?array
    {
        $posted = fn ($d) => $d->status === 'posted' ? ['label' => 'سارٍ', 'tone' => 'green'] : ['label' => 'معكوس (أُلغي)', 'tone' => 'red'];

        return match ($kind) {
            'invoice' => (function () use ($doc) {
                $s = $doc->displayStatus();

                return ['label' => config("finance.invoice_statuses.$s", $s), 'tone' => match ($s) {
                    'paid' => 'green', 'cancelled' => 'red', 'overdue' => 'amber', default => 'sky',
                }];
            })(),
            'receipt', 'refund', 'vendor_payment', 'advance', 'salary_advance', 'reimbursement' => $posted($doc),
            'payslip' => $doc->isDelivered()
                ? ['label' => 'سُلِّم الراتب في '.$doc->delivered_on?->toDateString(), 'tone' => 'green']
                : ['label' => in_array($doc->run?->status, ['approved', 'paid'], true) ? 'معتمد، بانتظار التسليم' : 'الكشف أُعيد إلى المسودة', 'tone' => in_array($doc->run?->status, ['approved', 'paid'], true) ? 'sky' : 'amber'],
            default => null,
        };
    }

    /** Count a successful look-up (shown to finance on the page). */
    public static function touch(DocumentSignature $sig): void
    {
        $sig->timestamps = false;
        $sig->forceFill(['verify_count' => $sig->verify_count + 1, 'last_verified_at' => now()])->saveQuietly();
        $sig->timestamps = true;
    }

    // ── On paper ───────────────────────────────────────────────────────────────

    /** Left-to-right text inside an Arabic mPDF line (LRE … PDF; `direction` on a span is not enough). */
    private static function ltr(string $s): string
    {
        return "\u{202A}".$s."\u{202C}";
    }

    /** The block printed at the end of the document: QR code, how to verify, the code and the fingerprint. */
    public static function seal(DocumentSignature $sig): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $host = preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/'));

        return '<table width="100%" style="margin-top:16pt;border:0.8pt solid #cbd5e1;border-collapse:separate;border-radius:6pt;page-break-inside:avoid"><tr>'
            .'<td width="24%" style="padding:6pt;text-align:center;vertical-align:middle"><barcode code="'.$e($sig->url()).'" type="QR" size="0.75" error="M" disableborder="1" /></td>'
            .'<td style="padding:6pt 4pt;vertical-align:middle;font-size:8.5pt;color:#475569;line-height:1.6">'
            .'<div style="font-size:10pt;font-weight:bold;color:#00027C">وثيقة موقّعة رقمياً من '.$e(QuotePdf::company()['name']).'</div>'
            .'<div>للتحقق من صحتها امسح الرمز، أو افتح '.$e(self::ltr($host.'/verify')).' وأدخل رمز التحقق بعد تسجيل الدخول.</div>'
            .'<div>رمز التحقق: <b style="color:#0082F6">'.$e(self::ltr($sig->formattedCode())).'</b>'
            .' &nbsp;·&nbsp; البصمة: '.$e(self::ltr($sig->fingerprint())).($sig->version > 1 ? ' &nbsp;·&nbsp; النسخة '.$sig->version : '').'</div>'
            .'</td></tr></table>';
    }
}
