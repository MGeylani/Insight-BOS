<?php

namespace App\Services\Mail;

use App\Models\Client;
use App\Models\OutboxMail;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Tasks\Access;

/**
 * Account emails: «set your password» invitations (team members, contractors/guests, client portal)
 * and «forgot password». The link is still returned so it can be copied by hand as a fallback.
 */
class AccountMail
{
    /**
     * Email a set-password link. $kind: team | guest | portal.
     *
     * @return array{link: string, mail: ?OutboxMail}
     */
    public static function invite(User $user, string $kind, ?User $by = null, ?string $place = null): array
    {
        $link = Access::passwordLink($user);
        $company = MailTexts::company();
        $kind = in_array($kind, ['portal', 'guest'], true) ? $kind : 'team';
        [$subject, $m] = MailTexts::mail("account.invite_$kind", [
            'الاسم' => $user->name,
            'البريد' => $user->email,
            'الداعي' => $by ? "{$by->name} من {$company}" : $company,
            'المكان' => $place ? "«{$place}»" : 'مهام مشتركة',
            'العميل' => $place ?? Client::find($user->client_id)?->name,
            'الرابط' => $link,
            'مدة_الرابط' => self::duration((int) config('auth.passwords.users.expire', 4320)),
        ], ['button' => ['label' => $kind === 'portal' ? 'تعيين كلمة المرور والدخول' : 'تعيين كلمة المرور', 'url' => $link]]);
        $mail = Outbox::toUser($user, $subject, $m, "account.invite_$kind");
        if ($mail) {
            ActivityLogger::log('mail.invite_sent', $user, "إرسال رابط تعيين كلمة المرور بالبريد إلى {$user->email}");
        }

        return ['link' => $link, 'mail' => $mail];
    }

    /** «Forgot password» (User::sendPasswordResetNotification). */
    public static function reset(User $user, string $token): void
    {
        $link = url(route('password.reset', ['token' => $token, 'email' => $user->email], false));
        [$subject, $m] = MailTexts::mail('account.reset', [
            'الاسم' => $user->name,
            'البريد' => $user->email,
            'النظام' => $user->isPortal() ? 'بوابة عملاء '.MailTexts::company() : 'Insight BOS',
            'الرابط' => $link,
            'مدة_الرابط' => self::duration((int) config('auth.passwords.users.expire', 4320)),
        ], ['button' => ['label' => 'تعيين كلمة مرور جديدة', 'url' => $link]]);
        Outbox::toUser($user, $subject, $m, 'account.reset');
    }

    /** «3 أيام», «يوم واحد», «60 دقيقة». */
    private static function duration(int $minutes): string
    {
        if ($minutes < 1440) {
            return "{$minutes} دقيقة";
        }

        return MailTexts::count((int) round($minutes / 1440), ['يوم واحد', 'يومين', 'أيام', 'يوماً']);
    }
}
