<?php

namespace App\Services\Finance;

use App\Models\Advance;
use App\Models\Reimbursement;
use App\Models\User;
use App\Models\VendorPayment;
use App\Services\Pdf\PdfRenderer;
use App\Services\Sales\QuotePdf;
use App\Services\Signatures\DocumentSigner;

/**
 * The printed payment voucher (سند صرف): money paid to a vendor or contractor, a cash advance handed to an employee,
 * or a reimbursement. Signed digitally; the payee signs the paper on receipt and finance archives it.
 * Reversed vouchers carry a «معكوس» watermark.
 */
class PayoutPdf
{
    public static function filename(VendorPayment|Advance|Reimbursement $doc): string
    {
        return self::number($doc).'.pdf';
    }

    public static function number(VendorPayment|Advance|Reimbursement $doc): string
    {
        return $doc instanceof Reimbursement ? DocumentSigner::reimbursementNumber($doc) : (string) $doc->number;
    }

    /** @return array<string, mixed> */
    public static function data(VendorPayment|Advance|Reimbursement $doc): array
    {
        $methods = config('finance.payment_methods');
        $common = [
            'logo' => resource_path('pdf/logo.png'),
            'company' => QuotePdf::company(),
            'number' => self::number($doc),
            'date' => $doc->date->format('Y-m-d'),
            'amount' => (float) $doc->amount,
            'currency' => $doc->currency,
            'by' => $doc->created_by ? User::withTrashed()->whereKey($doc->created_by)->value('name') : null,
        ];

        if ($doc instanceof VendorPayment) {
            $doc->loadMissing('vendor', 'account', 'allocations.expense:id,number,description,vendor_ref');

            return $common + [
                'title' => 'سند صرف',
                'subtitle' => $doc->vendor?->type === 'freelancer' ? 'دفعة لمتعاقد' : 'دفعة لمورد',
                'payee' => $doc->vendor?->name ?? '—',
                'rows' => array_values(array_filter([
                    ['طريقة الدفع', $methods[$doc->method] ?? $doc->method],
                    $doc->account ? ['من حساب', $doc->account->name] : null,
                    $doc->reference ? ['المرجع', $doc->reference] : null,
                    $doc->vendor?->payment_details ? ['بيانات الدفع للمستفيد', $doc->vendor->payment_details] : null,
                    $doc->notes ? ['البيان', $doc->notes] : null,
                ])),
                'lines_title' => 'عن فواتير المورد',
                'lines' => $doc->allocations->map(fn ($a) => [
                    'label' => trim(($a->expense?->number ?? '').' '.($a->expense?->vendor_ref ? '('.$a->expense->vendor_ref.')' : '')),
                    'detail' => $a->expense?->description,
                    'amount' => (float) $a->payment_amount,
                ])->all(),
                'reversed' => ! $doc->isPosted(),
            ];
        }

        if ($doc instanceof Advance) {
            $doc->loadMissing('user:id,name', 'account');

            return $common + [
                'title' => 'سند صرف',
                'subtitle' => config('finance.advance_kinds')[$doc->kind] ?? 'عهدة',
                'payee' => $doc->user?->name ?? '—',
                'rows' => array_values(array_filter([
                    $doc->account ? ['من حساب', $doc->account->name] : null,
                    $doc->kind === 'salary_advance' ? ['الاسترداد', $doc->repay_mode === 'instalments'
                        ? "على {$doc->instalments} أقساط شهرية من الراتب".($doc->repay_from ? ' ابتداءً من '.$doc->repay_from->format('Y-m') : '')
                        : 'دفعة واحدة من الراتب'.($doc->repay_from ? ' عن '.$doc->repay_from->format('Y-m') : ' التالي')] : null,
                    $doc->notes ? ['البيان', $doc->notes] : null,
                ])),
                'lines_title' => null,
                'lines' => [],
                'reversed' => ! $doc->isPosted(),
            ];
        }

        $doc->loadMissing('user:id,name', 'account', 'expenses:id,reimbursement_id,number,description,amount,currency');

        return $common + [
            'title' => 'سند صرف',
            'subtitle' => 'تعويض مصروفات',
            'payee' => $doc->user?->name ?? '—',
            'rows' => array_values(array_filter([
                $doc->account ? ['من حساب', $doc->account->name] : null,
                $doc->reference ? ['المرجع', $doc->reference] : null,
            ])),
            'lines_title' => 'عن المصروفات',
            'lines' => $doc->expenses->map(fn ($e) => ['label' => (string) $e->number, 'detail' => $e->description, 'amount' => (float) $e->amount, 'currency' => $e->currency])->all(),
            'reversed' => $doc->status !== 'posted',
        ];
    }

    public static function render(VendorPayment|Advance|Reimbursement $doc): string
    {
        $d = self::data($doc);
        $sig = DocumentSigner::sign($doc);
        $d['seal'] = DocumentSigner::seal($sig);
        $co = $d['company'];

        return (new PdfRenderer)->render(view('pdf.payout', ['d' => $d])->render(), [
            'title' => "{$d['title']} {$d['number']}",
            'author' => $co['name'],
            'watermark' => $d['reversed'] ? 'معكوس' : null,
            'footer' => PdfRenderer::footer(implode(' · ', array_filter([$co['name'], $co['website'], $co['email'], $co['phone']])), $sig->formattedCode()),
        ]);
    }
}
