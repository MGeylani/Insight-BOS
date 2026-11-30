<?php

namespace App\Services\Hr;

use App\Models\PayrollLine;
use App\Services\Pdf\PdfRenderer;
use App\Services\Sales\QuotePdf;

/** One person's payslip for a month as a branded PDF (self-service, the run page and the payslip email). */
class PayslipPdf
{
    public const MONTHS = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    public static function monthName(PayrollLine $line): string
    {
        $p = $line->run->period;

        return self::MONTHS[$p->month - 1].' '.$p->year;
    }

    public static function filename(PayrollLine $line): string
    {
        $name = preg_replace('/[\\\\\/:*?"<>|]+/u', '-', (string) $line->user?->name);

        return "قسيمة-راتب-{$line->run->month()}-$name.pdf";
    }

    /** The bank account or wallet with only its last 4 characters shown (a payslip gets forwarded and printed). */
    public static function mask(?string $payout): ?string
    {
        if (! $payout) {
            return null;
        }

        return preg_replace_callback('/[A-Za-z0-9][A-Za-z0-9 \-]{5,}[A-Za-z0-9]/u', function ($m) {
            $plain = preg_replace('/[\s\-]/', '', $m[0]);

            return strlen($plain) <= 4 ? $m[0] : 'رقم ينتهي بـ '.substr($plain, -4);
        }, $payout);
    }

    /** @return array<string, mixed> what the view needs */
    public static function data(PayrollLine $line): array
    {
        $line->loadMissing('items', 'run', 'user:id,name,email', 'employee', 'department:id,name');
        $run = $line->run;
        $row = fn ($i) => ['label' => $i->label, 'amount' => (float) $i->amount, 'detail' => self::detail($i, $line)];

        return [
            'logo' => resource_path('pdf/logo.png'),
            'company' => QuotePdf::company()['name'],
            'month' => self::monthName($line),
            'ym' => $run->month(),
            'paid' => $run->status === 'paid',
            'status' => config("payroll.statuses.{$run->status}"),
            'pay_date' => ($run->paid_on ?? $run->pay_date)?->toDateString(),
            'name' => $line->user?->name,
            'number' => $line->employee?->employee_no,
            'job' => $line->job_title,
            'department' => $line->department?->name,
            'method' => config("payroll.payment_methods.{$line->payment_method}"),
            'payout' => $line->payment_method === 'transfer' ? self::mask($line->payout) : null,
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

    public static function render(PayrollLine $line): string
    {
        $d = self::data($line);
        $co = QuotePdf::company();
        $html = view('pdf.payslip', ['d' => $d])->render();

        return (new PdfRenderer)->render($html, [
            'title' => "قسيمة راتب {$d['month']} — {$d['name']}",
            'author' => $co['name'],
            'footer' => PdfRenderer::footer(implode(' · ', array_filter([$co['name'], $co['website'], $co['email'], $co['phone']]))),
        ]);
    }
}
