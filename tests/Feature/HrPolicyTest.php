<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkLocation;
use App\Models\WorkSchedule;
use App\Services\Hr\Attendance;
use App\Services\Hr\Leaves;
use App\Services\Hr\Schedule;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HrPolicyTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, LeaveTypeSeeder::class]);
        $this->travelTo(Carbon::parse('2026-12-17 20:00')); // Thursday evening
        $this->hr = $this->userWith(['hr.view' => 'all', 'hr.edit' => 'all', 'hr.approve_leave' => 'all']);
    }

    private function work(User $u, string $in, string $out): void
    {
        AttendanceSession::create(['user_id' => $u->id, 'check_in_at' => $in, 'check_out_at' => $out]);
    }

    private function day(User $u, string $date): array
    {
        return Attendance::days(collect([$u]), Carbon::parse($date), Carbon::parse($date))[$u->id][$date];
    }

    public function test_company_schedule_is_the_default_and_changes_apply_from_their_date(): void
    {
        $u = User::factory()->create(); // no own days
        $this->assertSame([0, 1, 2, 3, 4], $u->workDays()); // Sunday–Thursday from the first schedule
        $this->assertFalse(Schedule::isWorkDay($u, '2026-12-18')); // Friday

        $this->actingAs($this->hr)->post('/hr/schedules', ['effective_from' => '2026-12-13', 'work_days' => [0, 1, 2, 3, 4, 6], 'start_time' => '10:00', 'end_time' => '18:00', 'grace_minutes' => 0])->assertSessionHasNoErrors();
        $this->assertTrue(Schedule::isWorkDay($u, '2026-12-19')); // Saturday from 13 Dec
        $this->assertFalse(Schedule::isWorkDay($u, '2026-12-12')); // the old week before it

        // 09:30 was fine under the old 09:00 + 15 grace? No: late 30. Under the new 10:00 schedule it is early.
        $this->work($u, '2026-12-10 09:30', '2026-12-10 17:00');
        $this->work($u, '2026-12-14 09:30', '2026-12-14 18:00');
        $this->assertSame(30, $this->day($u, '2026-12-10')['late_minutes']);
        $this->assertSame(0, $this->day($u, '2026-12-14')['late_minutes']);

        // Own days on the profile override the company week.
        $e = Employee::for($u);
        $this->put("/hr/employees/{$e->id}", ['name' => $u->name, 'email' => $u->email, 'employment_type' => 'part_time', 'own_days' => true, 'work_days' => [1, 3], 'capacity_hours' => 4])->assertSessionHasNoErrors();
        $this->assertSame([1, 3], $u->fresh()->workDays());
        $this->put("/hr/employees/{$e->id}", ['name' => $u->name, 'email' => $u->email, 'employment_type' => 'full_time', 'own_days' => false])->assertSessionHasNoErrors();
        $this->assertNull($u->fresh()->work_days);

        $this->delete('/hr/schedules/'.WorkSchedule::whereDate('effective_from', '2026-12-13')->value('id'))->assertRedirect();
        $this->delete('/hr/schedules/'.WorkSchedule::first()->id)->assertSessionHasErrors('schedule');
    }

    public function test_holidays_are_not_absences_nor_leave_days(): void
    {
        $u = User::factory()->create();
        $this->actingAs($this->hr)->post('/hr/holidays', ['name' => 'عطلة رسمية', 'starts_on' => '2026-12-15', 'ends_on' => '2026-12-16'])->assertSessionHasNoErrors();
        $d = $this->day($u, '2026-12-15');
        $this->assertFalse($d['work_day']);
        $this->assertFalse($d['absent']);
        $this->assertSame('عطلة رسمية', $d['holiday']);
        // Sun 13 → Thu 17 is 5 working days, minus the 2-day holiday.
        $this->assertSame(3, Leaves::workingDays($u, Carbon::parse('2026-12-13'), Carbon::parse('2026-12-17')));
        $this->delete('/hr/holidays/'.Holiday::first()->id)->assertRedirect();
        $this->assertSame(5, Leaves::workingDays($u, Carbon::parse('2026-12-13'), Carbon::parse('2026-12-17')));
    }

    public function test_late_compensation_and_early_leave_are_switchable(): void
    {
        $u = User::factory()->create();
        $this->work($u, '2026-12-14 10:00', '2026-12-14 18:00'); // an hour late, stayed an hour more
        $this->work($u, '2026-12-15 10:00', '2026-12-15 16:30'); // late and left early
        $this->assertTrue($this->day($u, '2026-12-14')['late']);
        $this->assertSame(60, $this->day($u, '2026-12-14')['late_minutes']);
        $this->assertSame(30, $this->day($u, '2026-12-15')['early_minutes']);

        $this->actingAs($this->hr)->put('/hr/policy', ['late_compensation' => true])->assertSessionHasNoErrors();
        $d = $this->day($u, '2026-12-14');
        $this->assertFalse($d['late']);
        $this->assertTrue($d['compensated']);
        $this->assertTrue($this->day($u, '2026-12-15')['late']); // 6.5 hours is not a full day
    }

    public function test_monthly_non_cumulative_allowance_and_hourly_permission(): void
    {
        $monthly = LeaveType::create(['name' => 'يوم شهري', 'kind' => 'vacation', 'period' => 'monthly', 'unit' => 'day', 'days_per_year' => 1, 'color' => '#0082F6']);
        $perm = LeaveType::where('name', 'إذن / تأخير')->first();
        $this->assertSame('hour', $perm->unit);
        $u = User::factory()->create();

        $this->actingAs($u)->post('/self/leave', ['leave_type_id' => $monthly->id, 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-21'])->assertSessionHasNoErrors();
        $this->post('/self/leave', ['leave_type_id' => $monthly->id, 'starts_on' => '2026-12-22', 'ends_on' => '2026-12-22'])->assertSessionHasErrors('leave_type_id');
        $this->post('/self/leave', ['leave_type_id' => $monthly->id, 'starts_on' => '2026-12-31', 'ends_on' => '2027-01-03'])->assertSessionHasErrors('ends_on');
        // January has its own single day; December's is not carried over.
        $this->post('/self/leave', ['leave_type_id' => $monthly->id, 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-04'])->assertSessionHasNoErrors();
        $jan = collect(Leaves::balances($u, Carbon::parse('2027-01-10')))->firstWhere('type_id', $monthly->id);
        $this->assertSame(0.0, (float) $jan['remaining']);
        $this->assertSame('2027-01', $jan['window']);

        // Permission: 4 hours a month in hours.
        $this->post('/self/leave', ['leave_type_id' => $perm->id, 'starts_on' => '2026-12-14', 'start_time' => '09:00', 'end_time' => '11:00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/self/leave', ['leave_type_id' => $perm->id, 'starts_on' => '2026-12-14', 'start_time' => '10:00', 'end_time' => '10:30'])->assertSessionHasErrors('starts_on'); // overlaps
        $this->post('/self/leave', ['leave_type_id' => $perm->id, 'starts_on' => '2026-12-15', 'start_time' => '14:00', 'end_time' => '17:00'])->assertSessionHasErrors('leave_type_id'); // 3h > 2h left
        $this->post('/self/leave', ['leave_type_id' => $perm->id, 'starts_on' => '2026-12-18', 'start_time' => '09:00', 'end_time' => '10:00'])->assertSessionHasErrors('starts_on'); // Friday
        $r = LeaveRequest::where('leave_type_id', $perm->id)->first();
        $this->assertSame(120, $r->minutes);
        $this->actingAs($this->hr)->post("/hr/leaves/{$r->id}/approve")->assertRedirect();
        $this->assertSame(0, \App\Models\TimeOff::where('leave_request_id', $r->id)->count()); // hours do not remove a day of capacity
        $bal = collect(Leaves::balances($u, Carbon::parse('2026-12-17')))->firstWhere('type_id', $perm->id);
        $this->assertEquals(2, $bal['used']);
        $this->assertEquals(2, $bal['remaining']);
        $this->assertNotNull($this->day($u, '2026-12-14')['permission']);
    }

    public function test_lateness_is_deducted_only_when_switched_on(): void
    {
        $perm = LeaveType::where('name', 'إذن / تأخير')->first();
        $u = User::factory()->create();
        $this->work($u, '2026-12-14 10:30', '2026-12-14 17:00'); // 90 minutes late
        $bal = fn () => collect(Leaves::balances($u, Carbon::parse('2026-12-17')))->firstWhere('type_id', $perm->id);
        $this->assertEquals(4, $bal()['remaining']);

        Setting::put('hr.deduct_lateness', true);
        $this->assertEquals(1.5, $bal()['late']);
        $this->assertEquals(2.5, $bal()['remaining']);

        Setting::put('hr.late_compensation', true);
        $this->work($u, '2026-12-15 10:00', '2026-12-15 18:00'); // compensated: not deducted
        $this->assertEquals(1.5, $bal()['late']);
    }

    public function test_location_is_matched_with_work_places_and_can_be_required(): void
    {
        $u = User::factory()->create();
        WorkLocation::create(['name' => 'المكتب', 'lat' => 41.0082, 'lng' => 28.9784, 'radius_m' => 300]);
        WorkLocation::create(['name' => 'منزل سارة', 'user_id' => $u->id, 'lat' => 36.2021, 'lng' => 37.1343, 'radius_m' => 500]);

        $this->actingAs($u)->post('/attendance/check-in', ['lat' => 36.2030, 'lng' => 37.1350, 'accuracy' => 20])->assertSessionHasNoErrors();
        $s = AttendanceSession::first();
        $this->assertSame('منزل سارة', $s->in_place);
        $this->assertTrue($s->in_place_ok);
        $this->assertSame(20, $s->in_accuracy);
        $this->assertNotNull($s->in_ip);

        $this->post('/attendance/check-out', ['lat' => 40.9, 'lng' => 29.2])->assertSessionHasNoErrors(); // ~20 km from the office
        $s->refresh();
        $this->assertSame('المكتب', $s->out_place);
        $this->assertFalse($s->out_place_ok);
        $this->assertGreaterThan(10000, $s->out_distance_m);

        $this->actingAs($this->hr)->get("/hr/attendance?user={$u->id}&date=2026-12-17")->assertInertia(fn (Assert $p) => $p
            ->where('focus.days.0.sessions.0.out_geo.ok', false)->where('report', fn ($r) => collect($r)->firstWhere('id', $u->id)['off_place'] === 1));

        // Required: a check-in without location is refused (but anywhere is allowed).
        $this->put('/hr/policy', ['require_location' => true])->assertSessionHasNoErrors();
        $this->actingAs($u)->post('/attendance/check-in')->assertSessionHasErrors('attendance');
        $this->post('/attendance/check-in', ['lat' => 51.5, 'lng' => -0.12])->assertSessionHasNoErrors();

        // HR saves where a session was recorded as the person's place.
        $last = AttendanceSession::latest('id')->first();
        $this->actingAs($this->hr)->post("/hr/attendance/{$last->id}/place", ['which' => 'in', 'name' => 'لندن', 'radius_m' => 1000])->assertSessionHasNoErrors();
        $this->assertSame(1, WorkLocation::where('user_id', $u->id)->where('name', 'لندن')->count());
        $this->post('/hr/locations', ['name' => 'استوديو', 'lat' => 41.01, 'lng' => 28.98, 'radius_m' => 200])->assertSessionHasNoErrors();
        $this->actingAs($u)->post('/hr/locations', ['name' => 'x', 'lat' => 1, 'lng' => 1, 'radius_m' => 100])->assertForbidden();
    }

    public function test_privacy_notice_editable_and_acknowledged(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->get('/privacy')->assertInertia(fn (Assert $p) => $p->component('self/Privacy')->where('acked_at', null)
            ->where('text', fn ($t) => str_contains($t, 'عنوان IP')));
        $this->post('/privacy/ack')->assertRedirect();
        $this->assertNotNull($u->fresh()->privacy_ack_at);

        $this->actingAs($this->hr)->put('/hr/privacy', ['text' => 'نص مخصص', 'reset_acks' => true])->assertSessionHasNoErrors();
        $this->assertNull($u->fresh()->privacy_ack_at);
        $this->actingAs($u)->get('/privacy')->assertInertia(fn (Assert $p) => $p->where('text', 'نص مخصص'));
        $this->actingAs($this->hr)->put('/hr/privacy', ['text' => ''])->assertSessionHasNoErrors();
        $this->actingAs($u)->get('/privacy')->assertInertia(fn (Assert $p) => $p->where('text', fn ($t) => str_contains($t, 'Insight Media')));

        $this->actingAs($u)->get('/hr/settings')->assertForbidden();
        $this->actingAs($this->hr)->get('/hr/settings')->assertInertia(fn (Assert $p) => $p->component('hr/Settings')->has('schedules', 1)->where('policy.late_compensation', false));
    }
}
