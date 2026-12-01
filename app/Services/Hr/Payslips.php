<?php

namespace App\Services\Hr;

use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Mail\MailSettings;
use App\Services\Mail\MailTexts;
use App\Services\Mail\Outbox;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Payslips. A person sees their own once the run is paid («حضوري وإجازاتي ← قسائمي»); payroll staff (payroll.view) see
 * any line at any stage (marked «غير نهائي» until paid). When a run is paid each person gets theirs by email with the
 * PDF (setting `email_payslips`, and the global switch for automatic email); payroll can (re)send from the run page.
 */
class Payslips
{
    public static function canSee(User $user, PayrollLine $line): bool
    {
        if ($user->hasPermission('payroll.view')) {
            return true;
        }

        return (int) $line->user_id === $user->id && $line->run?->status === 'paid';
    }

    /** The person's paid payslips, newest first. @return Collection<int, PayrollLine> */
    public static function forUser(User $user): Collection
    {
        return PayrollLine::with(['items', 'run'])->where('user_id', $user->id)
            ->whereHas('run', fn ($q) => $q->where('status', 'paid'))->get()
            ->sortByDesc(fn (PayrollLine $l) => $l->run->period)->values();
    }

    /** Automatic email when a run is paid (both switches on). Never breaks the payment. */
    public static function sendOnPay(PayrollRun $run): int
    {
        if (! Payroll::settings()['email_payslips'] || ! MailSettings::automation()['enabled']) {
            return 0;
        }
        try {
            return self::send($run);
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    /**
     * Email the payslips of a paid run, to everyone or one person. Returns how many were queued
     * (people without an email or with a disabled account are skipped).
     */
    public static function send(PayrollRun $run, ?int $userId = null, ?User $by = null): int
    {
        if ($run->status !== 'paid') {
            throw ValidationException::withMessages(['run' => 'تُرسل القسائم بعد صرف الكشف.']);
        }
        $lines = $run->lines()->with(['items', 'run', 'user', 'employee', 'department:id,name'])
            ->when($userId, fn ($q) => $q->where('user_id', $userId))->get();
        $sent = 0;
        foreach ($lines as $line) {
            if (! $line->user) {
                continue;
            }
            $link = url('/self/payslips');
            [$subject, $m] = MailTexts::mail('hr.payslip', [
                'الاسم' => $line->user->name,
                'الشهر' => PayslipPdf::monthName($line),
                'الصافي' => number_format($line->net(), 2).' '.config('payroll.currency'),
                'تاريخ_الصرف' => Outbox::ltr($run->paid_on ?? today()),
                'الرابط' => $link,
            ], ['button' => ['label' => 'قسائمي في Insight BOS', 'url' => $link]]);
            $mail = Outbox::toUser($line->user, $subject, $m, 'hr.payslip', [
                'record' => $line,
                'attachments' => [['name' => PayslipPdf::filename($line), 'content' => PayslipPdf::render($line), 'mime' => 'application/pdf']],
            ]);
            if ($mail) {
                $line->forceFill(['payslip_sent_at' => now()])->save();
                $sent++;
            }
        }
        ActivityLogger::log('payroll.payslips_sent', $run, "إرسال قسائم {$run->label()} بالبريد ($sent)".($by ? '' : ' تلقائياً عند الصرف'));

        return $sent;
    }
}
