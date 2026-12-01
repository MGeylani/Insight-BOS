<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventDuplicateSubmit;
use App\Models\Account;
use App\Models\Advance;
use App\Models\AdvanceRequest;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractSchedule;
use App\Models\Deliverable;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\NumberSequence;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PayrollAdjustment;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Project;
use App\Models\Reimbursement;
use App\Models\Setting;
use App\Models\StorageConnection;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorPayment;
use App\Services\Finance\Expenses;
use App\Services\Finance\Invoices;
use App\Services\Finance\Payables;
use App\Services\Finance\Payments;
use App\Services\Hr\AdvanceRequests;
use App\Services\Hr\Payroll;
use App\Services\Portal\Deliverables;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Phase 11: one-time money operations run once. Two kinds of test per operation:
 *  - «stale twin»: two copies of the same record loaded before either acts (what two requests at the same moment
 *    hold); the second must fail after the first, because the status is checked again under the row lock;
 *  - «double submit»: the same form posted twice in a row records one row (the `once` middleware).
 */
class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private User $fin;

    private Account $usd;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, ExpenseCategorySeeder::class]);
        ExchangeRate::create(['currency_code' => 'TRY', 'date' => today(), 'rate' => 40]);
        $this->fin = $this->userWith(array_fill_keys([
            'finance.view', 'finance.create', 'finance.edit', 'finance.delete', 'finance.approve', 'finance.expense', 'crm.view',
        ], 'all'));
        $this->usd = Account::create(['name' => 'صندوق', 'type' => 'cash', 'currency' => 'USD', 'opening_balance' => 10000, 'opening_date' => today()->subMonth(), 'is_active' => true]);
        $this->client = Client::factory()->create();
    }

    // ── Invoices ─────────────────────────────────────────────────────────

    public function test_issuing_an_invoice_twice_takes_one_number(): void
    {
        $inv = $this->draft(500);
        [$a, $b] = [Invoice::find($inv->id), Invoice::find($inv->id)];

        Invoices::issue($a, $this->fin);
        $this->assertFails(fn () => Invoices::issue($b, $this->fin), 'الفاتورة صادرة مسبقاً.');

        $this->assertSame(1, NumberSequence::where('type', 'invoice')->value('last_number'));
        $this->assertSame($a->number, $inv->fresh()->number);

        // Over HTTP: the second click says so and changes nothing.
        $this->actingAs($this->fin)->post("/finance/invoices/{$inv->id}/issue")->assertSessionHasErrors('status');
        $this->assertSame(1, NumberSequence::where('type', 'invoice')->value('last_number'));
    }

    public function test_cancelling_twice_and_cancel_against_a_payment(): void
    {
        $inv = $this->issued(500);
        [$a, $b] = [Invoice::find($inv->id), Invoice::find($inv->id)];
        Invoices::cancel($a, 'خطأ');
        $this->assertFails(fn () => Invoices::cancel($b, 'خطأ'), 'يمكن إلغاء الفواتير الصادرة فقط.');

        // A payment recorded after the page loaded blocks the cancel (the stale copy still shows nothing paid).
        $inv2 = $this->issued(300);
        $stale = Invoice::find($inv2->id);
        $this->receipt(300, [['invoice_id' => $inv2->id, 'amount' => 300]]);
        $this->assertFails(fn () => Invoices::cancel($stale, 'خطأ'), 'على الفاتورة دفعات مسجّلة. اعكس الدفعات أو ردّها أولاً.');
        $this->assertSame('issued', $inv2->fresh()->status);
    }

    public function test_one_draft_per_approved_deliverable(): void
    {
        $contract = Contract::factory()->create(['client_id' => $this->client->id, 'status' => 'active']);
        $schedule = ContractSchedule::create(['contract_id' => $contract->id, 'kind' => 'payment', 'title' => 'الدفعة الثانية', 'amount' => 700, 'status' => 'pending', 'due_date' => today()]);
        $project = Project::factory()->create(['client_id' => $this->client->id]);
        $del = Deliverable::create(['project_id' => $project->id, 'client_id' => $this->client->id, 'contract_schedule_id' => $schedule->id, 'title' => 'التصاميم']);
        Setting::put('portal.invoice_on_approval', true);

        $first = Deliverables::invoiceOnApproval(Deliverable::find($del->id));
        $second = Deliverables::invoiceOnApproval(Deliverable::find($del->id));

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame(1, Invoice::count());
        $this->assertSame($first->id, $schedule->fresh()->invoice_id);
    }

    // ── Receipts ─────────────────────────────────────────────────────────

    public function test_same_receipt_posted_twice_is_recorded_once(): void
    {
        $inv = $this->issued(1000);
        $form = ['client_id' => $this->client->id, 'account_id' => $this->usd->id, 'date' => today()->toDateString(), 'amount' => 400, 'method' => 'cash',
            'allocations' => [['invoice_id' => $inv->id, 'amount' => 400]]];

        $this->actingAs($this->fin)->post('/finance/payments', $form)->assertSessionHasNoErrors();
        $this->post('/finance/payments', $form)->assertSessionHas('error', fn ($m) => str_contains($m, 'لم يُكرَّر'));

        $this->assertSame(1, Payment::count());
        $this->assertSame(400.0, $inv->fresh()->paidAmount());
        $this->assertSame(1, NumberSequence::where('type', 'receipt')->value('last_number'));

        // A different amount is a different receipt; the same one again after the window is allowed.
        $this->post('/finance/payments', ['amount' => 100, 'allocations' => []] + $form)->assertSessionHasNoErrors();
        $this->travel(PreventDuplicateSubmit::SECONDS + 1)->seconds();
        $this->post('/finance/payments', ['allocations' => []] + $form)->assertSessionHasNoErrors();
        $this->assertSame(3, Payment::count());
    }

    public function test_failed_submit_can_be_sent_again_at_once(): void
    {
        $form = ['client_id' => $this->client->id, 'account_id' => $this->usd->id, 'date' => today()->addDay()->toDateString(), 'amount' => 50, 'method' => 'cash'];
        $this->actingAs($this->fin)->post('/finance/payments', $form)->assertSessionHasErrors('date');
        $this->post('/finance/payments', $form)->assertSessionHasErrors('date'); // not «already sent»
        $this->post('/finance/payments', ['date' => today()->toDateString()] + $form)->assertSessionHasNoErrors();
        $this->assertSame(1, Payment::count());
        // JSON callers get 409 on a duplicate.
        $this->postJson('/finance/payments', ['date' => today()->toDateString()] + $form)->assertStatus(409);
        $this->assertSame(1, Payment::count());
    }

    public function test_settling_and_refunding_from_two_tabs_cannot_overdraw(): void
    {
        $inv = $this->issued(1000);
        $other = $this->issued(1000);
        $p = $this->receipt(600);

        // Two tabs settle the whole receipt on two invoices.
        [$a, $b] = [Payment::find($p->id), Payment::find($p->id)];
        Payments::allocate($a, Invoice::find($inv->id), 600, null, $this->fin->id);
        $this->assertFails(fn () => Payments::allocate($b, Invoice::find($other->id), 600, null, $this->fin->id), 'مجموع التسويات يتجاوز غير المسوّى من السند (0 USD).');
        $this->assertSame(1, PaymentAllocation::count());

        // Two tabs refund the whole unallocated part of a second receipt.
        $q = $this->receipt(200);
        [$a, $b] = [Payment::find($q->id), Payment::find($q->id)];
        Payments::refund($a, ['amount' => 200], $this->fin->id);
        $this->assertFails(fn () => Payments::refund($b, ['amount' => 200], $this->fin->id), 'يُرد من غير المسوّى فقط (0 USD). فك تسوية الفاتورة أولاً إن لزم.');
        $this->assertSame(1, Payment::where('kind', 'refund')->count());

        // Reversing twice.
        $refund = Payment::where('kind', 'refund')->first();
        Payments::reverse($refund, 'خطأ', $this->fin->id);
        $this->assertFails(fn () => Payments::reverse(Payment::find($refund->id)->setRawAttributes(['status' => 'posted'] + $refund->getAttributes()), 'خطأ', $this->fin->id), 'السند معكوس مسبقاً.');
    }

    // ── Vendors, reimbursements, advances ───────────────────────────────

    public function test_vendor_payment_once_and_bill_settled_once(): void
    {
        $vendor = Vendor::create(['name' => 'مطبعة الشرق']);
        $form = ['account_id' => $this->usd->id, 'date' => today()->toDateString(), 'amount' => 250, 'method' => 'cash'];
        $this->actingAs($this->fin)->post("/finance/vendors/{$vendor->id}/pay", $form)->assertSessionHasNoErrors();
        $this->post("/finance/vendors/{$vendor->id}/pay", $form);
        $this->assertSame(1, VendorPayment::count());

        // A credit bill of 250, settled from the payment in two tabs.
        $bill = $this->expense(['paid_by' => 'credit', 'vendor_id' => $vendor->id, 'amount' => 250, 'status' => 'approved']);
        $p = VendorPayment::first();
        $p2 = VendorPayment::create(['vendor_id' => $vendor->id, 'account_id' => $this->usd->id, 'currency' => 'USD', 'fx_rate' => 1, 'date' => today(), 'amount' => 250, 'method' => 'cash', 'status' => 'posted', 'number' => 'VP-X', 'created_by' => $this->fin->id]);
        [$b1, $b2] = [Expense::find($bill->id), Expense::find($bill->id)];
        Payables::allocateBill($p, $b1, 250);
        $this->assertFails(fn () => Payables::allocateBill($p2, $b2, 250), "المبلغ على {$bill->number} يتجاوز المستحق منها (0 USD).");

        // Reversing twice.
        [$a, $b] = [VendorPayment::find($p->id), VendorPayment::find($p->id)];
        Payables::reverseVendorPayment($a, 'خطأ', $this->fin->id);
        $this->assertFails(fn () => Payables::reverseVendorPayment($b, 'خطأ', $this->fin->id), 'الدفعة معكوسة مسبقاً.');
    }

    public function test_reimbursing_the_same_expenses_twice(): void
    {
        $emp = User::factory()->create();
        $e = $this->expense(['paid_by' => 'employee', 'user_id' => $emp->id, 'amount' => 80, 'status' => 'approved']);

        Payables::reimburse($emp->id, $this->usd->id, today()->toDateString(), [$e->id], null, $this->fin->id);
        $this->assertFails(fn () => Payables::reimburse($emp->id, $this->usd->id, today()->toDateString(), [$e->id], null, $this->fin->id),
            'اختر مصروفات معتمدة دفعها هذا الموظف ولم تُعوَّض بعد.');
        $this->assertSame(1, Reimbursement::count());

        $r = Reimbursement::first();
        [$a, $b] = [Reimbursement::find($r->id), Reimbursement::find($r->id)];
        Payables::reverseReimbursement($a);
        $this->assertFails(fn () => Payables::reverseReimbursement($b), 'التعويض معكوس مسبقاً.');
    }

    public function test_advance_given_once_returned_within_balance_and_reversed_once(): void
    {
        $emp = User::factory()->create();
        $form = ['user_id' => $emp->id, 'kind' => 'petty_cash', 'account_id' => $this->usd->id, 'date' => today()->toDateString(), 'amount' => 300];
        $this->actingAs($this->fin)->post('/finance/advances', $form);
        $this->post('/finance/advances', $form);
        $this->assertSame(1, Advance::count());

        $adv = Advance::first();
        [$a, $b] = [Advance::find($adv->id), Advance::find($adv->id)];
        Payables::returnAdvance($a, ['amount' => 300, 'account_id' => $this->usd->id], $this->fin->id);
        $this->assertFails(fn () => Payables::returnAdvance($b, ['amount' => 300, 'account_id' => $this->usd->id], $this->fin->id), 'المتبقي في العهدة 0 USD.');

        $adv2 = Payables::giveAdvance(['amount' => 50] + $form, $this->fin->id);
        [$a, $b] = [Advance::find($adv2->id), Advance::find($adv2->id)];
        Payables::reverseAdvance($a);
        $this->assertFails(fn () => Payables::reverseAdvance($b), 'على العهدة مصروفات أو مرتجعات؛ لا تُعكس.');
    }

    public function test_two_expenses_cannot_overspend_one_petty_cash_advance(): void
    {
        config(['finance.expense_receipt_required' => false]);
        $emp = User::factory()->create();
        $adv = Payables::giveAdvance(['user_id' => $emp->id, 'kind' => 'petty_cash', 'account_id' => $this->usd->id, 'date' => today()->toDateString(), 'amount' => 100], $this->fin->id);
        $e1 = $this->expense(['paid_by' => 'advance', 'advance_id' => $adv->id, 'user_id' => $emp->id, 'amount' => 70, 'status' => 'pending']);
        $e2 = $this->expense(['paid_by' => 'advance', 'advance_id' => $adv->id, 'user_id' => $emp->id, 'amount' => 70, 'status' => 'pending']);
        [$x, $y] = [Expense::with('advance')->find($e1->id), Expense::with('advance')->find($e2->id)]; // both see 100 left

        Expenses::approve($x, $this->fin);
        $this->assertFails(fn () => Expenses::approve($y, $this->fin), 'المتبقي في العهدة 30 USD لا يكفي. سجّل الفرق كمصروف من الموظف.');

        // Approving the same expense twice.
        $e3 = $this->expense(['paid_by' => 'company', 'amount' => 20, 'status' => 'pending', 'user_id' => $emp->id]);
        [$a, $b] = [Expense::find($e3->id), Expense::find($e3->id)];
        Expenses::approve($a, $this->fin);
        $this->assertFailsWithStatus(fn () => Expenses::approve($b, $this->fin), 403);
        $this->assertFailsWithStatus(fn () => Expenses::reject(Expense::find($e3->id), $this->fin, 'لا'), 403);
        $this->assertSame('approved', $e3->fresh()->status);
    }

    public function test_salary_advance_request_approved_once(): void
    {
        $emp = User::factory()->create();
        $req = AdvanceRequest::create(['user_id' => $emp->id, 'amount' => 200, 'repay_mode' => 'once']);
        $req->forceFill(['status' => 'pending'])->save();
        [$a, $b] = [AdvanceRequest::find($req->id), AdvanceRequest::find($req->id)];

        AdvanceRequests::approve($a, $this->fin, $this->usd->id, today()->toDateString());
        $this->assertFails(fn () => AdvanceRequests::approve($b, $this->fin, $this->usd->id, today()->toDateString()), 'الطلب ليس بانتظار الاعتماد.');
        $this->assertFails(fn () => AdvanceRequests::reject(AdvanceRequest::find($req->id)->setRawAttributes(['status' => 'pending'] + $req->fresh()->getAttributes()), $this->fin, 'لا'), 'الطلب ليس بانتظار الاعتماد.');
        $this->assertSame(1, Advance::where('kind', 'salary_advance')->count());
    }

    // ── Payroll ─────────────────────────────────────────────────────────

    public function test_payroll_steps_and_handover_run_once(): void
    {
        [$run, $hr, $gm, $pay, $ali] = $this->payrollRun();

        // Submit / approve twice from stale copies.
        [$a, $b] = [PayrollRun::find($run->id), PayrollRun::find($run->id)];
        Payroll::submit($a, $hr);
        $this->assertFails(fn () => Payroll::submit($b, $hr), 'الكشف بانتظار الاعتماد؛ لا يمكن هذا الإجراء الآن.');
        [$a, $b] = [PayrollRun::find($run->id), PayrollRun::find($run->id)];
        Payroll::approve($a, $gm);
        $this->assertFails(fn () => Payroll::approve($b, $gm), 'الكشف معتمد؛ لا يمكن هذا الإجراء الآن.');

        // Hand the same salary over twice (stale line copies).
        $line = PayrollLine::where('payroll_run_id', $run->id)->where('user_id', $ali->id)->firstOrFail();
        [$l1, $l2] = [PayrollLine::find($line->id), PayrollLine::find($line->id)];
        $data = ['date' => today()->toDateString(), 'payment_method' => 'cash', 'account_id' => $this->usd->id];
        Payroll::deliver($l1, $pay, $data, UploadedFile::fake()->image('signed.jpg'));
        // Ali was the only one left, so the first handover also closed the run; the second finds it closed.
        $this->assertFails(fn () => Payroll::deliver($l2, $pay, $data, UploadedFile::fake()->image('signed.jpg')), 'الكشف مُسلَّم بالكامل؛ لا يمكن هذا الإجراء الآن.');
        $this->assertSame(1, Expense::where('payroll_run_id', $run->id)->where('status', 'approved')->count());
        $this->assertSame('paid', $run->fresh()->status);

        // The same handover form twice over HTTP after an undo: one expense.
        Payroll::undeliver(PayrollLine::find($line->id), $pay, 'خطأ');
        $this->assertFails(fn () => Payroll::undeliver(PayrollLine::find($line->id), $pay, 'خطأ'), 'لم يُسلَّم هذا الراتب بعد.');
        $file = UploadedFile::fake()->image('signed2.jpg');
        $this->actingAs($pay)->post("/hr/payroll/lines/{$line->id}/deliver", $data + ['proof' => $file])->assertSessionHasNoErrors();
        $this->post("/hr/payroll/lines/{$line->id}/deliver", $data + ['proof' => $file]);
        $this->assertSame(1, Expense::where('payroll_run_id', $run->id)->where('status', 'approved')->count());
    }

    public function test_bonus_posted_twice_is_added_once(): void
    {
        [$run, $hr, , , $ali] = $this->payrollRun();
        $form = ['user_id' => $ali->id, 'month' => $run->period->format('Y-m'), 'kind' => 'bonus', 'amount' => 150, 'reason' => 'حملة ULFED'];
        $this->actingAs($hr)->post('/hr/payroll/adjustments', $form)->assertSessionHasNoErrors();
        $this->post('/hr/payroll/adjustments', $form);
        $this->assertSame(1, PayrollAdjustment::count());
    }

    // ── helpers ─────────────────────────────────────────────────────────

    private function draft(float $amount): Invoice
    {
        return Invoices::saveDraft(new Invoice(['created_by' => $this->fin->id]), [
            'client_id' => $this->client->id, 'title' => 'خدمات', 'currency' => 'USD',
        ], [['name' => 'بند', 'quantity' => 1, 'unit_price' => $amount]]);
    }

    private function issued(float $amount): Invoice
    {
        return Invoices::issue($this->draft($amount), $this->fin)->fresh();
    }

    private function receipt(float $amount, array $allocations = []): Payment
    {
        return Payments::receive(['client_id' => $this->client->id, 'account_id' => $this->usd->id, 'date' => today()->toDateString(), 'amount' => $amount, 'method' => 'cash'],
            $allocations, $this->fin->id);
    }

    private function expense(array $attrs): Expense
    {
        $owner = $attrs['user_id'] ?? User::factory()->create()->id;
        $e = new Expense($attrs + [
            'date' => today(), 'category_id' => ExpenseCategory::first()->id, 'description' => 'مصروف', 'currency' => 'USD', 'fx_rate' => 1,
            'user_id' => $owner, 'created_by' => $owner, // not the approver: nobody approves their own expense
        ]);
        $e->number = 'EXP-'.uniqid();
        $e->status = $attrs['status'];
        $e->save();

        return $e;
    }

    /** @return array{PayrollRun, User, User, User, User} a draft November run with one employee, storage connected for the proofs */
    private function payrollRun(): array
    {
        $this->seed(LeaveTypeSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-02 10:00'));
        $hr = $this->userWith(['payroll.view' => 'all', 'payroll.prepare' => 'all']);
        $gm = $this->userWith(['payroll.view' => 'all', 'payroll.approve' => 'all']);
        $pay = $this->userWith(['payroll.view' => 'all', 'payroll.pay' => 'all']);
        $ali = User::factory()->create(['name' => 'علي']);
        Employee::create(['user_id' => $ali->id, 'status' => 'active', 'employment_type' => 'full_time', 'hire_date' => '2025-01-01',
            'department_id' => Department::create(['name' => 'التصميم'])->id, 'pay_type' => 'monthly', 'base_salary' => 1000, 'allowances' => 0, 'pay_currency' => 'USD']);
        $this->actingAs($gm)->put('/hr/payroll-settings', ['deduct_absence' => false, 'transfer_account_id' => $this->usd->id, 'cash_account_id' => $this->usd->id])->assertSessionHasNoErrors();
        Storage::fake('local');
        Http::fake(fn (HttpRequest $r) => match ($r->method()) {
            'PROPFIND' => Http::response('<multistatus/>', 207), 'MKCOL', 'PUT' => Http::response('', 201), 'HEAD' => Http::response('', 404),
            default => Http::response('', 204),
        });
        StorageConnection::create(['provider' => 'wd_mycloud', 'status' => 'connected', 'is_active' => true, 'root_folder_name' => 'Insight BOS', 'max_upload_mb' => 20,
            'credentials' => ['base_url' => 'https://nas.test/dav', 'username' => 'bos', 'password' => 'p']]);
        $this->actingAs($hr)->post('/hr/payroll', ['month' => '2026-11'])->assertSessionHasNoErrors();

        return [PayrollRun::latest('id')->first(), $hr, $gm, $pay, $ali];
    }

    private function assertFails(callable $fn, string $message): void
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertContains($message, collect($e->errors())->flatten()->all(), 'Got: '.json_encode($e->errors(), JSON_UNESCAPED_UNICODE));

            return;
        }
        $this->fail("Expected the second run to fail with «{$message}».");
    }

    private function assertFailsWithStatus(callable $fn, int $status): void
    {
        try {
            $fn();
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());

            return;
        }
        $this->fail("Expected HTTP $status.");
    }
}
