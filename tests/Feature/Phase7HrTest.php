<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PerformanceReview;
use App\Models\ReviewTemplate;
use App\Models\Subscription;
use App\Models\SubscriptionRenewal;
use App\Models\User;
use App\Models\Vendor;
use App\Models\WorkSchedule;
use App\Services\Hr\Attendance;
use App\Services\Hr\Leaves;
use App\Services\Hr\Reviews;
use App\Services\Hr\Schedule;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Phase 7, step 3: contractors, hourly leave, dated personal days, offboarding, review forms, subscription renewals. */
class Phase7HrTest extends TestCase
{
    use RefreshDatabase;

    private LeaveType $annual;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, LeaveTypeSeeder::class]);
        $this->annual = LeaveType::where('name', 'إجازة سنوية')->first();
        WorkSchedule::create(['effective_from' => '2026-01-01', 'work_days' => [0, 1, 2, 3, 4], 'start_time' => '09:00', 'end_time' => '17:00', 'grace_minutes' => 15]);
        Schedule::flush();
        $this->travelTo(Carbon::parse('2026-12-07 10:00')); // Monday
    }

    private function hr(array $extra = []): User
    {
        return $this->userWith(array_fill_keys(['hr.view', 'hr.create', 'hr.edit', 'hr.approve_leave', 'hr.view_salaries'], 'all') + $extra);
    }

    public function test_contractor_works_on_tasks_without_attendance_or_leave(): void
    {
        $hr = $this->hr();
        $vendor = Vendor::create(['name' => 'مصوّر مستقل']);
        $this->actingAs($hr)->post('/hr/employees', [
            'name' => 'خالد المصور', 'email' => 'khaled@example.com', 'employment_type' => 'freelancer', 'vendor_id' => $vendor->id, 'can_login' => true, 'onboarding' => false,
        ])->assertSessionHasNoErrors();
        $e = Employee::latest('id')->first();
        $this->assertSame($vendor->id, $e->vendor_id);
        $c = $e->user;
        $c->syncPermissions(['tasks.view' => 'assigned', 'tasks.track_time' => 'own']);
        $this->assertTrue($c->isContractor());
        $staff = $this->userWith(['tasks.view' => 'own']);

        // Logs in, sees his work; no attendance button, pages or check-in.
        $this->actingAs($c)->get('/my-work')->assertOk()->assertInertia(fn (Assert $p) => $p->where('attendance', null)->where('auth.user.is_contractor', true));
        $this->get('/self/attendance')->assertRedirect('/my-work');
        $this->get('/self/leave')->assertRedirect('/my-work');
        $this->post('/attendance/check-in')->assertSessionHasErrors('attendance');
        $this->post('/self/leave', ['leave_type_id' => $this->annual->id, 'starts_on' => '2026-12-08', 'ends_on' => '2026-12-08'])->assertSessionHasErrors('leave_type_id');
        $this->actingAs($staff)->get('/my-work')->assertInertia(fn (Assert $p) => $p->where('attendance.open', null));

        // Out of the attendance board and the leave lists; no lateness or absence in his review.
        $this->actingAs($hr)->get('/hr/attendance')->assertOk()->assertInertia(fn (Assert $p) => $p->where('board', fn ($b) => ! collect($b)->contains('id', $c->id)));
        $this->get('/hr/leaves')->assertInertia(fn (Assert $p) => $p->where('people', fn ($b) => ! collect($b)->contains('id', $c->id)));
        $this->assertNull(Reviews::metrics($c, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'))['late_days']);
        $this->get("/hr/employees/{$e->id}")->assertInertia(fn (Assert $p) => $p->where('employee.user.contractor', true)->where('employee.user.vendor.id', $vendor->id));

        // Back on the payroll: the vendor link goes.
        $this->put("/hr/employees/{$e->id}", ['name' => $c->name, 'email' => $c->email, 'employment_type' => 'full_time'])->assertSessionHasNoErrors();
        $this->assertNull($e->fresh()->vendor_id);
    }

    public function test_hourly_leave_excuses_the_time_it_covers(): void
    {
        $permit = LeaveType::where('unit', 'hour')->first();
        $day = function (User $u, string $in, string $out) {
            \App\Models\AttendanceSession::create(['user_id' => $u->id, 'check_in_at' => "2026-12-08 $in", 'check_out_at' => "2026-12-08 $out"]);

            return Attendance::days(collect([$u]), Carbon::parse('2026-12-08'), Carbon::parse('2026-12-08'))[$u->id]['2026-12-08'];
        };
        $request = function (User $u, string $from, string $to) use ($permit) {
            $r = Leaves::request($u, ['leave_type_id' => $permit->id, 'starts_on' => '2026-12-08', 'start_time' => $from, 'end_time' => $to], $u);
            $r->update(['status' => 'approved']);

            return $r;
        };

        // Two hours at the start of the day: arriving inside them is not late; the rest of the day still counts.
        $a = User::factory()->create();
        $r = $request($a, '09:00', '11:00');
        $this->assertSame(120, $r->minutes);
        $this->assertFalse((bool) $r->half_day);
        $d = $day($a, '11:00', '16:00');
        $this->assertSame(0, $d['late_minutes']);
        $this->assertSame(60, $d['early_minutes']);

        // Arriving after the permission ends: only the minutes past it are late.
        $b = User::factory()->create();
        $request($b, '09:00', '10:00');
        $d = $day($b, '10:40', '17:00');
        $this->assertSame(40, $d['late_minutes']);

        // Hours at the end of the day excuse leaving early, not arriving late.
        $c = User::factory()->create();
        $request($c, '15:00', '17:00');
        $d = $day($c, '10:00', '15:00');
        $this->assertSame(60, $d['late_minutes']);
        $this->assertSame(0, $d['early_minutes']);

        // A day-unit type takes whole days only, whatever the form sends.
        $e = User::factory()->create();
        $whole = Leaves::request($e, ['leave_type_id' => $this->annual->id, 'starts_on' => '2026-12-09', 'ends_on' => '2026-12-09', 'half_day' => true, 'half_part' => 'end'], $e);
        $this->assertSame(1.0, $whole->days);
        $this->assertFalse((bool) $whole->half_day);
    }

    public function test_personal_working_days_are_dated(): void
    {
        $hr = $this->hr();
        $this->actingAs($hr)->post('/hr/employees', ['name' => 'منى', 'email' => 'mona@example.com', 'employment_type' => 'part_time', 'can_login' => true, 'onboarding' => false])->assertSessionHasNoErrors();
        $e = Employee::latest('id')->first();
        $u = $e->user;
        $base = ['name' => $u->name, 'email' => $u->email, 'employment_type' => 'part_time'];
        $this->assertTrue(Schedule::isWorkDay($u, '2026-12-10')); // Thursday, company day

        // From 14 Dec she works Sunday to Tuesday only; earlier days keep the company's schedule.
        $this->put("/hr/employees/{$e->id}", $base + ['own_days' => true, 'work_days' => [0, 1, 2], 'work_days_from' => '2026-12-14'])->assertSessionHasNoErrors();
        $u->refresh();
        $this->assertTrue(Schedule::isWorkDay($u, '2026-12-10'));
        $this->assertFalse(Schedule::isWorkDay($u, '2026-12-17'));
        $this->assertNull($u->work_days); // not in force yet today

        // Back to the company's days from January.
        $this->put("/hr/employees/{$e->id}", $base + ['own_days' => false, 'work_days_from' => '2027-01-01'])->assertSessionHasNoErrors();
        $this->assertFalse(Schedule::isWorkDay($u->fresh(), '2026-12-24'));
        $this->assertTrue(Schedule::isWorkDay($u->fresh(), '2027-01-07'));
        $this->get("/hr/employees/{$e->id}")->assertInertia(fn (Assert $p) => $p->has('employee.user.day_schedules', 2));

        $this->travelTo(Carbon::parse('2026-12-15 10:00'));
        $this->put("/hr/employees/{$e->id}", $base + ['capacity_hours' => 6])->assertSessionHasNoErrors(); // days untouched
        $this->assertFalse(Schedule::isWorkDay($u->fresh(), '2026-12-17'));
    }

    public function test_review_forms_are_copied_into_the_cycle_per_department_or_person(): void
    {
        $hr = $this->hr();
        $design = Department::create(['name' => 'التصميم']);
        $designer = User::factory()->create();
        Employee::for($designer)->update(['department_id' => $design->id]);
        $writer = User::factory()->create();
        Employee::for($writer);
        $lead = User::factory()->create();
        Employee::for($lead);

        $mk = function (string $name, array $items) use ($hr) {
            $this->actingAs($hr)->post('/hr/review-templates', ['name' => $name, 'items' => $items])->assertSessionHasNoErrors();

            return ReviewTemplate::where('name', $name)->firstOrFail();
        };
        $general = $mk('عام', [['title' => 'الالتزام بالمواعيد', 'weight' => 2], ['title' => 'التعاون', 'weight' => 1], ['title' => '']]);
        $designForm = $mk('المصممون', [['title' => 'جودة التصاميم', 'target' => 'أقل من جولتي تعديل', 'weight' => 3]]);
        $leadForm = $mk('القادة', [['title' => 'إدارة الفريق', 'weight' => 5]]);
        $this->assertCount(2, $general->items);
        $this->post('/hr/review-templates', ['name' => 'فارغ', 'items' => [['title' => '']]])->assertSessionHasErrors('items');
        $this->actingAs($designer)->post('/hr/review-templates', ['name' => 'x', 'items' => [['title' => 'y']]])->assertForbidden();

        $this->actingAs($hr)->post('/hr/review-cycles', [
            'name' => 'تقييم 2026', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'template_id' => $general->id,
            'department_templates' => [$design->id => $designForm->id], 'user_templates' => [$lead->id => $leadForm->id],
        ])->assertSessionHasNoErrors();
        $goals = fn (User $u) => PerformanceReview::where('user_id', $u->id)->firstOrFail()->goals()->orderBy('sort')->get();
        $this->assertSame(['الالتزام بالمواعيد', 'التعاون'], $goals($writer)->pluck('title')->all());
        $this->assertSame(['جودة التصاميم'], $goals($designer)->pluck('title')->all());
        $this->assertSame(3, $goals($designer)[0]->weight);
        $this->assertSame(['إدارة الفريق'], $goals($lead)->pluck('title')->all());

        // The copy is the review's own: changing or deleting the form leaves it alone.
        $this->put("/hr/review-templates/{$designForm->id}", ['name' => 'المصممون', 'items' => [['title' => 'شيء آخر']]])->assertSessionHasNoErrors();
        $this->delete("/hr/review-templates/{$general->id}")->assertSessionHasNoErrors();
        $this->assertSame(['جودة التصاميم'], $goals($designer)->pluck('title')->all());
        $this->assertSame(2, $goals($writer)->count());
        $this->get('/hr/reviews')->assertInertia(fn (Assert $p) => $p->has('templates', 2)->has('departments', 1));
    }

    public function test_subscription_renewals_are_logged_and_the_last_one_can_be_removed(): void
    {
        $team = $this->userWith(['assets.view' => 'all', 'assets.edit' => 'all', 'assets.create' => 'all']);
        $s = Subscription::create(['name' => 'Adobe CC', 'category' => 'software', 'cost' => 600, 'currency' => 'USD', 'cycle' => 'yearly', 'renews_on' => '2026-12-20', 'status' => 'active']);

        $this->actingAs($team)->post("/assets/subscriptions/{$s->id}/renew", ['cost' => 660, 'note' => 'ارتفع السعر'])->assertSessionHasNoErrors();
        $this->assertSame('2027-12-20', $s->fresh()->renews_on->toDateString());
        $this->post("/assets/subscriptions/{$s->id}/renew", ['period_end' => '2028-06-20', 'cost' => 300])->assertSessionHasNoErrors();
        $this->post("/assets/subscriptions/{$s->id}/renew", ['period_end' => '2028-01-01'])->assertSessionHasErrors('period_end');
        $this->assertSame('2028-06-20', $s->fresh()->renews_on->toDateString());
        $this->get('/assets/subscriptions')->assertInertia(fn (Assert $p) => $p->has('rows.0.renewals', 2)->where('rows.0.renewals.0.cost', 300)
            ->where('rows.0.renewals.1.from', '2026-12-20')->where('rows.0.renewals.1.cost', 660));

        // Only the latest goes; the date returns to what it was.
        [$first, $second] = SubscriptionRenewal::orderBy('id')->get()->all();
        $this->delete("/assets/subscription-renewals/{$first->id}")->assertSessionHasErrors('renewal');
        $this->delete("/assets/subscription-renewals/{$second->id}")->assertSessionHasNoErrors();
        $this->assertSame('2027-12-20', $s->fresh()->renews_on->toDateString());
        $this->delete("/assets/subscription-renewals/{$first->id}")->assertSessionHasNoErrors();
        $this->assertSame('2026-12-20', $s->fresh()->renews_on->toDateString());
        $this->assertSame(0, SubscriptionRenewal::count());
    }
}
