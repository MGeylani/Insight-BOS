<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AdvanceReturn;
use App\Models\Attachment;
use App\Models\AttendanceSession;
use App\Models\Expense;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\StorageConnection;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Finance\Payables;
use App\Services\Hr\PayrollCost;
use App\Services\Hr\PayslipPdf;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 9: payslips stay with finance (printed after approval, signed on receipt), each salary is handed over with its
 * proof, approving payroll closes the month for staff, and the payroll cost report by department and project.
 * Absence deduction is switched off here so the numbers stay round (no attendance is recorded).
 */
class PayslipTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private User $gm;

    private User $fin;

    private User $ali;

    private User $sara;

    private Account $bank;

    private Department $design;

    private Department $video;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, ExpenseCategorySeeder::class, LeaveTypeSeeder::class]);
        $this->travelTo(Carbon::parse('2026-12-02 10:00'));
        $this->hr = $this->userWith(['payroll.view' => 'all', 'payroll.prepare' => 'all']);
        $this->gm = $this->userWith(['payroll.view' => 'all', 'payroll.approve' => 'all']);
        $this->fin = $this->userWith(['payroll.view' => 'all', 'payroll.pay' => 'all']);
        $this->design = Department::create(['name' => 'التصميم']);
        $this->video = Department::create(['name' => 'الفيديو']);
        $this->ali = User::factory()->create(['name' => 'علي', 'email' => 'ali@example.com']);
        $this->sara = User::factory()->create(['name' => 'سارة', 'email' => 'sara@example.com']);
        Employee::create(['user_id' => $this->ali->id, 'employee_no' => 'EMP-0007', 'status' => 'active', 'employment_type' => 'full_time', 'hire_date' => '2025-01-01',
            'department_id' => $this->design->id, 'job_title' => 'مصمم', 'pay_type' => 'monthly', 'base_salary' => 2000, 'allowances' => 200, 'pay_currency' => 'USD',
            'pay_method' => 'transfer', 'bank_name' => 'Ziraat', 'bank_account' => 'TR33 0006 1005 1978 6457 8413 26']);
        Employee::create(['user_id' => $this->sara->id, 'status' => 'active', 'employment_type' => 'full_time', 'hire_date' => '2025-01-01',
            'department_id' => $this->video->id, 'pay_type' => 'monthly', 'base_salary' => 1000, 'allowances' => 0, 'pay_currency' => 'USD']);
        $this->bank = Account::create(['name' => 'البنك', 'type' => 'bank', 'currency' => 'USD', 'opening_balance' => 0, 'is_active' => true]);
        $this->actingAs($this->gm)->put('/hr/payroll-settings', ['deduct_absence' => false, 'transfer_account_id' => $this->bank->id, 'cash_account_id' => $this->bank->id])
            ->assertSessionHasNoErrors();
        // Proofs go to the connected cloud storage (a WebDAV box faked here).
        Storage::fake('local');
        Http::fake(fn (HttpRequest $r) => match ($r->method()) {
            'PROPFIND' => Http::response('<multistatus/>', 207), 'MKCOL', 'PUT' => Http::response('', 201), 'HEAD' => Http::response('', 404),
            default => Http::response('', 204),
        });
        StorageConnection::create(['provider' => 'wd_mycloud', 'status' => 'connected', 'is_active' => true, 'root_folder_name' => 'Insight BOS', 'max_upload_mb' => 20,
            'credentials' => ['base_url' => 'https://nas.test/dav', 'username' => 'bos', 'password' => 'p']]);
    }

    private function draftRun(string $month = '2026-11'): PayrollRun
    {
        $this->actingAs($this->hr)->post('/hr/payroll', ['month' => $month])->assertSessionHasNoErrors();

        return PayrollRun::latest('id')->first();
    }

    private function line(PayrollRun $run, User $u): PayrollLine
    {
        return PayrollLine::with('items')->where('payroll_run_id', $run->id)->where('user_id', $u->id)->firstOrFail();
    }

    private function approve(PayrollRun $run): void
    {
        $this->actingAs($this->hr)->post("/hr/payroll/{$run->id}/submit")->assertSessionHasNoErrors();
        $this->actingAs($this->gm)->post("/hr/payroll/{$run->id}/approve")->assertSessionHasNoErrors();
    }

    private function deliver(PayrollRun $run, User $u, string $method = 'cash', string $date = '2026-12-01'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->fin)->post('/hr/payroll/lines/'.$this->line($run, $u)->id.'/deliver', [
            'date' => $date, 'payment_method' => $method, 'account_id' => $this->bank->id,
            'proof' => UploadedFile::fake()->image('signed.jpg'),
        ]);
    }

    public function test_payslips_are_for_finance_only_and_printed_after_approval(): void
    {
        $run = $this->draftRun();
        $l = $this->line($run, $this->ali);
        // Nobody prints a draft; staff never reach payslips, and there is no self-service page.
        $this->actingAs($this->fin)->get("/hr/payroll/lines/{$l->id}/pdf")->assertForbidden();
        $this->actingAs($this->ali)->get("/hr/payroll/lines/{$l->id}/pdf")->assertForbidden();
        $this->actingAs($this->ali)->get('/self/payslips')->assertNotFound();

        $this->approve($run);
        // Preparing or approving payroll is not handing it over: no payslips.
        $this->actingAs($this->hr)->get("/hr/payroll/lines/{$l->id}/pdf")->assertForbidden();
        $this->actingAs($this->gm)->get("/hr/payroll/{$run->id}/payslips")->assertForbidden();
        // Finance prints one, or the whole run (a page each).
        $one = $this->actingAs($this->fin)->get("/hr/payroll/lines/{$l->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $one->getContent());
        $this->actingAs($this->fin)->get("/hr/payroll/{$run->id}/payslips")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->admin())->get("/hr/payroll/{$run->id}/payslips")->assertOk();

        $d = PayslipPdf::data($l);
        $this->assertSame('نوفمبر 2026', $d['month']);
        $this->assertSame('EMP-0007', $d['number']);
        $this->assertSame('التصميم', $d['department']);
        $this->assertSame(2200.0, $d['net']);
        $this->assertSame('Ziraat · TR33 0006 1005 1978 6457 8413 26', $d['payout']); // finance keeps it: shown in full
        $this->assertFalse($d['delivered']);
    }

    public function test_each_salary_is_handed_over_with_its_proof_and_closes_the_line(): void
    {
        Payables::giveAdvance(['user_id' => $this->ali->id, 'kind' => 'salary_advance', 'account_id' => $this->bank->id, 'date' => '2026-10-20', 'amount' => 200], $this->fin->id);
        $run = $this->draftRun();
        $this->assertSame(2000.0, $this->line($run, $this->ali)->net()); // 2,200 − 200 advance

        // Not before approval.
        $this->deliver($run, $this->ali)->assertSessionHasErrors('run');
        $this->approve($run);
        // The proof is required; only finance hands over; no future date.
        $this->actingAs($this->fin)->post('/hr/payroll/lines/'.$this->line($run, $this->ali)->id.'/deliver', ['date' => '2026-12-01', 'payment_method' => 'cash', 'account_id' => $this->bank->id])
            ->assertSessionHasErrors('proof');
        $this->actingAs($this->hr)->post('/hr/payroll/lines/'.$this->line($run, $this->ali)->id.'/deliver', [])->assertForbidden();
        $this->deliver($run, $this->ali, 'cash', '2026-12-05')->assertSessionHasErrors('date');

        $this->deliver($run, $this->ali)->assertSessionHasNoErrors();
        $l = $this->line($run, $this->ali);
        $this->assertSame('2026-12-01', $l->delivered_on->toDateString());
        $e = Expense::findOrFail($l->expense_id);
        $this->assertSame(['approved', 2000.0, 'رواتب وأجور', $this->bank->id], [$e->status, (float) $e->amount, $e->category->name, $e->account_id]);
        $this->assertSame(1, Attachment::where('attachable_type', 'expense')->where('attachable_id', $e->id)->count()); // the signed payslip, kept in finance
        $this->assertSame(0.0, \App\Models\Advance::first()->balance());
        // Once handed over the line is closed, and the run is not paid until everyone is.
        // (The same form again within seconds is stopped earlier as a duplicate; past that window the line itself refuses.)
        $this->deliver($run, $this->ali)->assertSessionHas('error');
        $this->travel(\App\Http\Middleware\PreventDuplicateSubmit::SECONDS + 1)->seconds();
        $this->deliver($run, $this->ali)->assertSessionHasErrors('line');
        $this->actingAs($this->fin)->put("/hr/payroll/lines/{$l->id}", ['payment_method' => 'transfer'])->assertSessionHasErrors('line');
        $this->assertSame('approved', $run->fresh()->status);
        $this->actingAs($this->gm)->post("/hr/payroll/{$run->id}/reopen", ['note' => 'x'])->assertSessionHasErrors('run');

        $this->deliver($run, $this->sara, 'transfer', '2026-12-02')->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertSame(['paid', '2026-12-02'], [$run->status, $run->paid_on->toDateString()]);
        $this->assertSame(2, Expense::where('payroll_run_id', $run->id)->where('status', 'approved')->count()); // one per person

        // Undo one handover: its expense is cancelled (proof kept), the advance comes back, the run is approved again.
        $this->actingAs($this->fin)->post("/hr/payroll/lines/{$l->id}/undeliver", ['note' => 'المبلغ خاطئ'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 'approved'], [$e->fresh()->status, $run->fresh()->status]);
        $this->assertNull($this->line($run, $this->ali)->delivered_at);
        $this->assertSame(0, AdvanceReturn::count());
        $this->assertSame(1, Attachment::where('attachable_id', $e->id)->count());
    }

    public function test_approved_payroll_closes_the_month_for_staff(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 10:00'));
        $this->actingAs($this->ali)->get('/self/attendance')->assertInertia(fn (Assert $p) => $p->component('self/Attendance')
            ->where('month', '2026-12')->where('months', ['2026-12', '2026-11']));
        $this->actingAs($this->ali)->get('/self/attendance?month=2026-10')->assertInertia(fn (Assert $p) => $p->where('month', '2026-12'));

        $run = $this->draftRun();
        $this->approve($run);
        // November is closed: gone from the employee's page, and its attendance and leave no longer change.
        $this->actingAs($this->ali)->get('/self/attendance?month=2026-11')->assertInertia(fn (Assert $p) => $p->where('month', '2026-12')->where('months', ['2026-12']));
        $hrEdit = $this->userWith(['hr.view' => 'all', 'hr.edit' => 'all']);
        $this->actingAs($hrEdit)->post('/hr/attendance', ['user_id' => $this->ali->id, 'check_in_at' => '2026-11-12 09:00', 'check_out_at' => '2026-11-12 17:00'])
            ->assertSessionHasErrors('check_in_at');
        $this->actingAs($hrEdit)->post('/hr/attendance', ['user_id' => $this->ali->id, 'check_in_at' => '2026-12-08 09:00', 'check_out_at' => '2026-12-08 17:00'])
            ->assertSessionHasNoErrors();
        $type = LeaveType::where('is_paid', true)->where(fn ($q) => $q->whereNull('unit')->orWhere('unit', 'day'))->first();
        $this->actingAs($this->ali)->post('/self/leave', ['leave_type_id' => $type->id, 'starts_on' => '2026-11-30', 'ends_on' => '2026-11-30'])->assertSessionHasErrors('starts_on');
        // Advances are financial records: no page for staff unless requests are switched on (then requests only).
        $this->actingAs($this->ali)->get('/self/advances')->assertRedirect('/self/attendance');
        $this->actingAs($this->gm)->put('/hr/payroll-settings', ['advance_requests' => true]);
        $this->actingAs($this->ali)->get('/self/advances')->assertInertia(fn (Assert $p) => $p->component('self/Advances')->missing('advances')->has('requests'));
    }

    public function test_paid_by_the_hour_or_task_means_contractor(): void
    {
        $e = Employee::where('user_id', $this->sara->id)->first();
        $hrAll = $this->userWith(['hr.view' => 'all', 'hr.edit' => 'all', 'hr.view_salaries' => 'all']);
        $this->actingAs($hrAll)->put("/hr/employees/{$e->id}", ['name' => 'سارة', 'email' => 'sara@example.com', 'employment_type' => 'full_time', 'pay_type' => 'per_task'])
            ->assertSessionHasErrors('pay_type');
        $this->actingAs($hrAll)->put("/hr/employees/{$e->id}", ['name' => 'سارة', 'email' => 'sara@example.com', 'employment_type' => 'freelancer', 'pay_type' => 'per_task'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['freelancer', 'per_task'], [$e->fresh()->employment_type, $e->fresh()->pay_type]);
    }

    public function test_cost_report_by_department_and_project(): void
    {
        $stk = Project::factory()->create(['name' => 'معرض STK']);
        $ramadan = Project::factory()->create(['name' => 'حملة رمضان']);
        $run = $this->draftRun();
        // Ali: a 300 USD bonus, a 100 USD one-off deduction and a 50 USD advance instalment (not a cost).
        $this->actingAs($this->hr)->post('/hr/payroll/adjustments', ['user_id' => $this->ali->id, 'month' => '2026-11', 'kind' => 'bonus', 'amount' => 300, 'reason' => 'إطلاق'])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post('/hr/payroll/adjustments', ['user_id' => $this->ali->id, 'month' => '2026-11', 'kind' => 'deduction', 'amount' => 100, 'reason' => 'عهدة'])->assertSessionHasNoErrors();
        $this->line($run, $this->ali)->items()->create(['kind' => 'advance', 'direction' => 'deduction', 'label' => 'قسط سلفة', 'amount' => 50]);
        // Ali logged 30 h on STK, 10 h on Ramadan and 10 h on internal tasks; Sara logged nothing.
        $log = fn (?int $project, int $hours, string $day) => TimeEntry::create(['user_id' => $this->ali->id, 'project_id' => $project,
            'started_at' => "2026-11-$day 09:00", 'ended_at' => "2026-11-$day 18:00", 'minutes' => $hours * 60, 'source' => 'manual']);
        $log($stk->id, 30, '03');
        $log($ramadan->id, 10, '04');
        $log(null, 10, '05');
        TimeEntry::create(['user_id' => $this->ali->id, 'project_id' => $stk->id, 'started_at' => '2026-12-01 09:00', 'ended_at' => '2026-12-01 10:00', 'minutes' => 60, 'source' => 'manual']); // another month

        // A draft does not count unless asked.
        $this->assertSame([], PayrollCost::report('2026-11', '2026-11')['departments']);
        $r = PayrollCost::report('2026-11', '2026-11', true);

        // Ali: 2,200 + 300 − 100 = 2,400 cost (the 50 instalment is not), net 2,350. Sara: 1,000.
        $this->assertSame(3400.0, $r['totals']['cost']);
        $this->assertSame(3350.0, $r['totals']['net']);
        $design = collect($r['departments'])->firstWhere('name', 'التصميم');
        $this->assertSame(2400.0, $design['cost']);
        $this->assertSame(300.0, $design['bonus']);
        $this->assertSame(100.0, $design['deductions']);
        $projects = collect($r['projects'])->keyBy('name');
        $this->assertSame(1440.0, $projects['معرض STK']['cost']);          // 30 / 50 h
        $this->assertSame(30.0, $projects['معرض STK']['hours']);
        $this->assertSame(480.0, $projects['حملة رمضان']['cost']);         // 10 / 50 h
        $this->assertSame(480.0, $projects['أعمال داخلية (مهام بلا مشروع)']['cost']);
        $this->assertSame(1000.0, $projects['بلا وقت مسجَّل']['cost']);     // Sara
        $this->assertSame('معرض STK', $r['projects'][0]['name']);          // largest first
        $this->assertSame(3, collect($r['people'])->firstWhere('name', 'علي')['projects']);

        // Approved: counted by default. The page and the Excel file.
        $this->approve($run);
        $this->actingAs($this->gm)->get('/hr/payroll/report?from=2026-11&to=2026-11')->assertInertia(fn (Assert $p) => $p->component('hr/payroll/Report')
            ->where('report.totals.cost', 3400)->has('report.departments', 2)->has('report.projects', 4));
        $this->actingAs($this->gm)->get('/hr/payroll/report/export?from=2026-11&to=2026-11')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        // Payroll rights only.
        $this->actingAs($this->ali)->get('/hr/payroll/report')->assertForbidden();
    }
}
