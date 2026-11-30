<?php

namespace App\Services\Mail;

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
        $days = (int) round(config('auth.passwords.users.expire', 4320) / 1440);
        $by = $by?->name;
        [$subject, $title, $lines, $button] = match ($kind) {
            'portal' => [
                'دعوة إلى بوابة عملاء Insight Media',
                'أهلاً بك في بوابة العملاء',
                [($by ? "دعاك {$by} من Insight Media" : 'فتحت لك Insight Media حساباً').' في بوابة العملاء'.($place ? " لـ {$place}" : '').'.',
                    'من البوابة تتابع تقدّم مشاريعك، وتراجع التسليمات وتعتمدها أو تطلب تعديلها، وترى فواتيرك وكشف حسابك، وترسل طلبات جديدة.',
                    'اسم الدخول هو بريدك هذا. اضغط الزر لتعيين كلمة المرور.'],
                'تعيين كلمة المرور والدخول',
            ],
            'guest' => [
                'دعوة للعمل معنا على Insight BOS',
                'دعوة للتعاون',
                [($by ? "دعاك {$by} من Insight Media" : 'دعتك Insight Media').' للعمل على'.($place ? " «{$place}»" : ' مهام مشتركة').' في نظام Insight BOS.',
                    'اسم الدخول هو بريدك هذا. اضغط الزر لتعيين كلمة المرور.'],
                'تعيين كلمة المرور',
            ],
            default => [
                'حسابك في Insight BOS',
                'أهلاً بك في فريق Insight Media',
                ['أُنشئ لك حساب في Insight BOS، نظام إدارة أعمال الوكالة.', 'اسم الدخول هو بريدك هذا. اضغط الزر لتعيين كلمة المرور.'],
                'تعيين كلمة المرور',
            ],
        };
        $mail = Outbox::toUser($user, $subject, [
            'title' => $title,
            'greeting' => "مرحباً {$user->name}،",
            'lines' => $lines,
            'button' => ['label' => $button, 'url' => $link],
            'after' => ["الرابط صالح {$days} أيام ولمرة واحدة. إن انتهت صلاحيته فاطلب رابطاً جديداً من صفحة الدخول ← «نسيت كلمة المرور»."],
        ], "account.invite_$kind");
        if ($mail) {
            ActivityLogger::log('mail.invite_sent', $user, "إرسال رابط تعيين كلمة المرور بالبريد إلى {$user->email}");
        }

        return ['link' => $link, 'mail' => $mail];
    }

    /** «Forgot password» (User::sendPasswordResetNotification). */
    public static function reset(User $user, string $token): void
    {
        $link = url(route('password.reset', ['token' => $token, 'email' => $user->email], false));
        $minutes = (int) config('auth.passwords.users.expire', 4320);
        Outbox::toUser($user, 'إعادة تعيين كلمة المرور', [
            'title' => 'إعادة تعيين كلمة المرور',
            'greeting' => "مرحباً {$user->name}،",
            'lines' => ['وصلنا طلب لإعادة تعيين كلمة مرور حسابك في '.($user->isPortal() ? 'بوابة عملاء Insight Media' : 'Insight BOS').'.'],
            'button' => ['label' => 'تعيين كلمة مرور جديدة', 'url' => $link],
            'after' => ['الرابط صالح '.($minutes >= 1440 ? round($minutes / 1440).' أيام' : "$minutes دقيقة").'. إن لم تطلب ذلك فتجاهل الرسالة؛ كلمة مرورك لم تتغير.'],
        ], 'account.reset');
    }
}
