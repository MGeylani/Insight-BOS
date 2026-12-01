<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Auth\LoginThrottle;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    /** How long the password step stays good while the person types the code. */
    private const CHALLENGE_MINUTES = 10;

    /** «تذكرني» keeps the browser signed in (and past the code step) for 30 days, not Laravel's default of years. */
    public const REMEMBER_MINUTES = 30 * 24 * 60;

    public function create(Request $request): Response
    {
        return Inertia::render('auth/Login', ['status' => $request->session()->get('status')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        LoginThrottle::ensureCanTry($data['email'], $request->ip());

        $provider = Auth::guard('web')->getProvider();
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! $provider->validateCredentials($user, ['password' => $data['password']])) {
            LoginThrottle::failed($data['email'], $request->ip());
            throw ValidationException::withMessages(['email' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.']);
        }
        // As Auth::attempt() would: a password hashed with old settings is re-hashed now.
        $provider->rehashPasswordIfRequired($user, ['password' => $data['password']]);

        LoginThrottle::succeeded($data['email'], $request->ip());

        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'تم إيقاف هذا الحساب. راجع مدير النظام.']);
        }

        // Two-step sign-in: the password is right; the code comes next, on its own page.
        if (TwoFactor::enabled($user)) {
            $request->session()->put('login.two_factor', [
                'id' => $user->id, 'remember' => (bool) ($data['remember'] ?? false), 'until' => now()->addMinutes(self::CHALLENGE_MINUTES)->timestamp,
            ]);

            return redirect()->route('two-factor.challenge');
        }

        return $this->signIn($request, $user, (bool) ($data['remember'] ?? false));
    }

    public function challenge(Request $request): Response|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return redirect()->route('login');
        }

        return Inertia::render('auth/TwoFactorChallenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'انتهت مهلة إدخال الرمز. سجّل الدخول من جديد.']);
        }

        LoginThrottle::ensureCanTryCode($user->id);
        if (! TwoFactor::check($user, $data['code'])) {
            LoginThrottle::failedCode($user->id);
            ActivityLogger::log('auth.two_factor_failed', $user, 'رمز تحقق خاطئ عند الدخول');
            throw ValidationException::withMessages(['code' => 'الرمز غير صحيح.']);
        }
        LoginThrottle::clearCode($user->id);
        $remember = (bool) $request->session()->pull('login.two_factor')['remember'];

        return $this->signIn($request, $user, $remember);
    }

    public function destroy(Request $request): RedirectResponse
    {
        ActivityLogger::log('auth.logout', $request->user(), 'تسجيل خروج');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function signIn(Request $request, User $user, bool $remember): RedirectResponse
    {
        $guard = Auth::guard('web');
        $guard->setRememberDuration(self::REMEMBER_MINUTES);
        $guard->login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        ActivityLogger::log('auth.login', $user, TwoFactor::enabled($user) ? 'تسجيل دخول (بخطوتين)' : 'تسجيل دخول');

        return redirect()->intended(route('dashboard'));
    }

    private function pendingUser(Request $request): ?User
    {
        $p = $request->session()->get('login.two_factor');
        if (! $p || $p['until'] < now()->timestamp) {
            $request->session()->forget('login.two_factor');

            return null;
        }
        $user = User::find($p['id']);

        return $user && $user->is_active && TwoFactor::enabled($user) ? $user : null;
    }
}
