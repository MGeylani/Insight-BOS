<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\WorkSchedule;
use App\Services\Hr\Schedule;
use App\Services\Portal\Deliverables;
use App\Services\Tasks\TaskLists;
use App\Services\Tasks\Tasks;
use App\Services\Tasks\Timesheets;
use App\Services\Tasks\TimeTracking;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Phase 7, step 1: the small fixes agreed after the review. */
class Phase7FixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, TaskSeeder::class]);
        WorkSchedule::create(['effective_from' => '2026-01-01', 'work_days' => [0, 1, 2, 3, 4], 'start_time' => '09:00', 'end_time' => '17:00', 'grace_minutes' => 15]);
        Schedule::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_week_start_is_a_setting(): void
    {
        $this->assertSame('2026-12-06', Schedule::weekStart('2026-12-09')->toDateString()); // Sunday by default
        $this->assertSame('2026-12-10', Schedule::lastWorkDayOfWeek('2026-12-09')->toDateString()); // Thursday

        $hr = $this->userWith(['hr.view' => 'all', 'hr.edit' => 'all']);
        $this->actingAs($hr)->put('/hr/policy', ['week_start' => 6])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-05', Schedule::weekStart('2026-12-09')->toDateString());
        $this->assertSame('2026-12-05', Timesheets::weekStart('2026-12-09')->toDateString());
        $this->actingAs($hr)->get('/hr/settings')->assertInertia(fn (Assert $p) => $p->where('policy.week_start', 6));
    }

    public function test_admin_week_is_approved_on_submit_and_people_are_told_who_approves(): void
    {
        Carbon::setTestNow('2026-12-09 10:00');
        $admin = $this->admin();
        $this->actingAs($admin)->post('/time-entries', ['date' => '2026-12-07', 'minutes' => 60])->assertSessionHasNoErrors();
        $this->post('/timesheets/submit', ['week' => '2026-12-07'])->assertSessionHasNoErrors();
        $this->assertSame('approved', Timesheet::where('user_id', $admin->id)->first()->status);

        // Nobody but the admin can approve: the employee sees the admin's name.
        $emp = $this->userWith(['tasks.view' => 'own', 'tasks.track_time' => 'own']);
        $this->actingAs($emp)->get('/my-work/time')->assertInertia(fn (Assert $p) => $p->where('approvers', [$admin->name]));
        $admin->forceFill(['is_active' => false])->save();
        $this->actingAs($emp)->get('/my-work/time')->assertInertia(fn (Assert $p) => $p->where('approvers', []));
        $this->post('/time-entries', ['date' => '2026-12-07', 'minutes' => 30])->assertSessionHasNoErrors();
        $this->post('/timesheets/submit', ['week' => '2026-12-07'])->assertSessionHas('error');
    }

    public function test_reminder_to_send_the_week_on_its_last_working_day(): void
    {
        $emp = $this->userWith(['tasks.view' => 'own', 'tasks.track_time' => 'own']);
        $idle = $this->userWith(['tasks.view' => 'own', 'tasks.track_time' => 'own']); // logged nothing this week: reminded too
        $sent = $this->userWith(['tasks.view' => 'own', 'tasks.track_time' => 'own']);
        $noTime = $this->userWith(['tasks.view' => 'own']); // does not record time
        Carbon::setTestNow('2026-12-08 10:00');
        TimeTracking::add($emp, null, ['date' => '2026-12-07', 'minutes' => 60]);
        TimeTracking::add($sent, null, ['date' => '2026-12-07', 'minutes' => 60]);
        Timesheets::submit($sent, '2026-12-07');

        $this->assertSame(0, Timesheets::remindToSubmit()); // Tuesday
        Carbon::setTestNow('2026-12-10 16:00'); // Thursday: last working day
        $this->assertSame(2, Timesheets::remindToSubmit());
        $this->assertSame(0, Timesheets::remindToSubmit()); // once
        $this->assertSame('timesheet.remind', $emp->notifications()->latest()->first()->data['kind']);
        $this->assertSame('timesheet.remind', $idle->notifications()->latest()->first()->data['kind']);
        $this->assertSame(0, $sent->notifications()->count());
        $this->assertSame(0, $noTime->notifications()->count());
    }

    public function test_internal_costs_need_their_own_permission(): void
    {
        $emp = $this->userWith(['tasks.view' => 'own', 'tasks.track_time' => 'own']);
        Employee::for($emp)->update(['hourly_cost' => 20]);
        $project = Project::factory()->create();
        $list = TaskLists::create($project->client, $project, ['name' => 'قائمة'], null, false);
        $task = Tasks::create($list, ['title' => 'تصميم'], $emp);
        TimeTracking::add($emp, $task, ['date' => today()->toDateString(), 'minutes' => 90]);

        // A project manager with the budget: agreed value and hours, no cost, no profit.
        $pm = $this->userWith(['projects.view' => 'all', 'projects.manage_budget' => 'all', 'finance.view' => 'all', 'hr.view_salaries' => 'all', 'tasks.view' => 'all', 'tasks.track_time' => 'all']);
        $this->actingAs($pm)->get("/projects/{$project->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('project.time.minutes', 90)->where('project.time.cost', null)->where('profit', null)->where('can.see_budget', true)->where('can.see_costs', false));
        $this->get("/my-work/time?user={$emp->id}")->assertInertia(fn (Assert $p) => $p->where('seeCost', false)->where('entries.0.cost', null));
        $this->get('/finance/reports?type=profit')->assertInertia(fn (Assert $p) => $p->where('params.type', 'pnl')->where('seeCosts', false)->where('report.totals.labor.total', null));

        $boss = $this->userWith(['projects.view' => 'all', 'projects.manage_budget' => 'all', 'finance.view' => 'all', 'finance.view_costs' => 'all', 'tasks.view' => 'all', 'tasks.track_time' => 'all']);
        $this->actingAs($boss)->get("/projects/{$project->id}")->assertInertia(fn (Assert $p) => $p->where('project.time.cost', 30)->where('profit.labor', 30));
        $this->get("/my-work/time?user={$emp->id}")->assertInertia(fn (Assert $p) => $p->where('seeCost', true)->where('entries.0.cost', 30));
        $this->get('/finance/reports?type=profit')->assertInertia(fn (Assert $p) => $p->where('params.type', 'profit'));
    }

    public function test_moving_a_due_date_asks_and_a_list_can_switch_it_off(): void
    {
        $u = $this->userWith(['tasks.view' => 'all', 'tasks.create' => 'all', 'tasks.edit' => 'all']);
        $this->actingAs($u);
        $list = TaskLists::create(Client::factory()->create(), null, ['name' => 'المعرض'], null, false);
        $a = Tasks::create($list, ['title' => 'أ', 'due_date' => '2026-12-10'], $u);
        $b = Tasks::create($list, ['title' => 'ب', 'due_date' => '2026-12-12'], $u);
        $this->post("/tasks/{$b->id}/dependencies", ['other_id' => $a->id, 'type' => 'waiting']);

        // "No": this task only.
        $this->patch("/tasks/{$a->id}", ['due_date' => '2026-12-11', 'shift_dependents' => false])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-11', $a->fresh()->due_at->toDateString());
        $this->assertSame('2026-12-12', $b->fresh()->due_at->toDateString());

        // The list switches the automatic move off: no question, nothing moves.
        $this->put("/tasks/lists/{$list->id}", ['auto_shift' => false])->assertSessionHasNoErrors();
        $this->patch("/tasks/{$a->id}", ['due_date' => '2026-12-14'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-12', $b->fresh()->due_at->toDateString());
        $this->get("/tasks?list={$list->id}")->assertInertia(fn (Assert $p) => $p->where('location.auto_shift', false));
    }

    public function test_timer_stops_at_check_out_and_after_hours(): void
    {
        $u = $this->userWith(['tasks.view' => 'own', 'tasks.track_time' => 'own']);
        Carbon::setTestNow('2026-12-09 10:00'); // Wednesday
        $this->actingAs($u)->post('/attendance/check-in')->assertSessionHasNoErrors();
        TimeTracking::start($u, null);
        Carbon::setTestNow('2026-12-09 12:30');
        $this->post('/attendance/check-out')->assertSessionHasNoErrors();
        $e = TimeEntry::where('user_id', $u->id)->first();
        $this->assertSame(150, $e->minutes);
        $this->assertSame('timer.auto_stopped', $u->notifications()->latest()->first()->data['kind']);

        // Not checked in: the timer ends at the end of the working day, whenever the scheduler notices.
        $other = $this->userWith(['tasks.view' => 'own', 'tasks.track_time' => 'own']);
        Carbon::setTestNow('2026-12-09 15:00');
        TimeTracking::start($other, null);
        Carbon::setTestNow('2026-12-09 16:50');
        $this->assertSame(0, TimeTracking::stopAfterHours());
        // Still at work (checked in): left alone.
        $late = $this->userWith(['tasks.view' => 'own', 'tasks.track_time' => 'own']);
        AttendanceSession::create(['user_id' => $late->id, 'check_in_at' => '2026-12-09 09:00']);
        TimeTracking::start($late, null);
        Carbon::setTestNow('2026-12-09 18:20');
        $this->assertSame(1, TimeTracking::stopAfterHours());
        $entry = TimeEntry::where('user_id', $other->id)->first();
        $this->assertSame('17:00', $entry->ended_at->format('H:i'));
        $this->assertSame(120, $entry->minutes);
        $this->assertNull(TimeEntry::where('user_id', $late->id)->first()->ended_at);
    }

    public function test_public_form_rate_limit_and_default_revision_rounds(): void
    {
        $u = $this->userWith(['tasks.view' => 'all', 'tasks.create' => 'all', 'tasks.edit' => 'all', 'projects.view' => 'all', 'projects.edit' => 'all']);
        $list = TaskLists::create(Client::factory()->create(), null, ['name' => 'طلبات'], null, false);
        $form = \App\Models\IntakeForm::create(['task_list_id' => $list->id, 'name' => 'طلب', 'token' => 'tok-'.uniqid(), 'is_public' => true, 'is_active' => true, 'fields' => [], 'created_by' => $u->id]);
        foreach ([1, 2, 3] as $i) {
            $this->post("/forms/{$form->token}", ['answers' => ['title' => "طلب $i"]])->assertStatus(302);
        }
        $this->post("/forms/{$form->token}", ['answers' => ['title' => 'رابع']])->assertStatus(429);

        // No contract says how many rounds: three.
        $d = Deliverables::create(Project::factory()->create(), ['title' => 'شعار'], $u);
        $this->assertSame(3, $d->revisions_allowed);
    }

    public function test_sidebar_state_follows_the_account_and_settings_entry(): void
    {
        $u = $this->userWith(['settings.exchange_rates' => 'all']);
        $this->actingAs($u)->postJson('/profile/sidebar', ['collapsed' => true])->assertOk()->assertJson(['collapsed' => true]);
        $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('auth.user.sidebar_collapsed', true)->where('auth.user.is_contractor', false));
        $this->get('/settings')->assertRedirect('/settings/currencies');
        $this->actingAs($this->userWith([]))->get('/settings')->assertForbidden();
        $this->actingAs($this->admin())->get('/settings')->assertRedirect('/admin/users');
    }
}
