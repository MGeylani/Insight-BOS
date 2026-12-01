<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Advance;
use App\Models\Attachment;
use App\Models\Expense;
use App\Models\StorageConnection;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorPayment;
use App\Services\Finance\PayoutProofs;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use App\Http\Middleware\PreventDuplicateSubmit;
use Tests\TestCase;

class PayoutProofTest extends TestCase
{
    use RefreshDatabase;

    private User $fin;

    private Account $acc;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, ExpenseCategorySeeder::class]);
        $this->fin = $this->userWith(['finance.view' => 'all', 'finance.create' => 'all', 'finance.edit' => 'all', 'finance.delete' => 'all']);
        $this->acc = Account::create(['name' => 'البنك', 'type' => 'bank', 'currency' => 'USD', 'opening_balance' => 5000, 'opening_date' => today()->subMonth()]);
        $this->vendor = Vendor::create(['name' => 'مطبعة النور', 'type' => 'company']);
        Storage::fake('local');
        Http::fake(fn (HttpRequest $r) => match ($r->method()) {
            'PROPFIND' => Http::response('<multistatus/>', 207), 'MKCOL', 'PUT' => Http::response('', 201), 'HEAD' => Http::response('', 404),
            default => Http::response('', 204),
        });
    }

    private function connectStorage(array $types = []): void
    {
        StorageConnection::create(['provider' => 'wd_mycloud', 'status' => 'connected', 'is_active' => true, 'root_folder_name' => 'Insight BOS', 'max_upload_mb' => 20,
            'allowed_types' => $types, 'credentials' => ['base_url' => 'https://nas.test/dav', 'username' => 'bos', 'password' => 'p']]);
    }

    private function pay(array $extra = [])
    {
        return $this->actingAs($this->fin)->post("/finance/vendors/{$this->vendor->id}/pay", $extra + [
            'account_id' => $this->acc->id, 'date' => today()->toDateString(), 'amount' => 300, 'method' => 'transfer',
        ]);
    }

    public function test_payment_is_recorded_without_proof_and_flagged_until_one_is_attached(): void
    {
        $this->connectStorage();
        $this->pay()->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'أرفق إثبات الدفع'));
        $p = VendorPayment::sole();
        $this->assertSame(1, PayoutProofs::missingCount());

        $this->get('/finance')->assertInertia(fn (Assert $a) => $a->where('data.missing_proofs_count', 1)
            ->where('data.missing_proofs.0.number', $p->number)->where('data.missing_proofs.0.kind', 'دفعة مورد')
            ->where('data.unbilled.0.number', $p->number)->where('data.unbilled.0.amount', 300));
        $this->get("/finance/vendors/{$this->vendor->id}")->assertInertia(fn (Assert $a) => $a->where('payments.0.proofs', [])->where('can.attach', true));

        // Attached afterwards (the paper voucher filled in with the vendor, say).
        $this->post('/attachments', ['type' => 'vendor_payment', 'id' => $p->id, 'files' => [UploadedFile::fake()->image('voucher.jpg')]])->assertSessionHasNoErrors();
        $this->assertSame(0, PayoutProofs::missingCount());
        $this->get("/finance/vendors/{$this->vendor->id}")->assertInertia(fn (Assert $a) => $a->where('payments.0.proofs.0.name', 'voucher.jpg'));

        // A reversed payment is not «missing» any more. (Same form again: past the duplicate-submit window.)
        $this->travel(PreventDuplicateSubmit::SECONDS + 1)->seconds();
        $this->pay()->assertSessionHasNoErrors();
        $this->assertSame(1, PayoutProofs::missingCount());
        $this->post('/finance/vendor-payments/'.VendorPayment::latest('id')->first()->id.'/reverse', ['reason' => 'خطأ'])->assertSessionHasNoErrors();
        $this->assertSame(0, PayoutProofs::missingCount());
    }

    public function test_proof_uploaded_with_the_payment_and_a_refused_file_undoes_it(): void
    {
        // No storage connected: a proof cannot be kept, so nothing is recorded; without a proof the payment goes through.
        $this->pay(['proof' => UploadedFile::fake()->create('receipt.pdf', 100)])->assertSessionHasErrors('file');
        $this->assertSame(0, VendorPayment::count());

        $this->connectStorage(['pdf']);
        $this->pay(['proof' => UploadedFile::fake()->image('receipt.jpg')])->assertSessionHasErrors('file');
        $this->assertSame(0, VendorPayment::count());

        $this->pay(['proof' => UploadedFile::fake()->create('receipt.pdf', 100)])->assertSessionHasNoErrors();
        $this->assertSame(1, Attachment::where('attachable_type', 'vendor_payment')->count());
        $this->assertSame(0, PayoutProofs::missingCount());

        // Advances and reimbursements take the same proof.
        $emp = User::factory()->create();
        $this->post('/finance/advances', ['user_id' => $emp->id, 'kind' => 'petty_cash', 'account_id' => $this->acc->id, 'date' => today()->toDateString(),
            'amount' => 100, 'proof' => UploadedFile::fake()->create('signed-voucher.pdf', 50)])->assertSessionHasNoErrors();
        $adv = Advance::sole();
        $this->get("/finance/advances/{$adv->id}")->assertInertia(fn (Assert $a) => $a->where('proofs.0.name', 'signed-voucher.pdf'));

        $e = (new Expense)->forceFill(['status' => 'approved', 'number' => 'EXP-2026-0099', 'date' => today(), 'description' => 'تاكسي', 'amount' => 20, 'currency' => 'USD', 'fx_rate' => 1, 'paid_by' => 'employee',
            'user_id' => $emp->id, 'created_by' => $emp->id, 'category_id' => \App\Models\ExpenseCategory::first()->id]);
        $e->save();
        $this->post('/finance/reimbursements', ['user_id' => $emp->id, 'account_id' => $this->acc->id, 'date' => today()->toDateString(), 'expense_ids' => [$e->id]])
            ->assertSessionHasNoErrors();
        $this->get('/finance/reimbursements')->assertInertia(fn (Assert $a) => $a->where('recent.0.proofs', [])->has('recent.0.number'));
        $this->assertSame(1, PayoutProofs::missingCount());
    }

    public function test_only_finance_with_scope_all_sees_and_attaches_proofs(): void
    {
        $this->connectStorage();
        $this->pay()->assertSessionHasNoErrors();
        $p = VendorPayment::sole();
        $file = fn () => ['type' => 'vendor_payment', 'id' => $p->id, 'files' => [UploadedFile::fake()->image('r.jpg')]];

        $this->actingAs($this->userWith(['finance.view' => 'own', 'finance.create' => 'own']))->post('/attachments', $file())->assertForbidden();
        $viewer = $this->userWith(['finance.view' => 'all']);
        $this->actingAs($viewer)->post('/attachments', $file())->assertForbidden();
        $this->actingAs($this->fin)->post('/attachments', $file())->assertSessionHasNoErrors();
        $a = Attachment::sole();
        $this->actingAs($this->userWith(['finance.expense' => 'own']))->get("/attachments/{$a->id}/open")->assertForbidden();
    }
}
