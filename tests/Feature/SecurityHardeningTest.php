<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    // ── TOTP ─────────────────────────────────────────────────────────────

    public function test_totp_matches_rfc_6238_vectors(): void
    {
        // RFC 6238 appendix B, SHA1 seed "12345678901234567890" (last 6 of the 8 digits).
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('287082', Totp::code($secret, Totp::step(59)));
        $this->assertSame('081804', Totp::code($secret, Totp::step(1111111109)));
        $this->assertSame('050471', Totp::code($secret, Totp::step(1111111111)));
        $this->assertSame('005924', Totp::code($secret, Totp::step(1234567890)));
        $this->assertSame('279037', Totp::code($secret, Totp::step(2000000000)));
        $this->assertSame('12345678901234567890', Totp::base32Decode($secret));
    }

    public function test_totp_window_and_replay(): void
    {
        $secret = Totp::newSecret();
        $now = 1_800_000_000;
        $step = Totp::step($now);
        $this->assertSame($step, Totp::verify($secret, Totp::code($secret, $step), null, $now));
        $this->assertSame($step - 1, Totp::verify($secret, Totp::code($secret, $step - 1), null, $now), 'previous step still counts');
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step - 2), null, $now), 'two steps old is refused');
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step), $step, $now), 'a used step is refused');
        $this->assertNull(Totp::verify($secret, '12345', null, $now));
        $this->assertStringContainsString('otpauth://totp/', Totp::uri($secret, 'a@b.c', 'Insight Media BOS'));
        $this->assertStringContainsString('<svg', Totp::qrSvg(Totp::uri($secret, 'a@b.c', 'X')));
    }

    // ── Setup from «حسابي» ──────────────────────────────────────────────

    public function test_set_up_confirm_and_sign_in_with_a_code(): void
    {
        $user = User::factory()->create(['email' => 'mo@insight.test']);

        $this->actingAs($user)->post('/profile/two-factor', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->actingAs($user)->post('/profile/two-factor', ['current_password' => 'password'])->assertRedirect();
        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertFalse(TwoFactor::enabled($user), 'not active before a code is confirmed');
        $this->actingAs($user)->get('/profile')->assertInertia(fn ($p) => $p->where('twoFactor.enabled', false)->has('twoFactor.pending.qr'));

        $this->actingAs($user)->post('/profile/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $res = $this->actingAs($user)->post('/profile/two-factor/confirm', ['code' => Totp::code($user->two_factor_secret, Totp::step())]);
        $res->assertSessionHas('recovery_codes', fn ($codes) => count($codes) === 8);
        $user->refresh();
        $this->assertTrue(TwoFactor::enabled($user));
        $this->assertDatabaseMissing('users', ['id' => $user->id, 'two_factor_secret' => $user->two_factor_secret]); // stored encrypted

        // Sign in: password, then the code page.
        auth()->logout();
        $this->post('/login', ['email' => 'mo@insight.test', 'password' => 'password'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->get('/two-factor-challenge')->assertOk()->assertInertia(fn ($p) => $p->component('auth/TwoFactorChallenge'));
        $this->post('/two-factor-challenge', ['code' => '111111'])->assertSessionHasErrors('code');
        $this->assertGuest();

        // The code already used at confirmation is refused (same step); the next step works.
        $this->travel(31)->seconds();
        $this->post('/two-factor-challenge', ['code' => Totp::code($user->fresh()->two_factor_secret, Totp::step())])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('activity_log', ['action' => 'auth.login', 'description' => 'تسجيل دخول (بخطوتين)']);
    }

    public function test_recovery_code_works_once(): void
    {
        $user = $this->withTwoFactor(User::factory()->create(['email' => 'r@insight.test']));
        $codes = $user->two_factor_recovery_codes;

        $this->post('/login', ['email' => 'r@insight.test', 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => strtolower($codes[0])])->assertRedirect('/dashboard');
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);

        auth()->logout();
        $this->post('/login', ['email' => 'r@insight.test', 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_challenge_expires_and_needs_the_password_step(): void
    {
        $this->get('/two-factor-challenge')->assertRedirect('/login');
        $user = $this->withTwoFactor(User::factory()->create(['email' => 'e@insight.test']));
        $this->post('/login', ['email' => 'e@insight.test', 'password' => 'password']);
        $this->travel(11)->minutes();
        $this->post('/two-factor-challenge', ['code' => Totp::code($user->two_factor_secret, Totp::step())])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_wrong_codes_are_limited(): void
    {
        $this->freezeTime(); // the message counts the seconds left: without this it reads 59 when a second ticks over mid-test
        $user = $this->withTwoFactor(User::factory()->create(['email' => 'l@insight.test']));
        $this->post('/login', ['email' => 'l@insight.test', 'password' => 'password']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/two-factor-challenge', ['code' => '000000']);
        }
        $this->post('/two-factor-challenge', ['code' => Totp::code($user->two_factor_secret, Totp::step() + 1)])
            ->assertSessionHasErrors(['code' => 'محاولات كثيرة. حاول بعد 60 ثانية.']);
        $this->assertGuest();
    }

    // ── Required for managers ───────────────────────────────────────────

    public function test_managers_must_set_it_up_before_anything_else(): void
    {
        Setting::put('security.two_factor_managers', true);
        $admin = $this->admin();
        $accountant = $this->userWith(['finance.view' => 'all', 'finance.edit' => 'all']);
        $designer = $this->userWith(['tasks.view' => 'own']);

        $this->assertTrue(TwoFactor::required($admin));
        $this->assertTrue(TwoFactor::required($accountant));
        $this->assertFalse(TwoFactor::required($designer));

        $this->actingAs($accountant)->get('/finance/invoices')->assertRedirect('/profile');
        $this->actingAs($accountant)->get('/profile')->assertOk()->assertInertia(fn ($p) => $p->where('twoFactor.required', true));
        $this->actingAs($admin)->get('/admin/users')->assertRedirect('/profile');
        $this->actingAs($designer)->get('/dashboard')->assertOk();

        // Once set up, everything opens again; and it cannot be switched off while required.
        $this->withTwoFactor($accountant);
        $this->actingAs($accountant)->get('/finance/invoices')->assertOk();
        $this->actingAs($accountant)->delete('/profile/two-factor', ['current_password' => 'password'])->assertSessionHas('error');
        $this->assertTrue(TwoFactor::enabled($accountant->fresh()));

        // The switch in settings turns the requirement off.
        Setting::put('security.two_factor_managers', false);
        $this->actingAs($admin)->get('/admin/users')->assertOk();
    }

    public function test_settings_switch_and_admin_reset(): void
    {
        $admin = $this->withTwoFactor($this->admin());
        $this->actingAs($admin)->put('/settings/security', ['two_factor_managers' => false])->assertSessionHas('success');
        $this->assertFalse(TwoFactor::enforced());
        $this->actingAs($admin)->get('/settings/company')->assertInertia(fn ($p) => $p->where('security.two_factor_managers', false));

        $lost = $this->withTwoFactor(User::factory()->create());
        $this->actingAs($this->userWith(['users.view' => 'all']))->post("/admin/users/{$lost->id}/two-factor/reset")->assertForbidden();
        $this->actingAs($admin)->post("/admin/users/{$lost->id}/two-factor/reset")->assertSessionHas('success');
        $this->assertFalse(TwoFactor::enabled($lost->fresh()));
        $this->assertDatabaseHas('activity_log', ['action' => 'auth.two_factor_disabled', 'subject_id' => $lost->id]);

        // A user manager cannot reset the system admin's.
        $manager = $this->withTwoFactor($this->userWith(['users.manage' => 'all']));
        $this->actingAs($manager)->post("/admin/users/{$admin->id}/two-factor/reset")->assertForbidden();
    }

    public function test_optional_for_others_and_never_for_portal_accounts(): void
    {
        $user = $this->withTwoFactor(User::factory()->create());
        $this->actingAs($user)->delete('/profile/two-factor', ['current_password' => 'password'])->assertSessionHas('success');
        $this->assertFalse(TwoFactor::enabled($user->fresh()));

        $portal = User::factory()->create();
        $portal->forceFill(['is_guest' => true])->save();
        $this->actingAs($portal)->get('/profile')->assertInertia(fn ($p) => $p->where('twoFactor', null));
        $this->actingAs($portal)->post('/profile/two-factor', ['current_password' => 'password'])->assertForbidden();
    }

    // ── Sign-in limits ──────────────────────────────────────────────────

    public function test_failed_logins_are_limited_per_email_and_ip(): void
    {
        $this->freezeTime(); // as above: the message counts the seconds left
        $user = User::factory()->create(['email' => 'x@insight.test']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'X@insight.test', 'password' => 'nope'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => 'x@insight.test', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'محاولات كثيرة. حاول بعد 60 ثانية.']);
        $this->assertGuest();

        // Another address is not blocked by these failures.
        $this->post('/login', ['email' => 'x@insight.test', 'password' => 'password'], ['REMOTE_ADDR' => '10.0.0.9'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->postJson('/logout');
    }

    public function test_failed_logins_from_many_addresses_are_limited_per_email(): void
    {
        User::factory()->create(['email' => 'y@insight.test']);
        for ($i = 0; $i < 20; $i++) {
            $this->post('/login', ['email' => 'y@insight.test', 'password' => 'nope'], ['REMOTE_ADDR' => "10.1.0.$i"]);
        }
        $this->post('/login', ['email' => 'y@insight.test', 'password' => 'password'], ['REMOTE_ADDR' => '10.2.0.1'])
            ->assertSessionHasErrors(['email' => 'محاولات كثيرة. حاول بعد 15 دقيقة.']);
        $this->assertGuest();
        $this->assertTrue(RateLimiter::tooManyAttempts('login-email:y@insight.test', 20));

        // JSON callers get 429.
        $this->postJson('/login', ['email' => 'y@insight.test', 'password' => 'password'])->assertStatus(429);
    }

    public function test_inactive_account_and_success_clear(): void
    {
        User::factory()->inactive()->create(['email' => 'off@insight.test']);
        $this->post('/login', ['email' => 'off@insight.test', 'password' => 'password'])->assertSessionHasErrors(['email' => 'تم إيقاف هذا الحساب. راجع مدير النظام.']);
        $this->assertGuest();

        User::factory()->create(['email' => 'ok@insight.test']);
        $this->post('/login', ['email' => 'ok@insight.test', 'password' => 'nope']);
        $this->post('/login', ['email' => 'ok@insight.test', 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertSame(0, RateLimiter::attempts('login:ok@insight.test|127.0.0.1'));
    }

    public function test_remember_me_lasts_thirty_days(): void
    {
        User::factory()->create(['email' => 'rm@insight.test']);
        $res = $this->post('/login', ['email' => 'rm@insight.test', 'password' => 'password', 'remember' => true]);
        $cookie = collect($res->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $cookie->getExpiresTime(), 120);
    }

    private function withTwoFactor(User $user): User
    {
        TwoFactor::begin($user);
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['AAAAA-BBBBB', 'CCCCC-DDDDD', 'EEEEE-FFFFF', 'GGGGG-HHHHH', 'JJJJJ-KKKKK', 'MMMMM-NNNNN', 'PPPPP-QQQQQ', 'RRRRR-SSSSS']])->save();

        return $user->fresh();
    }
}
