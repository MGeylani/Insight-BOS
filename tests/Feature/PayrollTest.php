<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Advance;
use App\Models\AdvanceRequest;
use App\Models\AdvanceReturn;
use App\Models\AttendanceSession;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Payment;
use App\Models\PayrollItem;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Setting;
use App\Models\User;
use App\Services\Finance\Payables;
use App\Services\Hr\Payroll;
use App\Services\Hr\Schedule;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 9: payroll. A month is paid as 30 days: a 2,200 USD salary is 73.33 USD a day and 0.1528 USD a minute (÷ 480).
 * November 2026 has 22 working days (Sunday–Thursday; Friday and Saturday off).
 */
class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;      // prepares

    private User $gm;      // approves

    private User $fin;     // pays

    private User $ali;     // the employee

    private User $boss;    // Ali's manager

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, ExpenseCategorySeeder::class, LeaveTypeSeeder::class]);
        $this->travelTo(Carbon::parse('2026-12-02 10:00'));
        $this->hr = $this->userWith(['payroll.view' => 'all', 'payroll.prepare' => 'all', 'hr.view' => 'all']);
        $this->gm = $this->userWith(['payroll.view' => 'all', 'payroll.approve' => 'all']);
        $this->fin = $this->userWith(['payroll.view' => 'all', 'payroll.pay' => 'all', 'finance.view' => 'all', 'finance.create' => 'all']);
        $this->boss = $this->userWith(['hr.view' => 'assigned']); // Ali's manager: sees his team's files
        Employee::create(['user_id' => $this->boss->id, 'status' => 'active', 'employment_type' => 'full_time']);
        $this->ali = User::factory()->create(['name' => 'علي']);
        Employee::create([
            'user_id' => $this->ali->id, 'status' => 'active', 'employment_type' => 'full_time', 'hire_date' => '2025-01-01', 'manager_id' => $this->boss->id,
            'pay_type' => 'monthly', 'base_salary' => 2200, 'allowances' => 0, 'pay_currency' => 'USD', 'commission_rate' => 10,
            'pay_method' => 'transfer', 'bank_name' => 'Ziraat', 'bank_account' => 'TR00 0001',
        ]);
        $this->bank = Account::create(['name' => 'البنك', 'type' => 'bank', 'currency' => 'USD', 'opening_balance' => 0, 'is_active' => true]);
    }

    /** Present on every working day of November except the dates given (45 minutes late on the 11th, out 30 minutes early on the 12th). */
    private function attend(User $u, array $except = [], ?string $from = null): void
    {
        for ($d = Carbon::parse($from ?? '2026-11-01'); $d->month === 11; $d->addDay()) {
            if (! Schedule::isWorkDay($u, $d) || in_array($d->toDateString(), $except, true)) {
                continue;
            }
            $in = $d->toDateString() === '2026-11-11' ? '09:45' : '09:00';
            $out = $d->toDateString() === '2026-11-12' ? '16:30' : '17:00';
            AttendanceSession::create(['user_id' => $u->id, 'check_in_at' => $d->toDateString()." $in", 'check_out_at' => $d->toDateString()." $out"]);
        }
    }

    /** Ali: absent 3 and 4 Nov, unpaid leave on 10 Nov, 45 minutes late on 11 Nov. */
    private function aliMonth(): void
    {
        $this->attend($this->ali, ['2026-11-03', '2026-11-04', '2026-11-10']);
        LeaveRequest::create(['user_id' => $this->ali->id, 'leave_type_id' => LeaveType::where('is_paid', false)->value('id'),
            'starts_on' => '2026-11-10', 'ends_on' => '2026-11-10', 'days' => 1, 'status' => 'approved']);
    }

    private function settings(array $s): void
    {
        $this->actingAs($this->gm)->put('/hr/payroll-settings', $s)->assertSessionHasNoErrors();
    }

    private function line(PayrollRun $run, User $u): PayrollLine
    {
        return PayrollLine::with('items')->where('payroll_run_id', $run->id)->where('user_id', $u->id)->firstOrFail();
    }

    private function item(PayrollLine $l, string $kind): ?PayrollItem
    {
        return $l->items->firstWhere('kind', $kind);
    }

    private function create(string $month = '2026-11'): PayrollRun
    {
        $this->actingAs($this->hr)->post('/hr/payroll', ['month' => $month])->assertSessionHasNoErrors()->assertRedirect("/hr/payroll/$month");

        return PayrollRun::latest('id')->first();
    }

    public function test_run_adds_up_salary_bonus_commission_and_deductions(): void
    {
        $this->aliMonth();
        $this->settings(['deduct_lateness' => true]);
        // A client Ali owns paid 1,000 USD in November: 10 % commission.
        $client = Client::factory()->create(['owner_id' => $this->ali->id]);
        Payment::create(['kind' => 'receipt', 'status' => 'posted', 'client_id' => $client->id, 'account_id' => $this->bank->id,
            'date' => '2026-11-20', 'amount' => 1000, 'currency' => 'USD', 'fx_rate' => 1, 'method' => 'transfer']);
        Payment::create(['kind' => 'receipt', 'status' => 'posted', 'client_id' => $client->id, 'account_id' => $this->bank->id,
            'date' => '2026-12-01', 'amount' => 5000, 'currency' => 'USD', 'fx_rate' => 1, 'method' => 'transfer']); // next month: not counted
        // A 600 USD salary advance in October, recovered in 3 instalments from November.
        Payables::giveAdvance(['user_id' => $this->ali->id, 'kind' => 'salary_advance', 'account_id' => $this->bank->id, 'date' => '2026-10-20',
            'amount' => 600, 'repay_mode' => 'instalments', 'instalments' => 3], $this->fin->id);
        // His manager adds a bonus.
        $this->actingAs($this->boss)->post('/hr/payroll/adjustments', ['user_id' => $this->ali->id, 'month' => '2026-11', 'kind' => 'bonus', 'amount' => 150, 'reason' => 'حملة STK'])
            ->assertSessionHasNoErrors();
        // Contractors are not in payroll; nor is someone without a salary.
        $free = User::factory()->create();
        Employee::create(['user_id' => $free->id, 'status' => 'active', 'employment_type' => 'freelancer', 'pay_type' => 'monthly', 'base_salary' => 900]);

        $run = $this->create();
        $this->assertSame(['2026-11-01', '2026-12-01'], [$run->period->toDateString(), $run->pay_date->toDateString()]);
        $this->assertSame([$this->ali->id], $run->lines()->pluck('user_id')->all());
        $l = $this->line($run, $this->ali);
        $this->assertSame([22, 30], [$l->work_days, $l->employed_days]);
        $this->assertSame('Ziraat · TR00 0001', $l->payout);
        $this->assertSame('transfer', $l->payment_method);
        $this->assertSame(2200.0, (float) $this->item($l, 'base')->amount);
        $this->assertSame(150.0, (float) $this->item($l, 'bonus')->amount);
        $this->assertSame([100.0, 1000.0], [(float) $this->item($l, 'commission')->amount, (float) $this->item($l, 'commission')->quantity]);
        $this->assertSame([146.67, 2.0], [(float) $this->item($l, 'absence')->amount, (float) $this->item($l, 'absence')->quantity]);
        $this->assertSame(73.33, (float) $this->item($l, 'unpaid_leave')->amount);
        $this->assertSame([11.46, 75.0], [(float) $this->item($l, 'lateness')->amount, (float) $this->item($l, 'lateness')->quantity]); // (45 late + 30 early) × 73.33 / 480
        $this->assertSame(['late' => 45, 'early' => 30, 'covered' => 0], $this->item($l, 'lateness')->meta);
        $this->assertSame(200.0, (float) $this->item($l, 'advance')->amount);
        $this->assertSame(2018.54, $l->net()); // 2,450 − 431.46

        // The HR policy «late minutes use the monthly permission balance»: 75 minutes fit in the 4 hours, so no deduction.
        Setting::put('hr.deduct_lateness', true);
        Schedule::flush();
        $this->actingAs($this->hr)->post("/hr/payroll/{$run->id}/rebuild")->assertSessionHasNoErrors();
        $this->assertNull($this->item($this->line($run, $this->ali), 'lateness'));
        $permission = collect(\App\Services\Hr\Leaves::balances($this->ali, Carbon::parse('2026-11-30')))->firstWhere('late', '>', 0);
        $this->assertSame(1.25, $permission['late']); // the balance counts leaving early too

        // Switching a deduction off removes it on the next calculation.
        $this->settings(['deduct_absence' => false]);
        $this->actingAs($this->hr)->post("/hr/payroll/{$run->id}/rebuild");
        $this->assertNull($this->item($this->line($run, $this->ali), 'absence'));

        $this->actingAs($this->hr)->get('/hr/payroll/2026-11')->assertInertia(fn (Assert $p) => $p->component('hr/payroll/Show')
            ->where('run.status', 'draft')->has('lines', 1)->where('lines.0.user.name', 'علي')
            ->where('skipped', fn ($s) => collect($s)->pluck('reason')->contains('متعاقد: يُدفع له بفواتير المورد')));
    }

    public function test_someone_hired_mid_month_is_paid_pro_rata(): void
    {
        $sara = User::factory()->create();
        Employee::create(['user_id' => $sara->id, 'status' => 'active', 'employment_type' => 'full_time', 'hire_date' => '2026-11-16',
            'pay_type' => 'monthly', 'base_salary' => 1000, 'allowances' => 100]);
        $this->attend($sara, [], '2026-11-16');
        $this->attend($this->ali);

        $l = $this->line($this->create(), $sara);
        $this->assertSame([22, 15], [$l->work_days, $l->employed_days]); // 16–30 November: 15 calendar days ÷ 30
        $this->assertSame([500.0, 50.0], [(float) $this->item($l, 'base')->amount, (float) $this->item($l, 'allowances')->amount]);
        $this->assertNull($this->item($l, 'absence')); // the days before she started are not absences
    }

    public function test_a_hand_edit_survives_recalculation_until_reset(): void
    {
        $this->aliMonth();
        $run = $this->create();
        $absence = $this->item($this->line($run, $this->ali), 'absence');
        $this->actingAs($this->hr)->put("/hr/payroll/items/{$absence->id}", ['amount' => 100, 'note' => 'يوم بعذر'])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post("/hr/payroll/{$run->id}/rebuild");
        $absence->refresh();
        $this->assertTrue($absence->edited);
        $this->assertSame([100.0, 146.67], [(float) $absence->amount, (float) $absence->suggested]);

        $this->actingAs($this->hr)->post("/hr/payroll/items/{$absence->id}/reset")->assertSessionHasNoErrors();
        $absence->refresh();
        $this->assertFalse($absence->edited);
        $this->assertSame(146.67, (float) $absence->amount);
    }

    public function test_submit_approve_hand_over_books_the_expense_and_recovers_the_advance(): void
    {
        $this->attend($this->ali);
        Payables::giveAdvance(['user_id' => $this->ali->id, 'kind' => 'salary_advance', 'account_id' => $this->bank->id, 'date' => '2026-10-20', 'amount' => 300], $this->fin->id);
        $cash = Account::create(['name' => 'الصندوق', 'type' => 'cash', 'currency' => 'USD', 'opening_balance' => 0, 'is_active' => true]);
        $this->settings(['transfer_account_id' => $this->bank->id, 'cash_account_id' => $cash->id]);
        $run = $this->create();
        $l = $this->line($run, $this->ali);
        $this->assertSame($this->bank->id, $l->account_id); // the transfer default
        $this->assertSame(1900.0, $l->net()); // 2,200 − the whole 300 advance

        // Order: no approval or payment before review.
        $this->actingAs($this->gm)->post("/hr/payroll/{$run->id}/approve")->assertSessionHasErrors('run');
        $this->actingAs($this->hr)->post("/hr/payroll/{$run->id}/submit")->assertSessionHasNoErrors();
        $this->assertSame('review', $run->fresh()->status);
        $this->assertTrue($this->gm->notifications()->where('data->kind', 'payroll.submitted')->exists());
        // While in review nothing changes by hand, and bonuses wait for it to go back to draft.
        $this->actingAs($this->hr)->put('/hr/payroll/items/'.$this->item($l, 'base')->id, ['amount' => 1])->assertSessionHasErrors('run');
        $this->actingAs($this->hr)->post('/hr/payroll/adjustments', ['user_id' => $this->ali->id, 'month' => '2026-11', 'kind' => 'bonus', 'amount' => 50, 'reason' => 'x'])
            ->assertSessionHasErrors('month');

        $this->actingAs($this->gm)->post("/hr/payroll/{$run->id}/reopen", ['note' => 'راجع السلفة'])->assertSessionHasNoErrors();
        $this->assertSame(['draft', 'راجع السلفة'], [$run->fresh()->status, $run->fresh()->return_note]);
        $this->actingAs($this->hr)->post("/hr/payroll/{$run->id}/submit");
        $this->actingAs($this->hr)->post("/hr/payroll/{$run->id}/approve")->assertForbidden(); // not an approver
        $this->actingAs($this->gm)->post("/hr/payroll/{$run->id}/approve")->assertSessionHasNoErrors();
        $this->assertTrue($this->fin->notifications()->where('data->kind', 'payroll.approved')->exists());

        // Handover (one person here): cash from the till, proof uploaded to the connected storage.
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Http::fake(fn ($r) => match ($r->method()) {
            'PROPFIND' => \Illuminate\Support\Facades\Http::response('<multistatus/>', 207), 'HEAD' => \Illuminate\Support\Facades\Http::response('', 404),
            default => \Illuminate\Support\Facades\Http::response('', 201),
        });
        \App\Models\StorageConnection::create(['provider' => 'wd_mycloud', 'status' => 'connected', 'is_active' => true, 'root_folder_name' => 'Insight BOS', 'max_upload_mb' => 20,
            'credentials' => ['base_url' => 'https://nas.test/dav', 'username' => 'bos', 'password' => 'p']]);
        $proof = fn () => \Illuminate\Http\UploadedFile::fake()->image('signed.jpg');
        $this->actingAs($this->fin)->post("/hr/payroll/lines/{$l->id}/deliver", ['date' => '2026-12-03', 'payment_method' => 'cash', 'account_id' => $cash->id, 'proof' => $proof()])
            ->assertSessionHasErrors('date'); // future
        $this->actingAs($this->fin)->post("/hr/payroll/lines/{$l->id}/deliver", ['date' => '2026-12-01', 'payment_method' => 'cash', 'account_id' => $cash->id, 'proof' => $proof()])
            ->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertSame(['paid', '2026-12-01'], [$run->status, $run->paid_on->toDateString()]);
        $e = Expense::where('payroll_run_id', $run->id)->sole();
        $this->assertSame(['approved', 'account', $cash->id, 1900.0, 'رواتب وأجور'], [$e->status, $e->paid_by, $e->account_id, (float) $e->amount, $e->category->name]);
        $this->assertStringStartsWith('EXP-', $e->number);
        $this->assertFalse(\App\Services\Finance\Expenses::canCancel($this->admin(), $e)); // undone from the run, not from finance
        $this->assertSame('cash', $l->fresh()->payment_method);
        $adv = Advance::first();
        $this->assertSame(0.0, $adv->balance());
        $this->assertNull(AdvanceReturn::first()->account_id); // deducted, not cash back

        // Undo a handover entered by mistake.
        $this->actingAs($this->fin)->post("/hr/payroll/lines/{$l->id}/undeliver", ['note' => 'تاريخ خاطئ'])->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'cancelled'], [$run->fresh()->status, $e->fresh()->status]);
        $this->assertSame(300.0, $adv->fresh()->balance());
    }

    public function test_negative_net_blocks_submission_and_drafts_can_be_deleted(): void
    {
        $this->attend($this->ali);
        $run = $this->create();
        $this->actingAs($this->hr)->post('/hr/payroll/adjustments', ['user_id' => $this->ali->id, 'month' => '2026-11', 'kind' => 'deduction', 'amount' => 3000, 'reason' => 'تلف'])
            ->assertSessionHasNoErrors();
        $this->assertSame(-800.0, $this->line($run, $this->ali)->net());
        $this->actingAs($this->hr)->post("/hr/payroll/{$run->id}/submit")->assertSessionHasErrors('run');
        $this->actingAs($this->hr)->delete("/hr/payroll/{$run->id}")->assertRedirect('/hr/payroll');
        $this->assertSame(0, PayrollRun::count());
    }

    public function test_months_and_permissions(): void
    {
        $this->actingAs($this->hr)->post('/hr/payroll', ['month' => '2027-01'])->assertSessionHasErrors('period'); // not started
        $this->create('2026-12'); // the current month may be drafted
        $this->actingAs($this->hr)->post('/hr/payroll', ['month' => '2026-12'])->assertSessionHasErrors('period'); // one per month

        $staff = $this->userWith(['hr.view' => 'all']);
        $this->actingAs($staff)->get('/hr/payroll')->assertForbidden();
        $this->actingAs($this->gm)->get('/hr/payroll')->assertInertia(fn (Assert $p) => $p->component('hr/payroll/Index')->has('runs', 1)
            ->where('can.settings', true)->where('can.prepare', false));
        // A manager adds bonuses for their own people only, never deductions; nobody for themself.
        $this->actingAs($this->boss)->post('/hr/payroll/adjustments', ['user_id' => $this->ali->id, 'month' => '2026-12', 'kind' => 'deduction', 'amount' => 10, 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->boss)->post('/hr/payroll/adjustments', ['user_id' => $this->hr->id, 'month' => '2026-12', 'kind' => 'bonus', 'amount' => 10, 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->hr)->post('/hr/payroll/adjustments', ['user_id' => $this->hr->id, 'month' => '2026-12', 'kind' => 'bonus', 'amount' => 10, 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->boss)->post('/hr/payroll/adjustments', ['user_id' => $this->ali->id, 'month' => '2026-12', 'kind' => 'bonus', 'amount' => 10, 'reason' => 'x'])->assertSessionHasNoErrors();
        $this->assertTrue($this->hr->notifications()->where('data->kind', 'payroll.bonus_added')->exists());
        // The manager sees the bonus box on the employee's page; salaries stay hidden from them.
        $this->actingAs($this->boss)->get('/hr/employees/'.$this->ali->employee->id)->assertInertia(fn (Assert $p) => $p->where('can.bonus', true)
            ->has('bonuses', 1)->where('employee.pay', null));
    }

    public function test_advance_requests_are_off_until_switched_on(): void
    {
        $this->actingAs($this->ali)->get('/self/advances')->assertRedirect('/self/attendance'); // no financial page for staff while requests are off
        $this->actingAs($this->ali)->post('/self/advances', ['amount' => 200, 'repay_mode' => 'once'])->assertForbidden();

        $this->settings(['advance_requests' => true]);
        $this->actingAs($this->ali)->post('/self/advances', ['amount' => 400, 'repay_mode' => 'instalments', 'instalments' => 2, 'reason' => 'سكن'])->assertSessionHasNoErrors();
        $this->actingAs($this->ali)->post('/self/advances', ['amount' => 100, 'repay_mode' => 'once'])->assertSessionHasErrors('amount'); // one pending at a time
        $r = AdvanceRequest::sole();
        $this->assertTrue($this->fin->notifications()->where('data->kind', 'payroll.advance_requested')->exists());
        $this->actingAs($this->fin)->get('/finance/advances')->assertInertia(fn (Assert $p) => $p->has('requests', 1));

        $this->actingAs($this->fin)->post("/finance/advance-requests/{$r->id}/approve", ['account_id' => $this->bank->id, 'date' => '2026-12-02'])->assertSessionHasNoErrors();
        $adv = Advance::sole();
        $this->assertSame(['salary_advance', 'instalments', 2, 400.0], [$adv->kind, $adv->repay_mode, $adv->instalments, (float) $adv->amount]);
        $this->assertSame(['approved', $adv->id], [$r->fresh()->status, $r->fresh()->advance_id]);
        $this->assertSame(200.0, $adv->nextDeduction());
        $this->assertSame('2027-01', $adv->repayStart()->format('Y-m'));
        $this->assertTrue($this->ali->notifications()->where('data->kind', 'payroll.advance_decided')->exists());
    }

    public function test_weekends_between_unpaid_days_are_charged_and_the_month_is_capped_at_30_days(): void
    {
        $unpaid = LeaveType::where('is_paid', false)->value('id');
        $leave = fn (string $from, string $to) => LeaveRequest::create(['user_id' => $this->ali->id, 'leave_type_id' => $unpaid,
            'starts_on' => $from, 'ends_on' => $to, 'days' => 1, 'status' => 'approved']);
        // Unpaid leave Thursday 5 and Sunday 8 (two requests); absent Thursday 12 and Sunday 15; absent Tuesday 17 alone.
        $this->attend($this->ali, ['2026-11-05', '2026-11-08', '2026-11-12', '2026-11-15', '2026-11-17']);
        $leave('2026-11-05', '2026-11-05');
        $leave('2026-11-08', '2026-11-08');

        $l = $this->line($this->create(), $this->ali);
        $this->assertSame([4.0, ['bridged' => 2]], [(float) $this->item($l, 'unpaid_leave')->quantity, $this->item($l, 'unpaid_leave')->meta]);
        $this->assertSame('إجازة بدون أجر (4 أيام، منها يوما عطلة)', $this->item($l, 'unpaid_leave')->label);
        $this->assertSame([5.0, ['bridged' => 2]], [(float) $this->item($l, 'absence')->quantity, $this->item($l, 'absence')->meta]);
        $this->assertSame(366.67, (float) $this->item($l, 'absence')->amount); // 5 × 73.33

        // Before sending, the employee sees what a Thursday–Sunday unpaid leave costs.
        $this->actingAs($this->ali)->getJson("/self/leave/preview?leave_type_id=$unpaid&starts_on=2026-12-03&ends_on=2026-12-06")
            ->assertExactJson(['days' => 2, 'charged' => 4, 'bridged' => 2]);
        $annual = LeaveType::where('is_paid', true)->where('unit', 'day')->value('id');
        $this->actingAs($this->ali)->getJson("/self/leave/preview?leave_type_id=$annual&starts_on=2026-12-03&ends_on=2026-12-06")->assertContent('{}');
    }

    public function test_a_whole_month_unpaid_takes_the_whole_salary_and_no_more(): void
    {
        LeaveRequest::create(['user_id' => $this->ali->id, 'leave_type_id' => LeaveType::where('is_paid', false)->value('id'),
            'starts_on' => '2026-10-29', 'ends_on' => '2026-12-03', 'days' => 26, 'status' => 'approved']);
        $l = $this->line($this->create(), $this->ali);
        $this->assertSame(30.0, (float) $this->item($l, 'unpaid_leave')->quantity); // 30 calendar days, capped
        $this->assertSame(0.0, $l->net());
    }

    public function test_hourly_cost_defaults_to_salary_over_22_days_of_8_hours(): void
    {
        $this->assertSame('12.50', $this->ali->hourlyCost()); // 2,200 ÷ 176
        $this->ali->employee->update(['hourly_cost' => 20]);
        $this->assertSame('20.00', $this->ali->fresh()->hourlyCost());
    }
}
