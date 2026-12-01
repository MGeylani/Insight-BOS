<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Advance;
use App\Models\Client;
use App\Models\Department;
use App\Models\DocumentSignature;
use App\Models\Employee;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Reimbursement;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorPayment;
use App\Services\Finance\InvoicePdf;
use App\Services\Signatures\DocumentSigner;
use Carbon\Carbon;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DocumentSignatureTest extends TestCase
{
    use RefreshDatabase;

    private User $fin;

    private Client $client;

    private Account $acc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class]);
        ExchangeRate::create(['currency_code' => 'TRY', 'date' => today(), 'rate' => 40]);
        $this->fin = $this->userWith([
            'finance.view' => 'all', 'finance.create' => 'all', 'finance.edit' => 'all', 'finance.delete' => 'all', 'finance.verify' => 'all',
            'crm.view' => 'all', 'crm.create' => 'all', 'crm.edit' => 'all',
        ]);
        $this->client = Client::factory()->create(['name' => 'منبر المنظمات']);
        $this->acc = Account::create(['name' => 'الصندوق', 'type' => 'cash', 'currency' => 'USD', 'opening_balance' => 5000, 'opening_date' => today()->subMonth()]);
    }

    private function publicMode(): void
    {
        Setting::put('signatures.public_verify', true);
    }

    private function invoice(float $amount = 1000, bool $issue = true): Invoice
    {
        $this->actingAs($this->fin)->post('/finance/invoices', [
            'client_id' => $this->client->id, 'title' => 'تصميم جناح المعرض', 'currency' => 'USD',
            'items' => [['name' => 'تصميم', 'quantity' => 2, 'unit_price' => $amount / 2]],
        ])->assertSessionHasNoErrors();
        $inv = Invoice::latest('id')->first();
        if ($issue) {
            $this->post("/finance/invoices/{$inv->id}/issue")->assertSessionHasNoErrors();
        }

        return $inv->fresh();
    }

    private function receipt(float $amount = 400): Payment
    {
        $this->actingAs($this->fin)->post('/finance/payments', [
            'client_id' => $this->client->id, 'account_id' => $this->acc->id, 'date' => today()->toDateString(), 'amount' => $amount, 'method' => 'cash',
        ])->assertSessionHasNoErrors();

        return Payment::latest('id')->first();
    }

    private function portal(Client $client): User
    {
        $u = User::factory()->create();
        $u->forceFill(['is_guest' => true, 'client_id' => $client->id])->save();

        return $u;
    }

    private function verify(User $u, string $code): TestResponse
    {
        return $this->actingAs($u)->get('/verify/'.$code)->assertOk();
    }

    public function test_issued_invoice_pdf_is_signed_and_a_reprint_keeps_its_code(): void
    {
        $draft = $this->invoice(600, issue: false);
        $this->actingAs($this->fin)->get("/finance/invoices/{$draft->id}/pdf")->assertOk();
        $this->assertSame(0, DocumentSignature::count()); // drafts are not signed

        $inv = $this->invoice(1000);
        $this->get("/finance/invoices/{$inv->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/finance/invoices/{$inv->id}/pdf")->assertOk();
        $sig = DocumentSignature::sole();
        $this->assertSame(['invoice', 'invoice', $inv->id, 1, $inv->number, 'client', $this->client->id],
            [$sig->kind, $sig->signable_type, $sig->signable_id, $sig->version, $sig->number, $sig->party_type, $sig->party_id]);
        $this->assertSame('1000.00', $sig->payload['amount']);
        $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{12}$/', $sig->code);
        $this->assertSame($this->fin->id, $sig->signed_by);

        // Paying the invoice changes its state, not what was printed: same code, still valid.
        $this->post('/finance/payments', ['client_id' => $this->client->id, 'account_id' => $this->acc->id, 'date' => today()->toDateString(),
            'amount' => 1000, 'method' => 'cash', 'allocations' => [['invoice_id' => $inv->id, 'amount' => 1000]]])->assertSessionHasNoErrors();
        InvoicePdf::render($inv->fresh());
        $this->assertSame(1, DocumentSignature::where('kind', 'invoice')->count());

        $this->verify($this->fin, $sig->code)->assertInertia(fn (Assert $a) => $a->component('Verify')
            ->where('result.found', true)->where('result.state', 'valid')->where('result.number', $inv->number)
            ->where('result.amount', '1000.00')->where('result.party', 'منبر المنظمات')->where('result.status.label', 'مدفوعة')
            ->where('result.signed_by', $this->fin->name)->where('result.link', "/finance/invoices/{$inv->id}"));
        $this->assertSame(1, $sig->fresh()->verify_count);
    }

    public function test_internal_mode_by_default_code_only_and_finance_management_verifies(): void
    {
        $inv = $this->invoice();
        $sig = DocumentSigner::sign($inv);
        $seal = DocumentSigner::seal($sig);
        $this->assertStringContainsString('وثيقة موقّعة رقمياً من', $seal);
        $this->assertStringContainsString($sig->formattedCode(), $seal);
        $this->assertStringNotContainsString('<barcode', $seal);
        $this->assertStringNotContainsString($sig->fingerprint(), $seal);

        // The page does not exist for anyone else, even finance without the verify permission or the client.
        $financeOnly = $this->userWith(['finance.view' => 'all']);
        $this->actingAs($financeOnly)->get('/verify')->assertNotFound();
        $this->get('/verify/'.$sig->code)->assertNotFound();
        $this->get('/dashboard')->assertInertia(fn (Assert $a) => $a->where('can_verify', false));
        $this->actingAs($this->portal($this->client))->get('/verify/'.$sig->code)->assertNotFound();
        $this->actingAs($this->fin)->get('/dashboard')->assertInertia(fn (Assert $a) => $a->where('can_verify', true));
        $this->verify($this->fin, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', true)->where('result.state', 'valid'));

        // Switched on from the company settings (system admin only).
        $this->actingAs($this->fin)->put('/settings/signatures', ['public_verify' => true])->assertForbidden();
        $this->actingAs($this->admin())->put('/settings/signatures', ['public_verify' => true])->assertSessionHasNoErrors();
        $this->assertTrue(DocumentSigner::publicVerification());
        $this->assertStringContainsString('<barcode', DocumentSigner::seal($sig));
        $this->verify($this->portal($this->client), $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', true));
    }

    public function test_statements_are_not_signed(): void
    {
        $this->invoice(1000);
        $this->actingAs($this->fin)->get("/finance/statements/{$this->client->id}/pdf")->assertOk();
        $this->assertSame(0, DocumentSignature::where('signable_type', 'client')->count());
    }

    public function test_verification_needs_login_and_is_scoped_to_the_people_concerned(): void
    {
        $this->publicMode();
        $inv = $this->invoice();
        $sig = DocumentSigner::sign($inv);

        auth()->logout();
        $this->get('/verify/'.$sig->code)->assertRedirect('/login');

        // Staff without finance, another client's portal, a guest: «not found», the same as a wrong code.
        $staff = $this->userWith(['tasks.view' => 'all']);
        $this->verify($staff, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', false));
        $this->verify($this->portal(Client::factory()->create()), $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', false));
        $this->verify($this->fin, 'ABCD-EFGH-JKMN')->assertInertia(fn (Assert $a) => $a->where('result.found', false));

        // The client's own portal account sees it, without who printed it.
        $this->verify($this->portal($this->client), $sig->code)->assertInertia(fn (Assert $a) => $a
            ->where('result.found', true)->where('result.state', 'valid')->where('result.signed_by', null)->where('result.link', '/portal/invoices')
            ->has('portal.client'));

        // Own-scope finance sees the invoices it owns only.
        $own = $this->userWith(['finance.view' => 'own']);
        $this->verify($own, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', false));
        $inv->forceFill(['owner_id' => $own->id])->save();
        $this->verify($own, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', true));

        // Typed codes: case, spaces and dashes do not matter.
        $typed = strtolower(implode(' ', str_split($sig->code, 4)));
        $this->actingAs($this->fin)->get('/verify?code='.urlencode($typed))->assertRedirect('/verify/'.$sig->code);
        $this->actingAs($this->fin)->get('/verify')->assertOk()->assertInertia(fn (Assert $a) => $a->where('result', null));
    }

    public function test_changed_superseded_and_tampered_documents_are_flagged(): void
    {
        $p = $this->receipt(400);
        $this->actingAs($this->fin)->get("/finance/payments/{$p->id}/pdf")->assertOk();
        $v1 = DocumentSignature::sole();
        $this->assertSame('receipt', $v1->kind);

        // The record changed behind the paper's back (no newer print): «changed», with what differs.
        DB::table('payments')->where('id', $p->id)->update(['amount' => 450]);
        $this->verify($this->fin, $v1->code)->assertInertia(fn (Assert $a) => $a->where('result.state', 'changed')
            ->where('result.changes.0.label', 'المبلغ')->where('result.changes.0.signed', '400.00 USD')->where('result.changes.0.now', '450.00 USD'));

        // Printed again: a new version with its own code; the first paper is now an older version.
        $this->get("/finance/payments/{$p->id}/pdf")->assertOk();
        $v2 = DocumentSignature::where('version', 2)->sole();
        $this->assertNotSame($v1->code, $v2->code);
        $this->verify($this->fin, $v1->code)->assertInertia(fn (Assert $a) => $a->where('result.state', 'superseded')->where('result.newer.version', 2));
        $this->verify($this->fin, $v2->code)->assertInertia(fn (Assert $a) => $a->where('result.state', 'valid'));

        // Someone edits the stored signature itself: caught by the HMAC.
        $payload = $v2->payload;
        $payload['amount'] = '45.00';
        DB::table('document_signatures')->where('id', $v2->id)->update(['payload' => json_encode($payload)]);
        $this->verify($this->fin, $v2->code)->assertInertia(fn (Assert $a) => $a->where('result.state', 'tampered'));

        // Reversing the receipt shows in its state.
        $this->post("/finance/payments/{$p->id}/reverse", ['reason' => 'خطأ'])->assertSessionHasNoErrors();
        $this->verify($this->fin, $v1->code)->assertInertia(fn (Assert $a) => $a->where('result.status.tone', 'red'));
    }

    public function test_a_new_app_key_reads_as_an_older_key_not_as_forgery(): void
    {
        $sig = DocumentSigner::sign($this->invoice(), by: $this->fin);
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->verify($this->fin, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.state', 'old_key'));
    }

    public function test_payout_vouchers_for_vendors_contractors_advances_and_reimbursements(): void
    {
        $this->publicMode();
        $vendor = Vendor::create(['name' => 'رامي المونتير', 'type' => 'freelancer']);
        $vp = VendorPayment::create(['number' => 'VP-2026-0001', 'vendor_id' => $vendor->id, 'account_id' => $this->acc->id, 'date' => today(),
            'amount' => 250, 'currency' => 'USD', 'fx_rate' => 1, 'method' => 'transfer', 'status' => 'posted', 'created_by' => $this->fin->id]);
        $own = $this->userWith(['finance.view' => 'own']);
        $this->actingAs($own)->get("/finance/vendor-payments/{$vp->id}/pdf")->assertForbidden();
        $this->actingAs($this->fin)->get("/finance/vendor-payments/{$vp->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $sig = DocumentSignature::where('kind', 'vendor_payment')->sole();
        $this->assertSame(['vendor', $vendor->id, '250.00'], [$sig->party_type, $sig->party_id, $sig->payload['amount']]);

        // The contractor linked to this vendor verifies it; another contractor does not.
        $rami = User::factory()->create();
        Employee::create(['user_id' => $rami->id, 'status' => 'active', 'employment_type' => 'freelancer', 'vendor_id' => $vendor->id]);
        $other = User::factory()->create();
        Employee::create(['user_id' => $other->id, 'status' => 'active', 'employment_type' => 'freelancer', 'vendor_id' => Vendor::create(['name' => 'آخر'])->id]);
        $this->verify($rami, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', true)->where('result.state', 'valid')->where('result.link', null));
        $this->verify($other, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', false));

        // Petty cash: the holder may verify it; a salary advance stays with finance.
        $emp = User::factory()->create();
        $petty = Advance::create(['number' => 'ADV-2026-0001', 'kind' => 'petty_cash', 'user_id' => $emp->id, 'account_id' => $this->acc->id, 'date' => today(),
            'amount' => 100, 'currency' => 'USD', 'fx_rate' => 1, 'status' => 'posted', 'created_by' => $this->fin->id]);
        $salary = Advance::create(['number' => 'ADV-2026-0002', 'kind' => 'salary_advance', 'repay_mode' => 'instalments', 'instalments' => 3, 'user_id' => $emp->id,
            'account_id' => $this->acc->id, 'date' => today(), 'amount' => 300, 'currency' => 'USD', 'fx_rate' => 1, 'status' => 'posted', 'created_by' => $this->fin->id]);
        $this->actingAs($this->fin)->get("/finance/advances/{$petty->id}/pdf")->assertOk();
        $this->get("/finance/advances/{$salary->id}/pdf")->assertOk();
        $this->actingAs($emp)->get("/finance/advances/{$petty->id}/pdf")->assertForbidden(); // printing is for finance
        $this->verify($emp, DocumentSignature::where('kind', 'advance')->sole()->code)->assertInertia(fn (Assert $a) => $a->where('result.found', true));
        $this->verify($emp, DocumentSignature::where('kind', 'salary_advance')->sole()->code)->assertInertia(fn (Assert $a) => $a->where('result.found', false));

        $r = Reimbursement::create(['user_id' => $emp->id, 'account_id' => $this->acc->id, 'date' => today(), 'amount' => 80, 'currency' => 'USD', 'fx_rate' => 1, 'status' => 'posted', 'created_by' => $this->fin->id]);
        $this->actingAs($this->fin)->get("/finance/reimbursements/{$r->id}/pdf")->assertOk();
        $rs = DocumentSignature::where('kind', 'reimbursement')->sole();
        $this->assertSame('RMB-'.today()->format('Y').'-'.str_pad((string) $r->id, 4, '0', STR_PAD_LEFT), $rs->number);

        // A reversed voucher: still authentic, its state says it was reversed.
        DB::table('vendor_payments')->where('id', $vp->id)->update(['status' => 'reversed']);
        $this->verify($this->fin, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.state', 'valid')->where('result.status.tone', 'red'));
    }

    public function test_payslips_are_signed_and_verified_by_finance_only(): void
    {
        $this->seed([ExpenseCategorySeeder::class, LeaveTypeSeeder::class]);
        $this->travelTo(Carbon::parse('2026-12-02 10:00'));
        $hr = $this->userWith(['payroll.view' => 'all', 'payroll.prepare' => 'all']);
        $gm = $this->userWith(['payroll.view' => 'all', 'payroll.approve' => 'all']);
        $pay = $this->userWith(['payroll.view' => 'all', 'payroll.pay' => 'all']);
        $ali = User::factory()->create(['name' => 'علي']);
        Employee::create(['user_id' => $ali->id, 'employee_no' => 'EMP-0007', 'status' => 'active', 'employment_type' => 'full_time', 'hire_date' => '2025-01-01',
            'department_id' => Department::create(['name' => 'التصميم'])->id, 'pay_type' => 'monthly', 'base_salary' => 2000, 'allowances' => 200, 'pay_currency' => 'USD']);
        $this->actingAs($gm)->put('/hr/payroll-settings', ['deduct_absence' => false, 'transfer_account_id' => $this->acc->id, 'cash_account_id' => $this->acc->id])->assertSessionHasNoErrors();
        $this->actingAs($hr)->post('/hr/payroll', ['month' => '2026-11'])->assertSessionHasNoErrors();
        $run = PayrollRun::sole();
        $this->post("/hr/payroll/{$run->id}/submit")->assertSessionHasNoErrors();
        $this->actingAs($gm)->post("/hr/payroll/{$run->id}/approve")->assertSessionHasNoErrors();

        $line = PayrollLine::sole();
        $this->publicMode();
        $this->actingAs($pay)->get("/hr/payroll/{$run->id}/payslips")->assertOk();
        $this->get("/hr/payroll/lines/{$line->id}/pdf")->assertOk();
        $sig = DocumentSignature::where('kind', 'payslip')->sole(); // the run's PDF and the single payslip share it
        $this->assertSame(['user', $ali->id, '2200.00', 'EMP-0007'], [$sig->party_type, $sig->party_id, $sig->payload['amount'], $sig->number]);

        $this->verify($pay, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.state', 'valid')
            ->where('result.status.label', 'معتمد، بانتظار التسليم')->where('result.link', '/hr/payroll/2026-11'));
        Setting::put('signatures.public_verify', false);
        // Internal mode: payroll access alone does not open the page; finance management needs payroll access for payslips.
        $this->actingAs($pay)->get('/verify/'.$sig->code)->assertNotFound();
        $this->verify($this->fin, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', false));
        $pay->syncPermissions(['payroll.view' => 'all', 'payroll.pay' => 'all', 'finance.verify' => 'all']);
        $this->verify($pay->fresh(), $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', true));

        $this->publicMode();
        $this->verify($ali, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', false)); // staff never see payslips
        $this->verify($hr, $sig->code)->assertInertia(fn (Assert $a) => $a->where('result.found', false));
    }
}
