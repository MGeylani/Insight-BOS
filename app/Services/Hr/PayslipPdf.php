<?php

namespace App\Services\Hr;

use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Services\Pdf\PdfRenderer;
use App\Services\Sales\QuotePdf;
use App\Services\Signatures\DocumentSigner;

/** Payslips as a branded PDF, printed by finance and signed by the employee on receipt (never shown to staff). */
class PayslipPdf
{
    public const MONTHS = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    public static function monthName(PayrollLine $line): string
    {
        $p = $line->run->period;

        return self::MONTHS[$p->month - 1].' '.$p->year;
    }

    public static function runFilename(PayrollRun $run): string
    {
        return "قسائم-رواتب-{$run->month()}.pdf";
    }

    public static function filename(PayrollLine $line): string
    {
        $name = preg_replace('/[\\\\\/:*?"<>|]+/u', '-', (string) $line->user?->name);

        return "قسيمة-راتب-{$line->run->month()}-$name.pdf";
    }

    /** @return array<string, mixed> what the view needs */
    public static function data(PayrollLine $line): array
    {
        $line->loadMissing('items', 'run', 'user:id,name,email', 'employee', 'department:id,name', 'deliverer:id,name');
        $run = $line->run;
        $row = fn ($i) => ['label' => $i->label, 'amount' => (float) $i->amount, 'detail' => self::detail($i, $line)];

        return [
            'logo' => resource_path('pdf/logo.png'),
            'company' => QuotePdf::company()['name'],
            'month' => self::monthName($line),
            'ym' => $run->month(),
            'delivered' => $line->isDelivered(),
            'delivered_on' => $line->delivered_on?->toDateString(),
            'delivered_by' => $line->deliverer?->name,
            'pay_date' => $run->pay_date?->toDateString(),
            'name' => $line->user?->name,
            'number' => $line->employee?->employee_no,
            'job' => $line->job_title,
            'department' => $line->department?->name,
            'method' => config("payroll.payment_methods.{$line->payment_method}"),
            'payout' => $line->payment_method === 'transfer' ? $line->payout : null,
            'earnings' => $line->items->where('direction', 'earning')->where('amount', '>', 0)->map($row)->values()->all(),
            'deductions' => $line->items->where('direction', 'deduction')->where('amount', '>', 0)->map($row)->values()->all(),
            'total_earnings' => $line->earnings(),
            'total_deductions' => $line->deductions(),
            'net' => $line->net(),
            'currency' => config('payroll.currency'),
            'salary' => (float) $line->base_salary + (float) $line->allowances,
            'salary_currency' => $line->pay_currency,
            'fx' => (float) $line->fx_rate,
            'work_days' => (int) $line->work_days,
            'employed_days' => (int) $line->employed_days,
            'day_rate' => round((float) $line->day_rate, 2),
            'generated' => today()->toDateString(),
        ];
    }

    /** A short note under an item: days, minutes, collected amount… */
    private static function detail($item, PayrollLine $line): ?string
    {
        $q = $item->quantity !== null ? (float) $item->quantity : null;

        return match ($item->kind) {
            'base', 'allowances' => ($item->meta['served_days'] ?? null) ? "عن {$item->meta['served_days']} يوماً من 30" : null,
            'commission' => $q !== null ? 'من المحصَّل '.number_format($q, 2).' USD' : null,
            'absence', 'unpaid_leave' => $q ? 'بأجر اليوم '.number_format((float) $line->day_rate, 2).' USD' : null,
            'lateness' => ($item->meta['covered'] ?? 0) ? "بعد ما غطّاه رصيد الإذن ({$item->meta['covered']} دقيقة)" : null,
            'advance' => isset($item->meta['currency']) && $item->meta['currency'] !== 'USD' ? 'بعملة السلفة '.number_format((float) $item->meta['amount'], 2).' '.$item->meta['currency'] : null,
            default => null,
        };
    }

    /** One payslip, or a whole run (one page each, to print and have signed). @param iterable<PayrollLine>|PayrollLine $lines */
    public static function render(iterable|PayrollLine $lines): string
    {
        // Each payslip is signed on its own page (the run's PDF is many documents, so no code in the shared footer).
        $slips = collect($lines instanceof PayrollLine ? [$lines] : $lines)
            ->map(fn (PayrollLine $l) => self::data($l) + ['seal' => DocumentSigner::seal(DocumentSigner::sign($l))])->values()->all();
        $co = QuotePdf::company();
        $html = view('pdf.payslip', ['slips' => $slips])->render();
        $first = $slips[0];

        return (new PdfRenderer)->render($html, [
            'title' => count($slips) === 1 ? "قسيمة راتب {$first['month']} — {$first['name']}" : "قسائم رواتب {$first['month']}",
            'author' => $co['name'],
            'footer' => PdfRenderer::footer(implode(' · ', array_filter([$co['name'], $co['website'], $co['email'], $co['phone']]))),
        ]);
    }
}
