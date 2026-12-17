<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\Auth\TwoFactor;
use App\Services\Hr\Employees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** User administration: nobody manages an account that holds more than they do, gives more than they hold, or sets their own permissions. */
class UserAdminLimitsTest extends TestCase
{
    use RefreshDatabase;

    /** Someone given user administration, plus the day-to-day permissions they hold themselves. */
    private function manager(array $extra = []): User
    {
        return $this->userWith($extra + ['users.view' => 'all', 'users.manage' => 'all', 'crm.view' => 'all', 'tasks.view' => 'assigned']);
    }

    private function form(User $u, array $over = []): array
    {
        return $over + ['name' => $u->name, 'email' => $u->email, 'is_active' => true, 'permissions' => $u->permissionMap()];
    }

    public function test_the_system_admin_account_is_managed_by_a_system_admin_only(): void
    {
        $admin = $this->admin();
        $manager = $this->manager();
        $hash = $admin->password;

        $this->actingAs($manager)->get("/admin/users/{$admin->id}/edit")->assertForbidden();
        $this->actingAs($manager)->put("/admin/users/{$admin->id}", $this->form($admin, ['email' => 'taken@example.com', 'password' => 'Another12345', 'password_confirmation' => 'Another12345']))->assertForbidden();
        $this->actingAs($manager)->post("/admin/users/{$admin->id}/toggle")->assertForbidden();
        $this->actingAs($manager)->post("/admin/users/{$admin->id}/invite")->assertForbidden();
        $this->actingAs($manager)->post("/admin/users/{$admin->id}/two-factor/reset")->assertForbidden();

        $admin->refresh();
        $this->assertTrue($admin->is_active);
        $this->assertSame($hash, $admin->password);
        $this->assertNotSame('taken@example.com', $admin->email);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $admin->email]);

        // The list shows the manager which accounts are theirs to manage.
        $this->actingAs($manager)->get('/admin/users')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('users.data', fn ($rows) => collect($rows)->firstWhere('id', $admin->id)['can_manage'] === false
                && collect($rows)->firstWhere('id', $manager->id)['can_manage'] === true));

        // Another system admin still can.
        $second = $this->admin();
        $this->actingAs($second)->get("/admin/users/{$admin->id}/edit")->assertOk()->assertInertia(fn (Assert $p) => $p->where('grantable', null));
        $this->actingAs($second)->put("/admin/users/{$admin->id}", $this->form($admin, ['name' => 'المدير العام']))->assertRedirect('/admin/users');
        $this->assertSame('المدير العام', $admin->fresh()->name);
    }

    public function test_nobody_gives_a_permission_they_do_not_hold(): void
    {
        $manager = $this->manager();
        $new = ['name' => 'ليلى', 'email' => 'layla@example.com', 'password' => 'Secret12345', 'password_confirmation' => 'Secret12345', 'is_active' => true];

        // A permission the manager lacks, and one they hold in a narrower scope.
        $this->actingAs($manager)->post('/admin/users', $new + ['permissions' => ['finance.view' => 'own']])->assertSessionHasErrors('permissions');
        $this->actingAs($manager)->post('/admin/users', $new + ['permissions' => ['tasks.view' => 'all']])->assertSessionHasErrors('permissions');
        $this->assertDatabaseMissing('users', ['email' => 'layla@example.com']);

        // What they hold, in their scope or a narrower one.
        $this->actingAs($manager)->post('/admin/users', $new + ['permissions' => ['crm.view' => 'own', 'tasks.view' => 'assigned']])->assertRedirect('/admin/users');
        $layla = User::where('email', 'layla@example.com')->firstOrFail();
        $this->assertEquals(['crm.view' => 'own', 'tasks.view' => 'assigned'], $layla->permissionMap());

        // The same on an existing account: nothing changes when the request is refused.
        $this->actingAs($manager)->put("/admin/users/{$layla->id}", $this->form($layla, ['permissions' => ['crm.view' => 'all', 'settings.manage' => 'all']]))->assertSessionHasErrors('permissions');
        $this->assertEquals(['crm.view' => 'own', 'tasks.view' => 'assigned'], $layla->fresh()->permissionMap());
        $this->actingAs($manager)->put("/admin/users/{$layla->id}", $this->form($layla, ['permissions' => ['crm.view' => 'all']]))->assertRedirect('/admin/users');
        $this->assertEquals(['crm.view' => 'all'], $layla->fresh()->permissionMap());

        // The form tells the page what this manager may give.
        $this->actingAs($manager)->get('/admin/users/create')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('grantable', fn ($g) => collect($g)->all() == $manager->permissionMap()
                && $g['crm.view'] === 'all' && $g['tasks.view'] === 'assigned' && ! isset($g['finance.view'])));

        // A system admin gives anything.
        $this->actingAs($this->admin())->put("/admin/users/{$layla->id}", $this->form($layla, ['permissions' => ['finance.view' => 'all', 'settings.manage' => 'all']]))->assertRedirect('/admin/users');
        $this->assertTrue($layla->fresh()->hasPermission('settings.manage'));
    }

    public function test_nobody_sets_their_own_permissions(): void
    {
        $manager = $this->manager();
        $mine = $manager->permissionMap();

        $this->actingAs($manager)->put("/admin/users/{$manager->id}", $this->form($manager, ['permissions' => $mine + ['finance.view' => 'all']]))->assertSessionHasErrors('permissions');
        // Not even to something they could give to someone else, or to less.
        $this->actingAs($manager)->put("/admin/users/{$manager->id}", $this->form($manager, ['permissions' => ['tasks.view' => 'own'] + $mine]))->assertSessionHasErrors('permissions');
        $this->assertEquals($mine, $manager->fresh()->permissionMap());

        // Their own name is theirs to correct; the permissions go back as they were.
        $this->actingAs($manager)->get("/admin/users/{$manager->id}/edit")->assertOk()->assertInertia(fn (Assert $p) => $p->where('ownAccount', true));
        $this->actingAs($manager)->put("/admin/users/{$manager->id}", $this->form($manager, ['name' => 'اسم مصحَّح']))->assertRedirect('/admin/users');
        $this->assertSame('اسم مصحَّح', $manager->fresh()->name);
        $this->assertEquals($mine, $manager->fresh()->permissionMap());
    }

    public function test_an_account_holding_more_is_out_of_reach(): void
    {
        $manager = $this->manager();
        $accountant = $this->userWith(['finance.view' => 'all', 'finance.edit' => 'all']);
        TwoFactor::begin($accountant);
        $accountant->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['AAAAA-BBBBB']])->save();
        $accountant = $accountant->fresh();
        $hash = $accountant->password;

        $this->actingAs($manager)->get("/admin/users/{$accountant->id}/edit")->assertForbidden();
        $this->actingAs($manager)->put("/admin/users/{$accountant->id}", $this->form($accountant, ['password' => 'Another12345', 'password_confirmation' => 'Another12345', 'permissions' => []]))->assertForbidden();
        $this->actingAs($manager)->post("/admin/users/{$accountant->id}/invite")->assertForbidden();
        $this->actingAs($manager)->post("/admin/users/{$accountant->id}/toggle")->assertForbidden();
        $this->actingAs($manager)->post("/admin/users/{$accountant->id}/two-factor/reset")->assertForbidden();

        $accountant->refresh();
        $this->assertSame($hash, $accountant->password);
        $this->assertTrue($accountant->is_active);
        $this->assertTrue(TwoFactor::enabled($accountant));
        $this->assertTrue($accountant->hasPermission('finance.edit'));

        // Someone who holds nothing beyond the manager is theirs to manage in full.
        $junior = $this->userWith(['crm.view' => 'own']);
        $this->actingAs($manager)->get("/admin/users/{$junior->id}/edit")->assertOk()->assertInertia(fn (Assert $p) => $p->where('ownAccount', false));
        $this->actingAs($manager)->post("/admin/users/{$junior->id}/invite")->assertSessionHas('link');
        $this->actingAs($manager)->post("/admin/users/{$junior->id}/toggle")->assertSessionHas('success');
        $this->assertFalse($junior->fresh()->is_active);
    }

    public function test_the_sign_in_address_in_the_hr_file_follows_the_same_rule(): void
    {
        $hr = $this->userWith(['hr.view' => 'all', 'hr.edit' => 'all']);
        $file = fn (User $u) => Employee::create(['user_id' => $u->id, 'status' => 'active', 'employment_type' => 'full_time']);
        $account = fn (User $u, string $email) => ['name' => $u->name, 'email' => $email, 'phone' => $u->phone];

        // A new colleague who holds nothing yet: HR corrects the address.
        $fresh = User::factory()->create();
        Employees::update($file($fresh), $account($fresh, 'corrected@example.com'), [], $hr, false);
        $this->assertSame('corrected@example.com', $fresh->fresh()->email);

        // The system admin, and anyone holding more than the HR editor: not from here.
        foreach ([$this->admin(), $this->userWith(['finance.edit' => 'all'])] as $u) {
            $employee = $file($u);
            try {
                Employees::update($employee, $account($u, 'mine@example.com'), [], $hr, false);
                $this->fail('The sign-in address was changed.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('email', $e->errors());
            }
            $this->assertNotSame('mine@example.com', $u->fresh()->email);
            // The rest of the file still saves when the address is left as it is.
            Employees::update($employee, ['name' => 'اسم جديد', 'email' => strtoupper($u->email), 'phone' => null], [], $hr, false);
            $this->assertSame('اسم جديد', $u->fresh()->name);
        }

        // A system admin changes any address.
        $boss = $this->admin();
        $target = $this->userWith(['finance.edit' => 'all']);
        Employees::update($file($target), $account($target, 'moved@example.com'), [], $boss, false);
        $this->assertSame('moved@example.com', $target->fresh()->email);
    }
}
