<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** «حسابي ← التحقق بخطوتين»: set up, confirm, new recovery codes, turn off; and the admin's reset for a lost phone. */
class TwoFactorController extends Controller
{
    public function begin(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->is_guest, 403);
        $request->validate(['current_password' => ['required', 'current_password']]);
        TwoFactor::begin($user);

        return back();
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:16']]);
        $codes = TwoFactor::confirm($request->user(), $data['code']);

        return back()->with('success', 'تم تفعيل التحقق بخطوتين.')->with('recovery_codes', $codes);
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        abort_unless(TwoFactor::enabled($request->user()), 403);

        return back()->with('success', 'رموز استرداد جديدة؛ القديمة لم تعد تعمل.')->with('recovery_codes', TwoFactor::regenerateRecoveryCodes($request->user()));
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate(['current_password' => ['required', 'current_password']]);
        if (TwoFactor::required($user)) {
            return back()->with('error', 'التحقق بخطوتين إلزامي لحسابك ولا يمكن إيقافه.');
        }
        TwoFactor::disable($user);

        return back()->with('success', 'أُوقف التحقق بخطوتين.');
    }

    /** A lost phone: the admin clears it, and the person sets it up again at their next sign-in. */
    public function reset(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is_super_admin && ! $request->user()->is_super_admin, 403);
        TwoFactor::disable($user, $request->user());

        return back()->with('success', "أُعيد ضبط التحقق بخطوتين لـ {$user->name}.");
    }

    /** «الإعدادات ← بيانات الشركة ← الأمان». */
    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['two_factor_managers' => ['required', 'boolean']]);
        Setting::put('security.two_factor_managers', (bool) $data['two_factor_managers']);
        ActivityLogger::log('settings.security', null, $data['two_factor_managers'] ? 'إلزام المدراء بالتحقق بخطوتين' : 'إلغاء إلزام المدراء بالتحقق بخطوتين');

        return back()->with('success', 'تم حفظ إعداد الأمان.');
    }
}
