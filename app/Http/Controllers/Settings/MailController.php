<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\OutboxMail;
use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Mail\MailSettings;
use App\Services\Mail\NotificationPrefs;
use App\Services\Mail\Outbox;
use App\Services\Reports\WeeklyReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** «البريد الصادر»: SMTP (Plesk), a test message, the switches over automatic email. The sent/failed log is in «حالة النظام». */
class MailController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Mail', [
            'smtp' => MailSettings::smtp(),
            'reminders' => MailSettings::clientReminders(),
            'reminderRules' => [
                'deliverables_after_days' => (int) config('notify.client_reminders.deliverables_after_days'),
                'deliverables_every_days' => (int) config('notify.client_reminders.deliverables_every_days'),
                'invoice_days' => array_values((array) config('notify.client_reminders.invoice_days')),
            ],
            'automation' => MailSettings::automation(),
            'weekly' => WeeklyReport::settings() + ['default_names' => User::where('is_super_admin', true)->where('is_active', true)->orderBy('name')->pluck('name')],
            // Staff who may receive the weekly report (it shows each one only the reports they may open).
            'staff' => User::where('is_active', true)->where('is_guest', false)->orderBy('name')->get(['id', 'name', 'email', 'is_super_admin'])
                ->filter(fn ($u) => $u->hasPermission('reports.view'))->map(fn ($u) => $u->only('id', 'name'))->values(),
            'groups' => NotificationPrefs::groups(),
            'optedOut' => Client::where('mail_opt_out', true)->orderBy('name')->get(['id', 'name', 'mail_opt_out_at', 'mail_opt_out_source'])
                ->map(fn ($c) => [...$c->only('id', 'name', 'mail_opt_out_source'), 'at' => $c->mail_opt_out_at?->toIso8601String()]),
            'env' => ['mailer' => config('mail.default'), 'live' => MailSettings::live()],
            'outbox' => ['pending' => OutboxMail::where('status', 'pending')->count(), 'failed' => OutboxMail::where('status', 'failed')->count()],
            'me' => $request->user()->email,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['boolean'],
            'host' => [Rule::requiredIf($request->boolean('enabled')), 'nullable', 'string', 'max:190'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(['ssl', 'tls'])],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:190'],
            'from_address' => ['required', 'email', 'max:190'],
            'from_name' => ['required', 'string', 'max:120'],
        ]);
        MailSettings::save($data);
        ActivityLogger::log('settings.mail', null, 'تعديل إعدادات البريد الصادر', collect($data)->except('password')->all() + ['password_changed' => ! empty($data['password'])]);

        return back()->with('success', 'حُفظت إعدادات البريد. أرسل رسالة تجربة للتأكد.');
    }

    /** Sends straight away (not through the outbox) so the error, if any, shows here. */
    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email', 'max:190']]);
        try {
            Outbox::sendNow($data['to'], 'رسالة تجربة من Insight BOS', [
                'title' => 'البريد الصادر يعمل',
                'lines' => ['هذه رسالة تجربة من «الإعدادات ← البريد الصادر». وصولها يعني أن إعداد SMTP صحيح.', 'أُرسلت '.now()->format('Y-m-d H:i').' بواسطة '.$request->user()->name.'.'],
                'button' => ['label' => 'فتح Insight BOS', 'url' => url('/dashboard')],
            ]);
        } catch (\Throwable $e) {
            return back()->with('error', 'فشل الإرسال: '.mb_substr($e->getMessage(), 0, 400));
        }
        ActivityLogger::log('settings.mail_test', null, "رسالة تجربة إلى {$data['to']}");

        return back()->with('success', MailSettings::live()
            ? "أُرسلت رسالة التجربة إلى {$data['to']}. تحقق من صندوق الوارد (والرسائل غير المرغوبة)."
            : 'لم تخرج الرسالة: البريد غير مفعّل (MAIL_MAILER='.config('mail.default').'). فعّل SMTP أعلاه.');
    }

    /** «الرسائل التلقائية»: master switch, who gets each notification group and the digest, client reminders. */
    public function automation(Request $request): RedirectResponse
    {
        $aud = Rule::in(['all', 'managers', 'off']);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'groups' => ['array'],
            'groups.*' => ['string', $aud],
            'digest' => ['required', 'string', $aud],
            'deliverables' => ['required', 'boolean'],
            'invoices' => ['required', 'boolean'],
            'monthly_report' => ['boolean'],
            'weekly_enabled' => ['boolean'],
            'weekly_recipients' => ['array'],
            'weekly_recipients.*' => ['integer'],
        ]);
        MailSettings::saveAutomation($data);
        Setting::put('mail.client_reminders', ['deliverables' => $request->boolean('deliverables'), 'invoices' => $request->boolean('invoices'), 'monthly_report' => $request->boolean('monthly_report')]);
        if ($request->has('weekly_enabled')) {
            WeeklyReport::save(['enabled' => $request->boolean('weekly_enabled'), 'recipients' => $data['weekly_recipients'] ?? []]);
        }
        ActivityLogger::log('settings.mail_automation', null, 'تعديل الرسائل التلقائية', $data);

        return back()->with('success', 'حُفظت إعدادات الرسائل التلقائية.');
    }

    /** From «حالة النظام»: send a failed mail again now. */
    public function retry(OutboxMail $mail): RedirectResponse
    {
        abort_if($mail->status === 'sent', 422);

        return Outbox::retry($mail)
            ? back()->with('success', "أُرسلت الرسالة إلى {$mail->to_email}.")
            : back()->with('error', 'فشل الإرسال مجدداً: '.mb_substr((string) $mail->fresh()->error, 0, 300));
    }

    /** From «حالة النظام»: read a message as it was sent (the logo is shown from the site). */
    public function show(OutboxMail $mail): \Illuminate\Http\Response
    {
        return response(str_replace('cid:logo', asset('images/logo-white.svg'), $mail->html), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
