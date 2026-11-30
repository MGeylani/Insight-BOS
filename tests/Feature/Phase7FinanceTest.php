<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Budget;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseAllocation;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ServiceCategory;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Finance\Budgets;
use App\Services\Finance\FinanceReports;
use App\Services\Finance\LaborCost;
use App\Services\Finance\Profitability;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Phase 7, step 4: invoice discount, who carries an expense, and what an hour costs in profitability. */
class Phase7FinanceTest extends TestCase
{
    use RefreshDatabase;

    private ExpenseCategory $print;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, ExpenseCategorySeeder::class]);
        $this->print = ExpenseCategory::where('name', 'طباعة')->first();
        $this->travelTo(Carbon::parse('2026-12-20 12:00'));
    }

    private function finance(): User
    {
        return $this->userWith(array_fill_keys(['finance.view', 'finance.create', 'finance.edit', 'finance.delete', 'finance.approve', 'finance.expense',
            'finance.export', 'finance.view_costs', 'projects.view', 'projects.manage_budget', 'crm.view'], 'all'));
    }

    private function expense(User $by, array $attrs): Expense
    {
        $this->actingAs($by)->post('/finance/expenses', $attrs + [
            'date' => today()->toDateString(), 'category_id' => $this->print->id, 'description' => 'x', 'amount' => 100, 'currency' => 'USD', 'paid_by' => 'employee',
        ])->assertSessionHasNoErrors();
        $e = Expense::latest('id')->first();
        Attachment::forceCreate(['attachable_type' => 'expense', 'attachable_id' => $e->id, 'name' => 'r.jpg', 'size' => 1, 'status' => 'uploaded']);

        return $e;
    }

    public function test_invoice_discount_is_shared_between_lines_by_value(): void
    {
        $fin = $this->finance();
        $client = Client::factory()->create();
        $taxed = ServiceCategory::create(['name' => 'تصميم', 'tax_rate' => 10]);
        $plain = ServiceCategory::create(['name' => 'طباعة', 'tax_rate' => 0]);
        $payload = [
            'client_id' => $client->id, 'title' => 'معرض STK', 'currency' => 'USD', 'discount_type' => 'percent', 'discount_value' => 10,
            'items' => [
                ['name' => 'هوية الجناح', 'quantity' => 1, 'unit_price' => 1000, 'discount_percent' => 20, 'service_category_id' => $taxed->id], // 800 after its own discount
                ['name' => 'مطبوعات', 'quantity' => 2, 'unit_price' => 100, 'service_category_id' => $plain->id], // 200
                ['name' => 'هدية', 'quantity' => 1, 'unit_price' => 0, 'service_category_id' => $plain->id],
            ],
        ];
        $this->actingAs($fin)->post('/finance/invoices', $payload)->assertSessionHasNoErrors();
        $inv = Invoice::with('items')->first();
        $this->assertSame(['80.00', '20.00', '0.00'], $inv->items->pluck('doc_discount')->all());
        $t = $inv->totals();
        $this->assertSame(1200.0, $t['subtotal']);
        $this->assertSame(300.0, $t['discount']);       // 200 on the line + 100 on the invoice
        $this->assertSame(100.0, $t['invoice_discount']);
        $this->assertSame(900.0, $t['net']);
        $this->assertSame(72.0, $t['tax']);             // 10% of 720, after the invoice discount
        $this->assertSame(972.0, $t['total']);

        // A fixed amount; thirds do not lose a cent.
        $this->put("/finance/invoices/{$inv->id}", ['discount_type' => 'amount', 'discount_value' => 100, 'items' => [
            ['name' => 'أ', 'quantity' => 1, 'unit_price' => 100], ['name' => 'ب', 'quantity' => 1, 'unit_price' => 100], ['name' => 'ج', 'quantity' => 1, 'unit_price' => 100],
        ]] + $payload)->assertSessionHasNoErrors();
        $inv = Invoice::with('items')->first();
        $this->assertSame(['33.33', '33.33', '33.34'], $inv->items->pluck('doc_discount')->all());
        $this->assertSame(200.0, $inv->totals()['total']);
        $this->put("/finance/invoices/{$inv->id}", ['discount_type' => 'percent', 'discount_value' => 150] + $payload)->assertSessionHasErrors('discount_value');

        // Issued: the total and the revenue carry the discount; the page and the PDF show it apart.
        $this->post("/finance/invoices/{$inv->id}/issue")->assertSessionHasNoErrors();
        $inv->refresh();
        $this->assertSame('200.00', $inv->total);
        $this->assertSame(200.0, Profitability::netUsd($inv));
        $this->get("/finance/invoices/{$inv->id}")->assertInertia(fn (Assert $a) => $a->where('invoice.totals.invoice_discount', 100)->where('invoice.items.0.net', 100)->where('invoice.discount_type', 'amount'));
        $this->get("/finance/invoices/{$inv->id}/pdf")->assertOk();
        // Without a discount nothing changes.
        $this->post('/finance/invoices', ['discount_value' => 0] + $payload)->assertSessionHasNoErrors();
        $this->assertNull(Invoice::latest('id')->first()->discount_type);
    }

    public function test_expense_is_carried_by_company_client_project_or_a_split(): void
    {
        $fin = $this->finance();
        $approver = $this->finance();
        $client = Client::factory()->create();
        $a = Project::factory()->create(['client_id' => $client->id]);
        $b = Project::factory()->create();
        $budget = Budget::create(['name' => 'ميزانية ب', 'project_id' => $b->id, 'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'alert_percent' => 80, 'created_by' => $fin->id]);
        $budget->lines()->create(['kind' => 'category', 'category_id' => $this->print->id, 'planned' => 1000]);

        // Entered on project A, approved as 60% A, 30% B, 10% company.
        $e = $this->expense($fin, ['project_id' => $a->id, 'amount' => 1000]);
        $url = "/finance/expenses/{$e->id}/approve";
        $this->actingAs($approver)->post($url, ['allocation' => [['project_id' => $a->id, 'percent' => 60], ['project_id' => $b->id, 'percent' => 30]]])->assertSessionHasErrors('allocation');
        $this->post($url, ['allocation' => [['project_id' => $a->id, 'percent' => 60], ['project_id' => $b->id, 'percent' => 30], ['percent' => 10]]])->assertSessionHasNoErrors();
        $this->assertSame(3, ExpenseAllocation::count());
        $this->assertSame($client->id, ExpenseAllocation::where('project_id', $a->id)->value('client_id'));
        $this->assertSame(600.0, Profitability::project($a)['expenses']);
        $this->assertSame(300.0, Profitability::project($b)['expenses']);
        $this->assertSame(300.0, Budgets::report($budget)['actual']);
        $rows = collect(FinanceReports::profitability('project', '2026-12-01', '2026-12-31')['rows'])->keyBy('id');
        $this->assertSame(600.0, $rows[$a->id]['expenses']);
        $this->assertSame(300.0, $rows[$b->id]['expenses']);
        $this->assertSame(600.0, collect(FinanceReports::profitability('client', '2026-12-01', '2026-12-31')['rows'])->firstWhere('id', $client->id)['expenses']);
        $this->get("/finance/expenses/{$e->id}")->assertInertia(fn (Assert $p) => $p->has('expense.carriers', 3)->where('expense.can.allocate', true)->has('carrierOptions.projects'));

        // Changed later to the company alone: no project carries it.
        $this->put("/finance/expenses/{$e->id}/allocation", ['allocation' => [['percent' => 100]]])->assertSessionHasNoErrors();
        $this->assertSame(0.0, Profitability::project($a)['expenses']);
        $this->assertSame(0.0, Budgets::report($budget)['actual']);
        // Back to as entered: no rows needed.
        $this->put("/finance/expenses/{$e->id}/allocation", ['allocation' => [['project_id' => $a->id, 'client_id' => $client->id, 'percent' => 100]]])->assertSessionHasNoErrors();
        $this->assertSame(0, ExpenseAllocation::count());
        $this->assertSame(1000.0, Profitability::project($a)['expenses']);

        // Approved without a choice: as before, its own project.
        $plain = $this->expense($fin, ['project_id' => $b->id, 'amount' => 50]);
        $this->actingAs($approver)->post("/finance/expenses/{$plain->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame(50.0, Profitability::project($b)['expenses']);
        $member = $this->userWith(['finance.expense' => 'own']);
        $this->actingAs($member)->put("/finance/expenses/{$e->id}/allocation", ['allocation' => [['percent' => 100]]])->assertForbidden();
    }

    public function test_hours_cost_the_months_salary_over_logged_hours(): void
    {
        $fin = $this->finance();
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $entry = fn (User $u, ?Project $p, string $at, int $minutes, ?float $rate = null) => TimeEntry::create([
            'user_id' => $u->id, 'project_id' => $p?->id, 'client_id' => $p?->client_id, 'started_at' => $at, 'ended_at' => Carbon::parse($at)->addMinutes($minutes), 'minutes' => $minutes, 'cost_rate' => $rate, 'source' => 'manual',
        ]);

        // 1,000 + 200 a month; in November she logged 100 hours: 60 on A, 20 on B, 20 internal.
        $designer = User::factory()->create();
        Employee::for($designer)->update(['pay_type' => 'monthly', 'base_salary' => 1000, 'allowances' => 200, 'pay_currency' => 'USD', 'hourly_cost' => 5]);
        $entry($designer, $a, '2026-11-05 09:00', 60 * 60, 5);
        $entry($designer, $b, '2026-11-10 09:00', 20 * 60, 5);
        $entry($designer, null, '2026-11-12 09:00', 20 * 60, 5);
        // A contractor paid by the hour keeps the rate stored on the entry.
        $freelancer = User::factory()->create();
        Employee::for($freelancer)->update(['pay_type' => 'hourly', 'base_salary' => 15, 'hourly_cost' => 15, 'employment_type' => 'freelancer']);
        $entry($freelancer, $a, '2026-11-06 09:00', 10 * 60, 15);

        // 1,200 / 100 h = 12 an hour: A = 60 x 12 + 10 x 15.
        $this->assertSame(870.0, Profitability::project($a)['labor']);
        $this->assertSame(240.0, Profitability::project($b)['labor']);
        $this->assertFalse(Profitability::project($a)['estimated']);
        $r = FinanceReports::profitability('project', '2026-11-01', '2026-11-30');
        $this->assertSame(870.0, collect($r['rows'])->firstWhere('id', $a->id)['labor']);
        $this->assertFalse($r['estimated']);
        $byPerson = collect(FinanceReports::profitability('employee', '2026-11-01', '2026-11-30')['rows'])->keyBy('id');
        $this->assertSame(1200.0, $byPerson[$designer->id]['labor']); // the whole month, idle time included
        $this->assertSame(150.0, $byPerson[$freelancer->id]['labor']);

        // The P&L keeps the stored rates (salaries are an expense there).
        $this->assertSame(650.0, FinanceReports::pnl('2026-11-01', '2026-11-30')['totals']['labor']['total']);

        // The running month is an estimate: few hours so far carry the whole salary.
        $entry($designer, $b, '2026-12-02 09:00', 10 * 60, 5);
        $this->assertTrue(FinanceReports::profitability('project', '2026-12-01', '2026-12-31')['estimated']);
        $this->assertTrue(Profitability::project($b)['estimated']);
        $this->assertSame(1440.0, Profitability::project($b)['labor']); // 240 + 1,200
        $this->assertSame(1200.0, LaborCost::total(TimeEntry::where('user_id', $designer->id)->whereDate('started_at', '>=', '2026-12-01')->get()));

        $this->actingAs($fin)->get("/projects/{$b->id}")->assertInertia(fn (Assert $p) => $p->where('profit.estimated', true)->where('profit.labor', 1440));
        $this->get('/finance/reports?type=profit&group=project&from=2026-11-01&to=2026-11-30')->assertInertia(fn (Assert $p) => $p->where('report.estimated', false)->where('report.totals.labor', 1110));
    }
}
