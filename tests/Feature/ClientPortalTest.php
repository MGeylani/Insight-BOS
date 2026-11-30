<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Automation;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\ContractSchedule;
use App\Models\Deliverable;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Setting;
use App\Models\StorageConnection;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\User;
use App\Services\Portal\Deliverables;
use App\Services\Tasks\TaskLists;
use App\Services\Tasks\Tasks;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Client portal: accounts, deliverables and their review, review links, invoices, requests and files. */
class ClientPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $pm;

    private Client $client;

    private Contact $contact;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, TaskSeeder::class]);
        $this->pm = $this->userWith([
            'crm.view' => 'all', 'crm.edit' => 'all', 'projects.view' => 'all', 'projects.edit' => 'all',
            'tasks.view' => 'all', 'tasks.create' => 'all', 'tasks.edit' => 'all', 'finance.view' => 'all', 'finance.create' => 'all',
        ]);
        $this->client = Client::factory()->create(['name' => 'ULFED', 'owner_id' => $this->pm->id]);
        $this->contact = Contact::create(['client_id' => $this->client->id, 'name' => 'سارة', 'email' => 'sara@ulfed.test']);
        $this->project = Project::factory()->create(['client_id' => $this->client->id, 'name' => 'STK Fuarı', 'manager_id' => $this->pm->id, 'status' => 'active']);
        Storage::fake('local');
        Http::fake(fn (Request $r) => match ($r->method()) {
            'PROPFIND' => Http::response('<multistatus/>', 207),
            'MKCOL', 'PUT' => Http::response('', 201),
            'HEAD' => Http::response('', 404),
            'GET' => Http::response('FILE', 200, ['Content-Type' => 'image/png']),
            default => Http::response('', 200),
        });
        StorageConnection::create(['provider' => 'wd_mycloud', 'status' => 'connected', 'is_active' => true, 'root_folder_name' => 'Insight BOS',
            'max_upload_mb' => 20, 'credentials' => ['base_url' => 'https://nas.test/dav', 'username' => 'bos', 'password' => 'p']]);
    }

    private function portalUser(?Client $client = null, ?Contact $contact = null): User
    {
        $client ??= $this->client;
        $contact ??= $this->contact;
        $this->actingAs($this->pm)->post("/crm/clients/{$client->id}/portal", ['contact_id' => $contact->id])->assertSessionHasNoErrors()->assertSessionHas('link');

        return User::where('email', $contact->email)->firstOrFail();
    }

    private function deliverable(array $d = []): Deliverable
    {
        $this->actingAs($this->pm)->post("/projects/{$this->project->id}/deliverables", $d + [
            'title' => 'تصميم الجناح', 'files' => [UploadedFile::fake()->image('booth.png')],
        ])->assertSessionHasNoErrors();

        return Deliverable::latest('id')->firstOrFail();
    }

    public function test_portal_account_lands_on_the_portal_and_sees_only_its_client(): void
    {
        $user = $this->portalUser();
        $this->assertTrue($user->is_guest);
        $this->assertSame($this->client->id, $user->client_id);
        $this->assertSame($this->contact->id, $user->contact_id);

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/portal');
        $this->get('/portal')->assertOk()->assertInertia(fn (Assert $p) => $p->component('portal/Home')
            ->where('client.name', 'ULFED')->has('projects', 1)->where('projects.0.name', 'STK Fuarı'));
        $this->get("/portal/projects/{$this->project->id}")->assertOk();
        $other = Project::factory()->create();
        $this->get("/portal/projects/{$other->id}")->assertNotFound();
        // The rest of the system stays closed.
        $this->get('/crm/clients')->assertForbidden();
        $this->get("/projects/{$this->project->id}")->assertForbidden();

        // Staff have no portal.
        $this->actingAs($this->pm)->get('/portal')->assertForbidden();

        // The same email cannot join another client's portal, nor a team member's email.
        $other = Client::factory()->create();
        $c2 = Contact::create(['client_id' => $other->id, 'name' => 'x', 'email' => 'sara@ulfed.test']);
        $this->post("/crm/clients/{$other->id}/portal", ['contact_id' => $c2->id])->assertSessionHasErrors('email');
        $c3 = Contact::create(['client_id' => $other->id, 'name' => 'y', 'email' => $this->pm->email]);
        $this->post("/crm/clients/{$other->id}/portal", ['contact_id' => $c3->id])->assertSessionHasErrors('email');

        // Turning the access off.
        $this->post("/crm/clients/{$this->client->id}/portal/{$user->id}/active", ['active' => false])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->is_active);
        $this->get("/crm/clients/{$this->client->id}")->assertInertia(fn (Assert $p) => $p->has('portalUsers', 1)->where('portalUsers.0.is_active', false));
    }

    public function test_review_rounds_comments_and_approval_with_draft_invoice(): void
    {
        $contract = Contract::factory()->create(['client_id' => $this->client->id, 'status' => 'active', 'project_id' => $this->project->id, 'revision_rounds' => 1]);
        $schedule = ContractSchedule::create(['contract_id' => $contract->id, 'kind' => 'payment', 'title' => 'دفعة التصاميم', 'amount' => 400, 'due_date' => today(), 'status' => 'pending', 'sort' => 1]);
        $list = TaskLists::create($this->client, $this->project, ['name' => 'التصاميم'], $this->pm->id, false);
        $task = Tasks::create($list, ['title' => 'تصميم الجناح', 'assignees' => [$this->pm->id]], $this->pm);
        Automation::create(['name' => 'تعديلات', 'scope_type' => 'all', 'trigger' => 'client_decision', 'trigger_config' => ['decision' => 'changes'],
            'conditions' => [], 'actions' => [['type' => 'set_status', 'status' => 'تعديلات']], 'is_active' => true, 'created_by' => $this->pm->id]);

        $d = $this->deliverable(['task_id' => $task->id, 'contract_schedule_id' => $schedule->id]);
        $this->assertSame(1, $d->revisions_allowed);
        $user = $this->portalUser();

        // Not visible to the client before it is sent.
        $this->actingAs($user)->get("/portal/deliverables/{$d->id}")->assertNotFound();
        $this->actingAs($this->pm)->post("/projects/{$this->project->id}/deliverables/{$d->id}/send")->assertSessionHasNoErrors();
        $v1 = Attachment::where('attachable_type', 'deliverable')->firstOrFail();

        // The client comments on a point of the design; the team is told.
        $this->actingAs($user)->get("/portal/deliverables/{$d->id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('portal/Deliverable')->where('canDecide', true)->has('board.versions', 1));
        $this->post("/portal/deliverables/{$d->id}/files/{$v1->id}/comments", ['body' => 'كبّر الشعار', 'x' => 40, 'y' => 20])->assertSessionHasNoErrors();
        $this->assertTrue($this->pm->notifications()->get()->contains(fn ($n) => $n->data['kind'] === 'portal.comment'));
        $this->get("/portal/files/{$v1->id}")->assertOk();

        // Changes: one round, inside the limit; the task's automation moves it to «تعديلات».
        $this->post("/portal/deliverables/{$d->id}/decision", ['decision' => 'changes'])->assertSessionHasErrors('note');
        $this->post("/portal/deliverables/{$d->id}/decision", ['decision' => 'changes', 'note' => 'الألوان'])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame(['changes', 1, false], [$d->status, $d->revision_count, $d->overRevisions()]);
        $this->assertSame('تعديلات', $task->fresh()->status->name);
        $this->post("/portal/deliverables/{$d->id}/decision", ['decision' => 'approved'])->assertSessionHasErrors('decision');

        // A new version, sent again; the client can't see unsent versions.
        $this->actingAs($this->pm)->post("/projects/{$this->project->id}/deliverables/{$d->id}/files", ['file' => UploadedFile::fake()->image('booth-v2.png')])->assertSessionHasNoErrors();
        $v2 = Attachment::where('attachable_type', 'deliverable')->where('version', 2)->firstOrFail();
        $this->actingAs($user)->get("/portal/deliverables/{$d->id}?file={$v2->id}")->assertNotFound();
        $this->actingAs($this->pm)->post("/projects/{$this->project->id}/deliverables/{$d->id}/send")->assertSessionHasNoErrors();

        // A second round of changes goes over the agreed rounds: the project manager is warned.
        $this->actingAs($user)->post("/portal/deliverables/{$d->id}/decision", ['decision' => 'changes', 'note' => 'الخط'])->assertSessionHasNoErrors();
        $this->assertTrue($d->fresh()->overRevisions());
        $this->assertTrue($this->pm->notifications()->get()->contains(fn ($n) => $n->data['kind'] === 'portal.revisions'));

        // Version 3, approved: a draft invoice for the tied payment.
        $this->actingAs($this->pm)->post("/projects/{$this->project->id}/deliverables/{$d->id}/files", ['file' => UploadedFile::fake()->image('booth-v3.png')]);
        $this->post("/projects/{$this->project->id}/deliverables/{$d->id}/send")->assertSessionHasNoErrors();
        $this->actingAs($user)->post("/portal/deliverables/{$d->id}/decision", ['decision' => 'approved'])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame('approved', $d->status);
        $this->assertSame('سارة', $d->approved_by_name);
        // Approval alone drafts nothing: the account manager issues the invoice. The switch stays in the code for whoever wants it back.
        $this->assertNull($d->invoice_id);
        $this->assertSame(0, Invoice::count());
        \App\Models\Setting::put('portal.invoice_on_approval', true);
        $invoice = Deliverables::invoiceOnApproval($d);
        \App\Models\Setting::put('portal.invoice_on_approval', false);
        $this->assertSame('draft', $invoice->status);
        $this->assertSame($invoice->id, $schedule->fresh()->invoice_id);
        $this->assertSame(3, $d->reviews()->count());

        // Closed after approval.
        $this->actingAs($this->pm)->post("/projects/{$this->project->id}/deliverables/{$d->id}/files", ['file' => UploadedFile::fake()->image('x.png')])->assertSessionHasErrors('status');
        $this->get("/projects/{$this->project->id}/deliverables/{$d->id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('projects/Deliverable')->has('reviews', 3)->where('deliverable.invoice.id', $invoice->id));
    }

    public function test_review_link_without_an_account(): void
    {
        $d = $this->deliverable();
        $this->actingAs($this->pm)->post("/projects/{$this->project->id}/deliverables/{$d->id}/link")->assertSessionHasErrors('status');
        $this->post("/projects/{$this->project->id}/deliverables/{$d->id}/send", ['link' => true])->assertSessionHas('link');
        $url = session('link');
        $token = basename($url);
        $this->assertNotSame($token, $d->fresh()->link_hash); // stored hashed

        auth()->logout();
        $file = Attachment::where('attachable_type', 'deliverable')->firstOrFail();
        $this->get("/review/$token")->assertOk()->assertInertia(fn (Assert $p) => $p->component('portal/Review')->where('canDecide', true));
        $this->get("/review/$token/files/{$file->id}")->assertOk();
        $this->post("/review/$token/files/{$file->id}/comments", ['body' => 'جميل'])->assertSessionHasErrors('name');
        $this->post("/review/$token/files/{$file->id}/comments", ['body' => 'جميل', 'name' => 'مدير المنبر'])->assertSessionHasNoErrors();
        $this->post("/review/$token/decision", ['decision' => 'approved', 'name' => 'مدير المنبر'])->assertRedirect('/review/done');
        $this->assertSame('approved', $d->fresh()->status);
        // The link closes with the approval.
        $this->get("/review/$token")->assertNotFound();
        $this->get('/review/'.str_repeat('a', 40))->assertNotFound();

        // An expired link is refused.
        $d2 = $this->deliverable(['title' => 'فيديو']);
        $this->actingAs($this->pm)->post("/projects/{$this->project->id}/deliverables/{$d2->id}/send", ['link' => true]);
        $token2 = basename(session('link'));
        $d2->forceFill(['link_expires_at' => now()->subMinute()])->save();
        $this->get("/review/$token2")->assertNotFound();
    }

    public function test_requests_invoices_and_shared_files(): void
    {
        $user = $this->portalUser();

        // A request becomes a task the client owns, in the project's list; the account manager is told.
        TaskLists::create($this->client, $this->project, ['name' => 'الطلبات'], $this->pm->id, false);
        $this->actingAs($user)->post('/portal/requests', [
            'title' => 'منشور إضافي', 'details' => 'لليوم الثالث', 'project_id' => $this->project->id, 'files' => [UploadedFile::fake()->image('ref.png')],
        ])->assertSessionHasNoErrors();
        $task = Task::where('title', 'منشور إضافي')->firstOrFail();
        $this->assertSame($user->id, $task->created_by);
        $this->assertSame($this->project->id, $task->project_id);
        $this->assertTrue($this->pm->notifications()->get()->contains(fn ($n) => $n->data['kind'] === 'portal.request'));
        $this->get('/portal/requests')->assertOk()->assertInertia(fn (Assert $p) => $p->has('requests', 1)->where('requests.0.title', 'منشور إضافي'));
        $this->post('/portal/requests', ['title' => 'x', 'project_id' => Project::factory()->create()->id])->assertNotFound();

        // Invoices: issued ones only, with the balance.
        $issued = (new Invoice)->forceFill(['client_id' => $this->client->id, 'title' => 'دفعة', 'currency' => 'USD', 'fx_rate' => 1, 'status' => 'issued', 'number' => 'INV-2026-0001',
            'issue_date' => today()->subDays(40), 'due_date' => today()->subDays(10), 'total' => 300]);
        $issued->save();
        $issued->items()->create(['name' => 'تصميم', 'quantity' => 1, 'unit_price' => 300, 'discount_percent' => 0, 'tax_rate' => 0, 'sort' => 0]);
        (new Invoice)->forceFill(['client_id' => $this->client->id, 'title' => 'مسودة', 'currency' => 'USD', 'status' => 'draft'])->save();
        $this->get('/portal/invoices')->assertOk()->assertInertia(fn (Assert $p) => $p->has('invoices', 1)
            ->where('invoices.0.status', 'overdue')->where('balance.due', 300)->where('balance.overdue', 300));
        $foreign = (new Invoice)->forceFill(['client_id' => Client::factory()->create()->id, 'title' => 'x', 'currency' => 'USD', 'status' => 'issued', 'issue_date' => today()]);
        $foreign->save();
        $this->get("/portal/invoices/{$foreign->id}/pdf")->assertNotFound();

        // Files: only what the team marked visible (plus deliverables and the client's own uploads).
        $this->actingAs($this->pm)->post('/attachments', ['type' => 'project', 'id' => $this->project->id, 'files' => [UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')]]);
        $brief = Attachment::where('name', 'brief.pdf')->firstOrFail();
        $this->actingAs($user)->get("/portal/files/{$brief->id}")->assertNotFound();
        $this->actingAs($this->pm)->patch("/attachments/{$brief->id}/client-visible", ['visible' => true])->assertSessionHasNoErrors();
        $this->actingAs($user)->get('/portal/files')->assertOk()->assertInertia(fn (Assert $p) => $p->has('files', 2)); // brief + their reference image
        $this->get("/portal/files/{$brief->id}")->assertOk();

        // Finance can be hidden from the portal.
        Setting::put('portal.show_finance', false);
        $this->get('/portal/invoices')->assertNotFound();
    }

    public function test_send_for_review_automation_and_staff_permissions(): void
    {
        $list = TaskLists::create($this->client, $this->project, ['name' => 'التصاميم'], $this->pm->id, false);
        $task = Tasks::create($list, ['title' => 'بوستر'], $this->pm);
        $d = $this->deliverable(['task_id' => $task->id]);
        Automation::create(['name' => 'إرسال', 'scope_type' => 'all', 'trigger' => 'status_changed', 'trigger_config' => ['to' => 'بانتظار العميل'],
            'conditions' => [], 'actions' => [['type' => 'send_for_review']], 'is_active' => true, 'created_by' => $this->pm->id]);
        $waiting = TaskStatus::where('status_scheme_id', $list->status_scheme_id)->where('name', 'بانتظار العميل')->firstOrFail();
        $this->actingAs($this->pm)->patch("/tasks/{$task->id}", ['status_id' => $waiting->id])->assertSessionHasNoErrors();
        $this->assertSame('sent', $d->fresh()->status);

        // A viewer of the project can follow the review but not send or upload.
        $viewer = $this->userWith(['projects.view' => 'all']);
        $this->actingAs($viewer)->get("/projects/{$this->project->id}/deliverables/{$d->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('can.edit', false));
        $this->post("/projects/{$this->project->id}/deliverables/{$d->id}/send")->assertForbidden();
        // A deliverable is reached only through its own project.
        $this->get('/projects/'.Project::factory()->create()->id."/deliverables/{$d->id}")->assertNotFound();

        // The project page lists it; removing a sent one cancels it (kept), a draft is deleted.
        $this->actingAs($this->pm)->get("/projects/{$this->project->id}")->assertInertia(fn (Assert $p) => $p->has('deliverables', 1));
        $this->delete("/projects/{$this->project->id}/deliverables/{$d->id}");
        $this->assertSame('cancelled', $d->fresh()->status);
        $draft = $this->deliverable(['title' => 'مسودة']);
        $this->delete("/projects/{$this->project->id}/deliverables/{$draft->id}");
        $this->assertSoftDeleted($draft);
        $this->assertSame('cancelled', Deliverable::find($d->id)->status);
        $this->assertNull(Deliverables::byToken('x'));
    }
}
