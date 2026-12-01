<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('profile/Edit', [
            'user' => $user->only('name', 'email', 'phone'),
            // «التحقق بخطوتين» (not for guests and portal accounts).
            'twoFactor' => $user->is_guest ? null : [
                'enabled' => \App\Services\Auth\TwoFactor::enabled($user),
                'required' => \App\Services\Auth\TwoFactor::required($user),
                'since' => $user->two_factor_confirmed_at?->toDateString(),
                'recovery_left' => \App\Services\Auth\TwoFactor::recoveryLeft($user),
                'pending' => \App\Services\Auth\TwoFactor::pending($user),
            ],
            // Portal accounts get their client emails only; no notification preferences.
            'notify' => $user->isPortal() ? null : [
                'prefs' => \App\Services\Mail\NotificationPrefs::of($user),
                'allowed' => \App\Services\Mail\NotificationPrefs::allowed($user),
                'manager' => \App\Services\Mail\MailSettings::isManager($user),
                'enabled' => \App\Services\Mail\MailSettings::automation()['enabled'],
                'groups' => \App\Services\Mail\NotificationPrefs::groups(),
                'channels' => config('notify.channels'),
                'digest_at' => config('notify.digest_at'),
                'live' => \App\Services\Mail\MailSettings::live(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);
        $request->user()->update($data);

        return back()->with('success', 'تم حفظ بياناتك.');
    }

    /** Where each notification group reaches this person: in-app only, email now, or the daily digest. */
    public function notifications(Request $request): RedirectResponse
    {
        abort_if($request->user()->isPortal(), 403);
        $data = $request->validate([
            'prefs' => ['required', 'array'],
            'prefs.*' => ['string', \Illuminate\Validation\Rule::in(array_keys(config('notify.channels')))],
        ]);
        \App\Services\Mail\NotificationPrefs::save($request->user(), $data['prefs']);

        return back()->with('success', 'حُفظت تفضيلات الإشعار.');
    }

    /** The folded/open sidebar is remembered on the account. */
    public function sidebar(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate(['collapsed' => ['required', 'boolean']]);
        $request->user()->forceFill(['sidebar_collapsed' => $data['collapsed']])->saveQuietly();

        return response()->json(['collapsed' => (bool) $data['collapsed']]);
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $request->user()->update(['password' => $data['password']]);
        ActivityLogger::log('auth.password_changed', $request->user(), 'تغيير كلمة المرور');

        return back()->with('success', 'تم تغيير كلمة المرور.');
    }
}
