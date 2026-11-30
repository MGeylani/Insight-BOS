<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\HrChecklist;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HrEmployeeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class]);
    }

    private function hr(array $extra = []): User
    {
        return $this->userWith(array_fill_keys(['hr.view', 'hr.create', 'hr.edit'], 'all') + $extra);
    }

    private function newEmployee(User $by, array $attrs = []): Employee
    {
        $this->actingAs($by)->post('/hr/employees', $attrs + [
            'name' => 'سارة المصممة', 'email' => 'sara'.uniqid().'@example.com', 'employment_type' => 'full_time',
            'job_title' => 'مصممة', 'hire_date' => '2026-12-01', 'can_login' => true, 'onboarding' => true,
            'skills' => ['تصميم', ' موشن ', 'تصميم'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Employee::latest('id')->first();
    }

    public function test_creating_an_employee_makes_an_account_without_permissions_and_an_onboarding_checklist(): void
    {
        $e = $this->newEmployee($this->hr());

        $this->assertSame('EMP-0001', $e->employee_no);
        $this->assertSame('onboarding', $e->status);
        $this->assertSame(['تصميم', 'موشن'], $e->skills);
        $this->assertTrue($e->user->is_active);
        $this->assertSame([], $e->user->permissionMap());
        $c = $e->checklists()->first();
        $this->assertSame('onboarding', $c->kind);
        $this->assertCount(count(config('hr.checklists.onboarding.items')), $c->items);
        $this->assertSame('2026-12-01', $c->items->first()->due_date->toDateString());
        $this->assertDatabaseHas('activity_log', ['action' => 'hr.employee_created', 'subject_type' => 'employee', 'subject_id' => $e->id]);
    }

    public function test_completing_the_onboarding_checklist_activates_the_employee(): void
    {
        $hr = $this->hr();
        $e = $this->newEmployee($hr);
        $items = $e->checklists()->first()->items;
        foreach ($items as $i) {
            $this->actingAs($hr)->post("/hr/checklist-items/{$i->id}/toggle", ['done' => true])->assertRedirect();
        }
        $this->assertSame('active', $e->fresh()->status);
        $this->assertNotNull(HrChecklist::first()->completed_at);

        $this->post("/hr/checklist-items/{$items->first()->id}/toggle", ['done' => false]);
        $this->assertNull(HrChecklist::first()->completed_at);
    }

    public function test_employee_and_manager_tick_only_their_items(): void
    {
        $hr = $this->hr();
        $manager = User::factory()->create();
        $e = $this->newEmployee($hr, ['manager_id' => $manager->id]);
        $items = $e->checklists()->first()->items;
        $mine = $items->firstWhere('owner', 'manager');
        $itItem = $items->firstWhere('owner', 'it');

        $this->actingAs($manager)->post("/hr/checklist-items/{$mine->id}/toggle", ['done' => true])->assertRedirect();
        $this->assertNotNull($mine->fresh()->done_at);
        $this->actingAs($manager)->post("/hr/checklist-items/{$itItem->id}/toggle", ['done' => true])->assertForbidden();
        $this->actingAs($e->user)->post("/hr/checklist-items/{$itItem->id}/toggle", ['done' => true])->assertForbidden();
    }

    public function test_salary_fields_need_view_salaries(): void
    {
        $plain = $this->hr();
        $e = $this->newEmployee($plain, ['base_salary' => 900, 'hourly_cost' => 12]);
        $this->assertNull($e->base_salary);
        $this->assertNull($e->fresh()->hourly_cost);

        $this->actingAs($plain)->get("/hr/employees/{$e->id}")->assertInertia(fn (Assert $p) => $p->where('employee.pay', null)->where('can.salary', false));

        $payroll = $this->hr(['hr.view_salaries' => 'all']);
        $this->actingAs($payroll)->put("/hr/employees/{$e->id}", [
            'name' => $e->user->name, 'email' => $e->user->email, 'employment_type' => 'freelancer',
            'pay_type' => 'hourly', 'base_salary' => 15, 'pay_currency' => 'USD', 'hourly_cost' => 15,
        ])->assertSessionHasNoErrors();
        $e->refresh();
        $this->assertSame('15.00', $e->base_salary);
        $this->assertSame('hourly', $e->pay_type);
        $this->assertSame('15.00', $e->hourly_cost);
        $log = \App\Models\ActivityLog::where('action', 'hr.employee_updated')->latest('id')->first();
        $this->assertSame('•••', $log->changes['base_salary']['to']);

        // Someone without the salary permission saving the form leaves pay untouched.
        $this->actingAs($plain)->put("/hr/employees/{$e->id}", [
            'name' => $e->user->name, 'email' => $e->user->email, 'employment_type' => 'freelancer', 'base_salary' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('15.00', $e->fresh()->base_salary);
    }

    public function test_scopes_own_assigned_and_all(): void
    {
        $hr = $this->hr();
        $lead = $this->userWith(['hr.view' => 'assigned']);
        $staff = $this->userWith(['hr.view' => 'own']);
        $report = $this->newEmployee($hr, ['manager_id' => $lead->id]);
        $other = $this->newEmployee($hr);
        $teamMate = $this->newEmployee($hr);
        $team = Team::create(['name' => 'فريق التصوير', 'leader_id' => $lead->id]);
        $team->members()->attach($teamMate->user_id);

        $this->actingAs($lead)->get('/hr/employees')->assertInertia(fn (Assert $p) => $p->component('hr/employees/Index')
            ->where('employees', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$report->id, $teamMate->id, Employee::where('user_id', $lead->id)->value('id')])->sort()->values()->all()));
        $this->actingAs($lead)->get("/hr/employees/{$other->id}")->assertForbidden();
        $this->actingAs($lead)->get("/hr/employees/{$report->id}")->assertOk();

        $this->actingAs($staff)->get("/hr/employees/{$report->id}")->assertForbidden();
        // Everyone opens their own record, even without hr.view.
        $nobody = User::factory()->create();
        $this->actingAs($nobody)->get('/hr/me')->assertRedirect();
        $mine = Employee::where('user_id', $nobody->id)->first();
        $this->assertNotNull($mine->employee_no);
        $this->actingAs($nobody)->get("/hr/employees/{$mine->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('files', null)->where('can.edit', false));
        $this->actingAs($nobody)->get('/hr/employees')->assertForbidden();
    }

    public function test_directory_lists_existing_users_and_skips_guests(): void
    {
        $u = User::factory()->create(['name' => 'موظف قديم']);
        $guest = User::factory()->create();
        $guest->forceFill(['is_guest' => true])->save();

        $this->actingAs($this->hr())->get('/hr/employees')->assertInertia(fn (Assert $p) => $p
            ->where('employees', fn ($rows) => collect($rows)->contains('name', 'موظف قديم') && ! collect($rows)->contains('email', $guest->email)));
        $this->assertNotNull(Employee::where('user_id', $u->id)->value('employee_no'));
        $this->assertFalse(Employee::where('user_id', $guest->id)->exists());
    }

    public function test_terminate_deactivates_login_and_reinstate_restores(): void
    {
        $hr = $this->hr();
        $e = $this->newEmployee($hr);
        $this->actingAs($hr)->post("/hr/employees/{$e->id}/terminate", ['end_date' => '2026-12-31', 'reason' => 'استقالة'])->assertSessionHasNoErrors();
        $e->refresh();
        // They work through their last day; the login stops the morning after it.
        $this->assertSame('offboarding', $e->status);
        $this->assertTrue($e->user->is_active);
        $this->assertSame(0, \App\Services\Hr\Employees::offboardDue());
        $this->travelTo('2027-01-01 00:20');
        $this->assertSame(1, \App\Services\Hr\Employees::offboardDue());
        $e->refresh();
        $this->assertSame('left', $e->status);
        $this->assertFalse($e->user->is_active);
        $this->actingAs($hr)->get('/hr/employees')->assertInertia(fn (Assert $p) => $p->where('employees', fn ($rows) => ! collect($rows)->contains('id', $e->id)));

        $this->actingAs($hr)->post("/hr/employees/{$e->id}/reinstate")->assertRedirect();
        $this->assertTrue($e->fresh()->user->is_active);

        $self = Employee::for($hr);
        $this->actingAs($hr)->post("/hr/employees/{$self->id}/terminate", ['end_date' => '2026-12-31', 'reason' => 'x'])->assertSessionHasErrors('end_date');

        $assigned = $this->userWith(['hr.view' => 'all', 'hr.edit' => 'assigned']);
        $this->actingAs($assigned)->post("/hr/employees/{$e->id}/terminate", ['end_date' => '2026-12-31', 'reason' => 'x'])->assertForbidden();
    }

    public function test_offboarding_checklist_and_manager_cannot_be_self(): void
    {
        $hr = $this->hr();
        $e = $this->newEmployee($hr, ['onboarding' => false]);
        $this->assertSame('active', $e->status);
        $this->actingAs($hr)->post("/hr/employees/{$e->id}/checklists", ['kind' => 'offboarding', 'date' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->assertSame('offboarding', $e->fresh()->status);
        $this->actingAs($hr)->post("/hr/employees/{$e->id}/checklists", ['kind' => 'offboarding'])->assertSessionHasErrors('kind');
        $c = $e->checklists()->first();
        $this->assertSame('2026-12-17', $c->items->first()->due_date->toDateString());

        $this->actingAs($hr)->post("/hr/checklists/{$c->id}/items", ['title' => 'استرداد مفتاح المكتب', 'owner' => 'hr'])->assertRedirect();
        $this->assertSame(7, $c->items()->count());
        $this->actingAs($hr)->delete("/hr/checklists/{$c->id}")->assertRedirect();
        $this->assertSame('active', $e->fresh()->status);

        $this->actingAs($hr)->put("/hr/employees/{$e->id}", [
            'name' => $e->user->name, 'email' => $e->user->email, 'employment_type' => 'full_time', 'manager_id' => $e->user_id,
        ])->assertSessionHasErrors('manager_id');
    }

    public function test_departments_and_teams(): void
    {
        $hr = $this->hr();
        $lead = User::factory()->create();
        $m1 = User::factory()->create();
        $this->actingAs($hr)->post('/hr/departments', ['name' => 'الإنتاج', 'head_id' => $lead->id])->assertSessionHasNoErrors();
        $d = Department::first();
        $e = $this->newEmployee($hr, ['department_id' => $d->id]);
        $this->actingAs($hr)->delete("/hr/departments/{$d->id}")->assertSessionHas('error');

        $this->actingAs($hr)->post('/hr/teams', ['name' => 'حساب ULFED', 'leader_id' => $lead->id, 'members' => [$m1->id, $lead->id]])->assertSessionHasNoErrors();
        $t = Team::first();
        $this->assertSame([$m1->id], $t->members()->pluck('users.id')->all());
        $this->assertEqualsCanonicalizing([$lead->id, $m1->id], $t->memberIds());

        // Department head with "assigned" scope sees the department's people.
        $lead->syncPermissions(['hr.view' => 'assigned']);
        $this->assertTrue($e->isVisibleTo($lead->fresh()));

        $this->actingAs($hr)->get('/hr/structure')->assertInertia(fn (Assert $p) => $p->component('hr/Structure')->where('departments.0.count', 1)->where('teams.0.members.0.id', $m1->id));
        $this->actingAs($hr)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('teams.0.members', [$lead->id, $m1->id]));

        $viewer = $this->userWith(['hr.view' => 'all', 'hr.edit' => 'assigned']);
        $this->actingAs($viewer)->post('/hr/teams', ['name' => 'x'])->assertForbidden();
    }
}
