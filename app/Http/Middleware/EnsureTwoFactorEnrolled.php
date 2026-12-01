<?php

namespace App\Http\Middleware;

use App\Services\Auth\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Someone for whom two-step sign-in is required (TwoFactor::required) and who has not set it up yet
 * reaches only «حسابي» (to set it up) and logout until they do.
 */
class EnsureTwoFactorEnrolled
{
    private const ALLOWED = ['logout', 'profile.edit', 'profile.password', 'profile.sidebar', 'two-factor.begin', 'two-factor.confirm'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || TwoFactor::enabled($user) || in_array($request->route()?->getName(), self::ALLOWED, true) || ! TwoFactor::required($user)) {
            return $next($request);
        }
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, 'فعّل التحقق بخطوتين من «حسابي» أولاً.');
        }

        return redirect()->route('profile.edit')->with('error', 'لحماية حسابك وبيانات الشركة، فعّل التحقق بخطوتين قبل المتابعة.');
    }
}
