<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractSchedule;
use App\Models\DocumentSignature;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Quote;
use App\Models\ServiceCategory;
use App\Models\Account;
use App\Models\Task;
use App\Models\TaskList;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Finance\Invoices;
use App\Services\Finance\Profitability;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 11: the agency's whole money path, through the same pages people use, each step by the person whose job it is:
 * a lead → client and opportunity → quote issued and accepted → contract issued and signed (opportunity won)
 * → project from the contract → a task with time logged → invoice for the first instalment, issued → receipt that
 * pays it → the instalment done, the client's balance, the project's profitability and the finance dashboard agree.
 */
class FullCycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_from_lead_to_payment(): void
    {
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, ExpenseCategorySeeder::class, TaskSeeder::class]);
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));
        $category = ServiceCategory::create(['name' => 'تصميم', 'tax_rate' => 0]);

        $sales = $this->userWith(['crm.view' => 'all', 'crm.create' => 'all', 'crm.edit' => 'all', 'crm.convert' => 'all']);
        $pm = $this->userWith(['crm.view' => 'all', 'projects.view' => 'all', 'projects.create' => 'all', 'projects.edit' => 'all',
            'tasks.view' => 'all', 'tasks.create' => 'all', 'tasks.edit' => 'all', 'tasks.assign' => 'all']);
        $designer = $this->userWith(['tasks.view' => 'own', 'tasks.edit' => 'own', 'tasks.track_time' => 'own']);
        $accountant = $this->userWith(array_fill_keys(['finance.view', 'finance.create', 'finance.edit', 'finance.view_costs', 'crm.view', 'projects.view'], 'all'));
        $bank = Account::create(['name' => 'البنك', 'type' => 'bank', 'currency' => 'USD', 'opening_balance' => 0, 'opening_date' => '2026-11-01', 'is_active' => true]);

        // 1. Sales: a lead, converted into a client with an opportunity.
        $this->actingAs($sales)->post('/crm/leads', ['name' => 'سارة', 'company_name' => 'ULFED', 'email' => 'sara@ulfed.test', 'source' => 'website', 'expected_value' => 4000])
            ->assertSessionHasNoErrors();
        $lead = Lead::firstOrFail();
        $this->post("/crm/leads/{$lead->id}/convert", [
            'contact' => ['job_title' => 'مديرة التواصل'],
            'create_opportunity' => true,
            'opportunity' => ['title' => 'مواد معرض STK Fuarı', 'amount' => 4000, 'currency' => 'USD', 'stage' => 'proposal'],
        ])->assertSessionHasNoErrors();
        $client = Client::where('name', 'ULFED')->firstOrFail();
        $opp = Opportunity::firstOrFail();
        $this->assertSame('converted', $lead->fresh()->stage);
        $this->assertSame($client->id, $opp->client_id);

        // 2. A quote for the opportunity, issued and accepted by the client.
        $this->post('/crm/quotes', [
            'client_id' => $client->id, 'opportunity_id' => $opp->id, 'title' => 'تصميم مواد المعرض', 'currency' => 'USD', 'valid_until' => '2026-12-20',
            'items' => [['name' => 'تصميم الجناح والمطبوعات', 'quantity' => 1, 'unit_price' => 4000, 'service_category_id' => $category->id]],
        ])->assertSessionHasNoErrors();
        $quote = Quote::firstOrFail();
        $this->post("/crm/quotes/{$quote->id}/issue")->assertSessionHasNoErrors();
        $this->post("/crm/quotes/{$quote->id}/accept")->assertSessionHasNoErrors();
        $this->assertSame('accepted', $quote->fresh()->status);

        // 3. The contract: two payments; issued, then signed → the opportunity is won.
        $this->post('/crm/contracts', [
            'type' => 'project', 'client_id' => $client->id, 'opportunity_id' => $opp->id, 'quote_id' => $quote->id, 'title' => 'عقد مواد معرض STK Fuarı',
            'currency' => 'USD', 'value' => 4000, 'start_date' => '2026-12-01', 'scope' => 'تصميم الجناح والمطبوعات',
            'schedule' => [
                ['kind' => 'payment', 'title' => 'دفعة مقدمة 50%', 'due_date' => '2026-12-01', 'amount' => 2000],
                ['kind' => 'milestone', 'title' => 'تسليم التصاميم', 'due_date' => '2026-12-15'],
                ['kind' => 'payment', 'title' => 'الدفعة النهائية', 'due_date' => '2026-12-31', 'amount' => 2000],
            ],
        ])->assertSessionHasNoErrors();
        $contract = Contract::firstOrFail();
        $this->post("/crm/contracts/{$contract->id}/issue")->assertSessionHasNoErrors();
        $this->post("/crm/contracts/{$contract->id}/sign", ['signed_on' => '2026-12-01', 'client_signatory' => 'سارة'])->assertSessionHasNoErrors();
        $this->assertSame('active', $contract->fresh()->status);
        $this->assertSame('won', $opp->fresh()->stage);

        // 4. The project manager opens the project from the contract; its task lists come with it.
        $this->actingAs($pm)->post('/projects', [
            'name' => 'STK Fuarı 2026', 'type' => 'exhibition', 'template' => null, 'client_id' => $client->id, 'contract_id' => $contract->id, 'manager_id' => $pm->id,
            'status' => 'active', 'currency' => 'USD', 'budget' => 4000, 'start_date' => '2026-12-01', 'due_date' => '2026-12-31', 'members' => [['user_id' => $designer->id, 'role' => 'مصمم']],
        ])->assertSessionHasNoErrors();
        $project = Project::firstOrFail();
        $this->assertSame($contract->id, $project->contract_id);
        $list = TaskList::where('project_id', $project->id)->firstOrFail();

        // 5. A task for the designer, who logs three hours on it.
        $this->post('/tasks', ['title' => 'تصميم الجناح', 'task_list_id' => $list->id])->assertSessionHasNoErrors();
        $task = Task::firstOrFail();
        $this->patch("/tasks/{$task->id}", ['assignees' => [$designer->id]])->assertSessionHasNoErrors();
        $this->actingAs($designer)->post('/time-entries', ['task_id' => $task->id, 'date' => '2026-12-01', 'minutes' => 180])->assertSessionHasNoErrors();
        $this->assertSame(180, (int) TimeEntry::where('project_id', $project->id)->sum('minutes'));

        // 6. The accountant invoices the first instalment and issues it.
        $first = ContractSchedule::where('contract_id', $contract->id)->where('kind', 'payment')->orderBy('due_date')->firstOrFail();
        $this->actingAs($accountant)->get("/finance/invoices/create?contract_id={$contract->id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('form.items.0.contract_schedule_id', $first->id));
        $this->post('/finance/invoices', [
            'client_id' => $client->id, 'contract_id' => $contract->id, 'project_id' => $project->id, 'title' => 'الدفعة المقدمة — STK Fuarı', 'currency' => 'USD',
            'items' => [Invoices::scheduleLine($contract, $first)],
        ])->assertSessionHasNoErrors();
        $invoice = Invoice::firstOrFail();
        $this->post("/finance/invoices/{$invoice->id}/issue")->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(['issued', 'INV-2026-0001', 2000.0], [$invoice->status, $invoice->number, (float) $invoice->total]);
        $this->assertSame($invoice->id, $first->fresh()->invoice_id);

        // Its PDF carries a digital signature.
        $this->get("/finance/invoices/{$invoice->id}/pdf")->assertOk();
        $this->assertSame(1, DocumentSignature::where('kind', 'invoice')->where('signable_id', $invoice->id)->count());

        // 7. The client pays by transfer: one receipt settles the invoice.
        $this->post('/finance/payments', [
            'client_id' => $client->id, 'account_id' => $bank->id, 'date' => '2026-12-01', 'amount' => 2000, 'method' => 'transfer', 'reference' => 'TR-5521',
            'allocations' => [['invoice_id' => $invoice->id, 'amount' => 2000]],
        ])->assertSessionHasNoErrors();
        $receipt = Payment::firstOrFail();
        $this->assertSame('RCPT-2026-0001', $receipt->number);
        $invoice->refresh();
        $this->assertSame([0.0, 'paid'], [$invoice->balance(), $invoice->displayStatus()]);
        $this->assertSame('done', $first->fresh()->status);

        // 8. Everything agrees: the client's statement, the account, the project, the finance dashboard.
        $this->get("/finance/statements/{$client->id}")->assertOk();
        $this->assertSame(2000.0, \App\Services\Finance\Accounts::balance($bank));
        $profit = Profitability::project($project->fresh());
        $this->assertSame([2000.0, 2000.0, 2000.0, 0.0, 4000.0], [$profit['revenue'], $profit['invoiced'], $profit['collected'], $profit['outstanding'], $profit['value']]);
        $this->assertSame(180, $profit['labor_minutes']);
        $this->get('/finance')->assertOk();
        // The second instalment is still to invoice.
        $this->getJson("/finance/pending-schedules/{$client->id}")->assertOk()->assertJsonCount(1, 'rows');

        // Every step left its trace in the audit log.
        foreach (['finance.invoice_issued', 'finance.payment_received', 'finance.payment_allocated'] as $action) {
            $this->assertDatabaseHas('activity_log', ['action' => $action]);
        }
    }
}
