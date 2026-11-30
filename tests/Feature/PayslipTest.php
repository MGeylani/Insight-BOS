<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Department;
use App\Models\Employee;
use App\Models\OutboxMail;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Hr\PayrollCost;
use App\Services\Hr\PayslipPdf;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 9, step 2: payslips (self-service PDF and email) and the payroll cost report by department and project.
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

    private function pay(PayrollRun $run): void
    {
        $this->actingAs($this->fin)->post("/hr/payroll/{$run->id}/pay", ['date' => '2026-12-01'])->assertSessionHasNoErrors();
    }

    public function test_payslip_is_the_employees_once_paid_and_payroll_sees_it_at_any_stage(): void
    {
        $run = $this->draftRun();
        $l = $this->line($run, $this->ali);

        // Payroll staff: a draft payslip (marked «غير نهائي»).
        $this->actingAs($this->hr)->get("/hr/payroll/lines/{$l->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // The employee: nothing until it is paid, and never through the payroll route.
        $this->actingAs($this->ali)->get("/self/payslips/{$l->id}/pdf")->assertNotFound();
        $this->actingAs($this->ali)->get("/hr/payroll/lines/{$l->id}/pdf")->assertForbidden();
        $this->actingAs($this->ali)->get('/self/payslips')->assertInertia(fn (Assert $p) => $p->component('self/Payslips')->has('payslips', 0));

        $this->approve($run);
        $this->pay($run);

        $this->actingAs($this->ali)->get('/self/payslips')->assertInertia(fn (Assert $p) => $p->component('self/Payslips')
            ->has('payslips', 1)->where('payslips.0.month', '2026-11')->where('payslips.0.net', 2200)
            ->where('payslips.0.paid_on', '2026-12-01')->has('payslips.0.items', 2));
        $res = $this->actingAs($this->ali)->get("/self/payslips/{$l->id}/pdf?download=1")->assertOk();
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));
        // Someone else's payslip.
        $this->actingAs($this->sara)->get("/self/payslips/{$l->id}/pdf")->assertNotFound();
    }

    public function test_payslip_content(): void
    {
        $run = $this->draftRun();
        $d = PayslipPdf::data($this->line($run, $this->ali));
        $this->assertSame('نوفمبر 2026', $d['month']);
        $this->assertSame('EMP-0007', $d['number']);
        $this->assertSame('التصميم', $d['department']);
        $this->assertFalse($d['paid']);
        $this->assertSame(2200.0, $d['net']);
        $this->assertCount(2, $d['earnings']); // base + allowances
        // The account is masked on the payslip.
        $this->assertSame('Ziraat · رقم ينتهي بـ 1326', $d['payout']);
        $this->assertSame('رقم ينتهي بـ 0001', PayslipPdf::mask('TR00 0001'));
        $this->assertSame('محفظة: رقم ينتهي بـ 4321', PayslipPdf::mask('محفظة: 0991234321'));
        $this->assertNull(PayslipPdf::mask(null));
    }

    public function test_paying_emails_each_person_their_payslip(): void
    {
        $run = $this->draftRun();
        $this->approve($run);
        $this->pay($run);

        $mails = OutboxMail::where('kind', 'hr.payslip')->get();
        $this->assertCount(2, $mails);
        $ali = $mails->firstWhere('to_email', 'ali@example.com');
        $this->assertSame('قسيمة راتب نوفمبر 2026', $ali->subject);
        $this->assertCount(1, $ali->attachments);
        $this->assertSame('application/pdf', $ali->attachments[0]['mime']);
        $this->assertStringContainsString('2,200.00 USD', $ali->html);
        $this->assertNotNull($this->line($run, $this->ali)->payslip_sent_at);

        // Again by hand, for one person.
        $this->actingAs($this->fin)->post("/hr/payroll/{$run->id}/payslips", ['user_id' => $this->sara->id])->assertSessionHasNoErrors();
        $this->assertSame(2, OutboxMail::where('kind', 'hr.payslip')->where('to_email', 'sara@example.com')->count());
        // Not for someone without payroll rights.
        $this->actingAs($this->ali)->post("/hr/payroll/{$run->id}/payslips")->assertForbidden();
    }

    public function test_no_payslip_email_when_switched_off_or_not_paid(): void
    {
        $this->actingAs($this->gm)->put('/hr/payroll-settings', ['email_payslips' => false])->assertSessionHasNoErrors();
        $run = $this->draftRun();
        $this->actingAs($this->hr)->post("/hr/payroll/{$run->id}/payslips")->assertSessionHasErrors('run'); // not paid yet
        $this->approve($run);
        $this->pay($run);
        $this->assertSame(0, OutboxMail::where('kind', 'hr.payslip')->count());
        $this->assertNull($this->line($run, $this->ali)->payslip_sent_at);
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

    public function test_payslip_mail_text_is_editable(): void
    {
        $this->assertArrayHasKey('hr.payslip', config('mail_texts.messages'));
        $admin = $this->admin();
        $this->actingAs($admin)->post('/settings/mail-texts/hr.payslip/preview', [
            'subject' => 'قسيمة {الشهر}', 'title' => 'راتبك', 'body' => "مرحباً {الاسم}\nالصافي {الصافي}\n{الزر}",
        ])->assertOk();
    }
}
