<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\TimeOff;
use App\Models\User;
use App\Models\WorkLog;
use App\Services\Hr\Attendance;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HrAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private LeaveType $annual;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, LeaveTypeSeeder::class]);
        $this->annual = LeaveType::where('name', 'إجازة سنوية')->first();
        // Monday 7 Dec 2026, 10:00. Staff here work Sunday–Thursday.
        $this->travelTo(Carbon::parse('2026-12-07 10:00'));
    }

    private function staff(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['work_days' => [0, 1, 2, 3, 4]]);
    }

    public function test_check_in_and_out_with_server_clock(): void
    {
        $u = $this->staff();
        $this->actingAs($u)->post('/attendance/check-in')->assertSessionHasNoErrors();
        $this->post('/attendance/check-in')->assertSessionHasErrors('attendance');
        $this->travel(90)->minutes();
        $this->get('/self/attendance')->assertInertia(fn (Assert $p) => $p->component('self/Attendance')->where('today_minutes', 90)->whereNot('open', null));
        $this->post('/attendance/check-out')->assertSessionHasNoErrors();
        $this->post('/attendance/check-out')->assertSessionHasErrors('attendance');
        $s = AttendanceSession::first();
        $this->assertSame(90, $s->minutes());
        $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('attendance.open', null)->where('attendance.today_minutes', 90));
    }

    public function test_office_network_restriction(): void
    {
        Setting::put('hr.office_ips', ['10.0.0.5']);
        $u = $this->staff();
        $this->actingAs($u)->post('/attendance/check-in', [], ['REMOTE_ADDR' => '8.8.8.8'])->assertSessionHasErrors('attendance');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->post('/attendance/check-in')->assertSessionHasNoErrors();
        $this->assertSame('10.0.0.5', AttendanceSession::first()->in_ip);
    }

    public function test_sessions_left_open_close_at_daily_hours(): void
    {
        $u = $this->staff(['capacity_hours' => 6]);
        AttendanceSession::create(['user_id' => $u->id, 'check_in_at' => '2026-12-06 20:00:00']);
        AttendanceSession::create(['user_id' => $u->id, 'check_in_at' => '2026-12-03 09:00:00']);
        $this->artisan('hr:attendance-close')->assertSuccessful();
        $sessions = AttendanceSession::orderBy('check_in_at')->get();
        $this->assertSame('2026-12-03 15:00', $sessions[0]->check_out_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-06 23:59', $sessions[1]->check_out_at->format('Y-m-d H:i'));
        $this->assertTrue($sessions[1]->auto_closed);
    }

    public function test_days_flag_late_absent_leave_and_weekends(): void
    {
        $u = $this->staff();
        AttendanceSession::create(['user_id' => $u->id, 'check_in_at' => '2026-12-01 09:10:00', 'check_out_at' => '2026-12-01 17:10:00']);
        AttendanceSession::create(['user_id' => $u->id, 'check_in_at' => '2026-12-02 09:40:00', 'check_out_at' => '2026-12-02 12:00:00']);
        AttendanceSession::create(['user_id' => $u->id, 'check_in_at' => '2026-12-02 13:00:00', 'check_out_at' => '2026-12-02 17:00:00']);
        LeaveRequest::create(['user_id' => $u->id, 'leave_type_id' => $this->annual->id, 'starts_on' => '2026-12-03', 'ends_on' => '2026-12-03', 'days' => 1, 'status' => 'approved']);

        $days = Attendance::days(collect([$u]), Carbon::parse('2026-12-01'), Carbon::parse('2026-12-06'))[$u->id];
        $this->assertFalse($days['2026-12-01']['late']); // within the 15-minute grace
        $this->assertTrue($days['2026-12-02']['late']);
        $this->assertSame(380, $days['2026-12-02']['minutes']);
        $this->assertNotNull($days['2026-12-03']['leave']);
        $this->assertFalse($days['2026-12-03']['absent']);
        $this->assertFalse($days['2026-12-04']['work_day']); // Friday
        $this->assertFalse($days['2026-12-04']['absent']);
        $this->assertTrue($days['2026-12-06']['absent']); // Sunday, no record
        $t = Attendance::totals($days);
        $this->assertSame(['present' => 2, 'minutes' => 860, 'late' => 1, 'late_minutes' => 40, 'early_minutes' => 0, 'leave' => 1, 'absent' => 1],
            array_intersect_key($t, array_flip(['present', 'minutes', 'late', 'late_minutes', 'early_minutes', 'leave', 'absent'])));
    }

    public function test_hr_corrects_sessions_within_scope(): void
    {
        $hr = $this->userWith(['hr.view' => 'all', 'hr.edit' => 'all']);
        $u = $this->staff();
        $this->actingAs($hr)->post('/hr/attendance', ['user_id' => $u->id, 'check_in_at' => '2026-12-06T09:00', 'check_out_at' => '2026-12-06T08:00'])->assertSessionHasErrors('check_out_at');
        $this->post('/hr/attendance', ['user_id' => $u->id, 'check_in_at' => '2026-12-06T09:00', 'check_out_at' => '2026-12-06T17:00', 'note' => 'نسي التسجيل'])->assertSessionHasNoErrors();
        $s = AttendanceSession::first();
        $this->assertSame($hr->id, $s->edited_by);
        $this->put("/hr/attendance/{$s->id}", ['check_in_at' => '2026-12-06T09:30', 'check_out_at' => '2026-12-06T17:00'])->assertSessionHasNoErrors();
        $this->assertSame(450, $s->fresh()->minutes());
        $this->get("/hr/attendance?user={$u->id}&month=2026-12")->assertInertia(fn (Assert $p) => $p->component('hr/Attendance')->where('focus.can_edit', true)
            ->where('report', fn ($r) => collect($r)->firstWhere('id', $u->id)['minutes'] === 450));

        $viewer = $this->userWith(['hr.view' => 'all', 'hr.edit' => 'own']);
        $this->actingAs($viewer)->delete("/hr/attendance/{$s->id}")->assertForbidden();
        $this->actingAs($hr)->delete("/hr/attendance/{$s->id}")->assertRedirect();
        $this->assertSame(0, AttendanceSession::count());

        $this->actingAs($hr)->post('/hr/schedules', ['effective_from' => '2026-12-01', 'work_days' => [0, 1, 2, 3, 4], 'start_time' => '08:30', 'end_time' => '16:30', 'grace_minutes' => 10])->assertSessionHasNoErrors();
        $this->assertSame('08:30', Attendance::settings()['work_start']);
    }

    public function test_leave_request_balance_and_approval_feed_workload(): void
    {
        $manager = $this->userWith(['hr.approve_leave' => 'assigned']);
        $u = $this->staff();
        Employee::for($u)->update(['manager_id' => $manager->id]);
        $outsider = $this->userWith(['hr.approve_leave' => 'assigned']);

        // Thu 10 → Mon 14 Dec: Thursday, Sunday, Monday = 3 working days (Fri/Sat off).
        $this->actingAs($u)->post('/self/leave', ['leave_type_id' => $this->annual->id, 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-14', 'reason' => 'سفر'])->assertSessionHasNoErrors();
        $r = LeaveRequest::first();
        $this->assertSame(3.0, $r->days);
        $this->assertSame('hr.leave_requested', $manager->notifications()->first()->data['kind']);
        $this->assertSame(0, $outsider->notifications()->count());

        $this->post('/self/leave', ['leave_type_id' => $this->annual->id, 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-14'])->assertSessionHasErrors('starts_on');
        $this->post('/self/leave', ['leave_type_id' => $this->annual->id, 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-31'])->assertSessionHasErrors('leave_type_id'); // 12 days > 11 left

        $this->actingAs($u)->post("/hr/leaves/{$r->id}/approve")->assertForbidden(); // nobody approves their own
        $this->actingAs($outsider)->post("/hr/leaves/{$r->id}/approve")->assertForbidden();
        $this->actingAs($manager)->get('/hr/leaves')->assertInertia(fn (Assert $p) => $p->component('hr/Leaves')->where('pending_count', 1)->where('requests.0.can_decide', true));
        $this->actingAs($manager)->post("/hr/leaves/{$r->id}/approve")->assertRedirect();
        $this->assertSame('approved', $r->fresh()->status);
        $off = TimeOff::first();
        $this->assertSame($r->id, $off->leave_request_id);
        $this->assertSame('vacation', $off->type);
        $this->assertSame('hr.leave_decided', $u->notifications()->first()->data['kind']);

        $this->actingAs($u)->get('/self/leave')->assertInertia(fn (Assert $p) => $p->where('balances.0.used', 3)->where('balances.0.remaining', 11)->where('requests.0.can_cancel', true));
        $this->actingAs($u)->post("/self/leave/{$r->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertSame(0, TimeOff::count());
    }

    public function test_reject_half_day_and_allowance_override(): void
    {
        $hr = $this->userWith(['hr.view' => 'all', 'hr.edit' => 'all', 'hr.approve_leave' => 'all']);
        $u = $this->staff();
        $this->actingAs($u)->post('/self/leave', ['leave_type_id' => $this->annual->id, 'starts_on' => '2026-12-08', 'ends_on' => '2026-12-09', 'half_day' => true])->assertSessionHasErrors('half_day');
        $this->post('/self/leave', ['leave_type_id' => $this->annual->id, 'starts_on' => '2026-12-11', 'ends_on' => '2026-12-12'])->assertSessionHasErrors('starts_on'); // Fri–Sat
        $this->post('/self/leave', ['leave_type_id' => $this->annual->id, 'starts_on' => '2026-12-08', 'ends_on' => '2026-12-08', 'half_day' => true])->assertSessionHasNoErrors();
        $r = LeaveRequest::first();
        $this->assertSame(0.5, $r->days);
        $this->actingAs($hr)->post("/hr/leaves/{$r->id}/reject", [])->assertSessionHasErrors('note');
        $this->post("/hr/leaves/{$r->id}/reject", ['note' => 'موعد تسليم'])->assertRedirect();
        $this->assertSame('rejected', $r->fresh()->status);

        $this->post("/hr/leave-allowances/{$u->id}", ['leave_type_id' => $this->annual->id, 'year' => 2026, 'days' => 20])->assertSessionHasNoErrors();
        $this->get("/hr/leaves?user={$u->id}&year=2026")->assertInertia(fn (Assert $p) => $p->where('focus.balances.0.allowance', 20)->where('focus.balances.0.remaining', 20));
        $this->post("/hr/leave-allowances/{$u->id}", ['leave_type_id' => $this->annual->id, 'year' => 2026, 'days' => null]);
        $this->get("/hr/leaves?user={$u->id}&year=2026")->assertInertia(fn (Assert $p) => $p->where('focus.balances.0.allowance', 14));

        $this->post('/hr/leave-types', ['name' => 'إجازة أمومة', 'kind' => 'other', 'period' => 'yearly', 'unit' => 'day', 'color' => '#864690', 'days_per_year' => 60, 'is_paid' => true, 'is_active' => true])->assertSessionHasNoErrors();
        $this->actingAs($u)->post('/hr/leave-types', ['name' => 'x', 'kind' => 'other', 'color' => '#000000'])->assertForbidden();
    }

    public function test_work_log_prefilled_saved_and_rated_by_manager(): void
    {
        $manager = $this->userWith(['hr.view' => 'assigned']);
        $u = $this->staff();
        Employee::for($u)->update(['manager_id' => $manager->id]);
        TimeEntry::create(['user_id' => $u->id, 'started_at' => '2026-12-07 08:00', 'ended_at' => '2026-12-07 09:00', 'minutes' => 60, 'source' => 'manual']);

        $this->actingAs($u)->get('/self/work-log')->assertInertia(fn (Assert $p) => $p->component('self/WorkLog')->where('date', '2026-12-07')->where('entries.0.minutes', 60)->where('log', null));
        $this->post('/self/work-log', ['date' => '2026-12-08', 'summary' => 'x'])->assertSessionHasErrors('date');
        $this->post('/self/work-log', ['date' => '2026-12-07', 'summary' => 'تصميم بوستات حملة ديسمبر', 'blockers' => 'ننتظر الشعار من العميل'])->assertSessionHasNoErrors();
        $log = WorkLog::first();

        $this->actingAs($u)->post("/hr/work-logs/{$log->id}/rate", ['rating' => 5])->assertForbidden();
        $this->actingAs($manager)->get('/hr/work-logs?date=2026-12-07')->assertInertia(fn (Assert $p) => $p->where('rows.0.log.can_rate', true)->where('rows.0.entries.0.minutes', 60));
        $this->post("/hr/work-logs/{$log->id}/rate", ['rating' => 4, 'note' => 'ممتاز'])->assertSessionHasNoErrors();
        $this->assertSame(4, $log->fresh()->rating);
        $this->actingAs($u)->post('/self/work-log', ['date' => '2026-12-07', 'summary' => 'تعديل'])->assertSessionHasErrors('summary');
    }

    public function test_presence_and_guests(): void
    {
        $u = $this->staff();
        $this->actingAs($u)->get('/self/attendance')->assertOk();
        $this->assertTrue($u->fresh()->isOnline());
        $this->travel(10)->minutes();
        $this->assertFalse($u->fresh()->isOnline());

        $guest = User::factory()->create();
        $guest->forceFill(['is_guest' => true])->save();
        $this->actingAs($guest)->get('/self/attendance')->assertForbidden();
        $this->actingAs($guest)->post('/attendance/check-in')->assertForbidden();

        $this->actingAs($this->userWith(['tasks.view' => 'all']))->get('/hr/leaves')->assertForbidden();
        $this->actingAs($this->userWith(['hr.approve_leave' => 'assigned']))->get('/hr')->assertRedirect('/hr/leaves');
    }
}
