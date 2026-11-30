<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Attachment;
use App\Models\Automation;
use App\Models\Channel;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Deliverable;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Project;
use App\Models\StorageConnection;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\User;
use App\Services\Comms\Announcements;
use App\Services\Comms\Chat;
use App\Services\Portal\Deliverables;
use App\Services\Storage\Attachments;
use App\Services\Tasks\TaskLists;
use App\Services\Tasks\Tasks;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Phase 7, step 2: the delivery path, the portal and announcements. */
class Phase7PortalTest extends TestCase
{
    use RefreshDatabase;

    private User $pm;

    private Client $client;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, TaskSeeder::class]);
        $this->pm = $this->userWith([
            'crm.view' => 'all', 'crm.edit' => 'all', 'projects.view' => 'all', 'projects.edit' => 'all', 'comms.view' => 'all', 'comms.announce' => 'all',
            'tasks.view' => 'all', 'tasks.create' => 'all', 'tasks.edit' => 'all', 'finance.view' => 'all', 'finance.create' => 'all',
        ]);
        $this->client = Client::factory()->create(['name' => 'ULFED', 'owner_id' => $this->pm->id]);
        $this->project = Project::factory()->create(['client_id' => $this->client->id, 'name' => 'STK Fuarı', 'manager_id' => $this->pm->id, 'status' => 'active']);
        Storage::fake('local');
        Http::fake(fn (Request $r) => match ($r->method()) {
            'PROPFIND' => Http::response('<multistatus/>', 207),
            'MKCOL', 'PUT' => Http::response('', 201),
            'HEAD' => Http::response('', 404),
            'GET' => $r->hasHeader('Range')
                ? Http::response('ILE', 206, ['Content-Type' => 'video/mp4', 'Content-Range' => 'bytes 1-3/4'])
                : Http::response('FILE', 200, ['Content-Type' => 'video/mp4']),
            default => Http::response('', 200),
        });
        StorageConnection::create(['provider' => 'wd_mycloud', 'status' => 'connected', 'is_active' => true, 'root_folder_name' => 'Insight BOS',
            'max_upload_mb' => 20, 'credentials' => ['base_url' => 'https://nas.test/dav', 'username' => 'bos', 'password' => 'p']]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function task(string $title = 'تصميم الجناح'): Task
    {
        $list = TaskLists::create($this->client, $this->project, ['name' => 'التصاميم '.uniqid()], $this->pm->id, false);

        return Tasks::create($list, ['title' => $title, 'assignees' => [$this->pm->id]], $this->pm);
    }

    private function moveTo(Task $task, string $status): void
    {
        $s = TaskStatus::where('status_scheme_id', $task->list->status_scheme_id)->where('name', $status)->firstOrFail();
        $this->actingAs($this->pm)->patch("/tasks/{$task->id}", ['status_id' => $s->id])->assertSessionHasNoErrors();
    }

    private function upload(Task $task, string $name): Attachment
    {
        return Attachments::store($task, UploadedFile::fake()->image($name), $this->pm);
    }

    public function test_waiting_for_client_sends_the_last_comment_files_to_the_portal(): void
    {
        $task = $this->task();
        $old = $this->upload($task, 'old.png');
        $a = $this->upload($task, 'booth.png');
        $b = $this->upload($task, 'banner.png');
        $this->actingAs($this->pm)->post("/tasks/{$task->id}/comments", ['attachment_ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();
        $this->assertSame(2, Attachment::whereNotNull('comment_id')->count());
        $this->get("/tasks/{$task->id}")->assertInertia(fn (Assert $p) => $p->has('comments.0.files', 2));

        $this->moveTo($task, 'بانتظار العميل');
        // One deliverable for the task, carrying both files as its first version (a carousel is one delivery).
        $d = Deliverable::where('task_id', $task->id)->sole();
        $this->assertSame('sent', $d->status);
        $this->assertSame(1, $d->sent_version);
        $this->assertSame($task->title, $d->title);
        $this->assertSame(3, $d->revisions_allowed); // no contract: the default
        $v1 = Deliverables::filesOf($d, 1);
        $this->assertSame([$a->id, $b->id], $v1->pluck('source_id')->all());
        $this->assertSame($a->external_id, $v1[0]->external_id);
        $this->assertSame($v1[0]->id, $d->sent_attachment_id);
        $this->assertFalse(Attachment::where('source_id', $old->id)->exists());
        // Toggling the status again sends nothing new.
        $this->moveTo($task, 'قيد التنفيذ');
        $this->moveTo($task, 'بانتظار العميل');
        $this->assertSame(1, Deliverables::latestVersion($d));

        // The client sees both files, decides once for the version, and asks for changes.
        $contact = Contact::create(['client_id' => $this->client->id, 'name' => 'سارة', 'email' => 'sara@ulfed.test']);
        $this->actingAs($this->pm)->post("/crm/clients/{$this->client->id}/portal", ['contact_id' => $contact->id])->assertSessionHasNoErrors();
        $client = User::where('email', 'sara@ulfed.test')->firstOrFail();
        $this->actingAs($client)->get("/portal/deliverables/{$d->id}?file={$v1[1]->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('canDecide', true)->has('board.files', 2)->has('board.versions', 1)->where('board.versions.0.count', 2)->where('deliverable.files_count', 2));
        $this->get('/portal/files')->assertOk();
        $this->assertTrue(\App\Services\Portal\Portal::canOpen($this->client, $v1[1]));
        $this->post("/portal/deliverables/{$d->id}/decision", ['decision' => 'changes', 'note' => 'كبّروا الشعار'])->assertSessionHasNoErrors();

        // Next round: the new comment's files are version 2 of the same deliverable.
        $this->moveTo($task, 'قيد التنفيذ');
        $v2 = $this->upload($task, 'booth-v2.png');
        $this->actingAs($this->pm)->post("/tasks/{$task->id}/comments", ['attachment_ids' => [$v2->id], 'body' => null])->assertSessionHasNoErrors();
        $this->moveTo($task, 'بانتظار العميل');
        $this->assertSame(1, Deliverable::where('task_id', $task->id)->count());
        $first = $d->fresh();
        $this->assertSame('sent', $first->status);
        $this->assertSame(2, $first->sent_version);
        $this->assertSame(1, Deliverables::filesOf($first, 2)->count());
        $this->assertSame($v1[0]->id, Attachment::find($first->sent_attachment_id)->previous_id);
        // The earlier version stays readable; only the sent one can be decided on.
        $this->actingAs($client)->get("/portal/deliverables/{$d->id}?file={$v1[0]->id}")->assertInertia(fn (Assert $p) => $p->where('canDecide', false)->has('board.versions', 2));

        // Approval drafts no invoice.
        $this->actingAs($client)->post("/portal/deliverables/{$first->id}/decision", ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame(0, Invoice::count());

        // Deleting the task's copy keeps the stored file while the deliverable still points at it.
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');
        Attachments::delete($v2->fresh());
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');
    }

    public function test_no_comment_files_falls_back_to_the_latest_attachment_or_says_so(): void
    {
        $task = $this->task('بوستر');
        $this->moveTo($task, 'بانتظار العميل');
        $this->assertSame(0, Deliverable::count());
        $this->assertTrue($this->pm->notifications()->get()->contains(fn ($n) => $n->data['kind'] === 'portal.nothing_to_send'));

        $this->moveTo($task, 'قيد التنفيذ');
        $this->upload($task, 'first.png');
        $last = $this->upload($task, 'last.png');
        $this->actingAs($this->pm)->post("/tasks/{$task->id}/comments", ['body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'جاهز']]]]]]);
        $this->moveTo($task, 'بانتظار العميل');
        $d = Deliverable::sole();
        $this->assertSame($last->id, Attachment::find($d->sent_attachment_id)->source_id);
        $this->assertSame('بوستر', $d->title);

        // Switched off in the settings: nothing is sent.
        \App\Models\Setting::put('portal.auto_deliver', false);
        $other = $this->task('فيديو');
        $this->upload($other, 'v.png');
        $this->moveTo($other, 'بانتظار العميل');
        $this->assertSame(1, Deliverable::count());
    }

    public function test_project_manager_reopens_an_approved_deliverable_while_rounds_remain(): void
    {
        Contract::factory()->create(['client_id' => $this->client->id, 'status' => 'active', 'project_id' => $this->project->id, 'revision_rounds' => 1]);
        $this->actingAs($this->pm)->post("/projects/{$this->project->id}/deliverables", ['title' => 'شعار', 'files' => [UploadedFile::fake()->image('logo.png')]])->assertSessionHasNoErrors();
        $d = Deliverable::sole();
        $base = "/projects/{$this->project->id}/deliverables/{$d->id}";
        $this->post("$base/send")->assertSessionHasNoErrors();
        $this->post("$base/reopen", ['note' => 'x'])->assertSessionHasErrors('status'); // not approved yet
        Deliverables::decide($d->fresh(), 'approved', null, null, 'سارة', 'link');

        $editor = $this->userWith(['projects.view' => 'all', 'projects.edit' => 'all']);
        $this->actingAs($editor)->post("$base/reopen", ['note' => 'x'])->assertSessionHasErrors('status'); // not the manager
        $this->actingAs($this->pm)->get($base)->assertInertia(fn (Assert $p) => $p->where('can.reopen', true));
        $this->post("$base/reopen", ['note' => 'العميل طلب تعديل اللون هاتفياً'])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame('changes', $d->status);
        $this->assertSame(1, $d->revision_count);
        $this->assertNull($d->approved_at);
        $this->assertSame('reopened', $d->reviews()->first()->decision);

        // New version, approved again, and the single agreed round is used up.
        $this->post("$base/files", ['file' => UploadedFile::fake()->image('logo2.png')])->assertSessionHasNoErrors();
        $this->post("$base/send")->assertSessionHasNoErrors();
        Deliverables::decide($d->fresh(), 'approved', null, null, 'سارة', 'link');
        $this->post("$base/reopen")->assertSessionHasErrors('status');
        $this->get($base)->assertInertia(fn (Assert $p) => $p->where('can.reopen', false)->has('reviews', 3));
    }

    public function test_a_manual_deliverable_carries_several_files_per_version(): void
    {
        $base = "/projects/{$this->project->id}/deliverables";
        $this->actingAs($this->pm)->post($base, ['title' => 'كاروسيل العيد', 'files' => [UploadedFile::fake()->image('1.png'), UploadedFile::fake()->image('2.png')]])->assertSessionHasNoErrors();
        $d = Deliverable::sole();
        $this->assertSame(2, Deliverables::filesOf($d, 1)->count());
        // More files before sending join the same version; a wrong one can be taken out.
        $this->post("$base/{$d->id}/files", ['files' => [UploadedFile::fake()->image('3.png'), UploadedFile::fake()->image('oops.png')]])->assertSessionHasNoErrors();
        $this->assertSame(1, Deliverables::latestVersion($d));
        $oops = Deliverables::filesOf($d, 1)->last();
        $this->get("$base/{$d->id}")->assertInertia(fn (Assert $p) => $p->has('board.files', 4)->where('board.files.3.removable', true)->where('deliverable.files_count', 4));
        $this->delete("$base/{$d->id}/files/{$oops->id}")->assertSessionHasNoErrors();
        $this->assertSame(3, Deliverables::filesOf($d, 1)->count());

        $this->post("$base/{$d->id}/send")->assertSessionHasNoErrors();
        $this->assertSame(1, $d->fresh()->sent_version);
        $this->post("$base/{$d->id}/send")->assertSessionHasErrors('status');
        // Sent files are history: they cannot be removed, and the next upload starts version 2.
        $this->delete("$base/{$d->id}/files/".Deliverables::filesOf($d, 1)->first()->id)->assertSessionHasErrors('file');
        $this->post("$base/{$d->id}/files", ['file' => UploadedFile::fake()->image('1b.png')])->assertSessionHasNoErrors();
        $this->post("$base/{$d->id}/files", ['file' => UploadedFile::fake()->image('2b.png')])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame(2, Deliverables::latestVersion($d));
        $this->assertSame(2, Deliverables::filesOf($d, 2)->count());
        $this->assertSame(Deliverables::filesOf($d, 1)->pluck('id')->take(2)->all(), Deliverables::filesOf($d, 2)->pluck('previous_id')->all());
        $this->get("$base/{$d->id}")->assertInertia(fn (Assert $p) => $p->has('board.versions', 2)->where('board.versions.0.sent', true)->where('board.versions.1.count', 2));
        $this->post("$base/{$d->id}/send")->assertSessionHasNoErrors();
        $this->assertSame(2, $d->fresh()->sent_version);
    }

    public function test_video_streaming_answers_byte_ranges(): void
    {
        $this->assertSame([0, 3], Attachments::range('bytes=0-', 4));
        $this->assertSame([1, 2], Attachments::range('bytes=1-2', 4));
        $this->assertSame([2, 3], Attachments::range('bytes=-2', 4));
        $this->assertNull(Attachments::range(null, 4));
        $this->assertNull(Attachments::range('items=1-2', 4));

        $this->actingAs($this->pm)->post("/projects/{$this->project->id}/deliverables", ['title' => 'فيديو', 'files' => [UploadedFile::fake()->create('clip.mp4', 1, 'video/mp4')]])->assertSessionHasNoErrors();
        $d = Deliverable::sole();
        $this->post("/projects/{$this->project->id}/deliverables/{$d->id}/send")->assertSessionHasNoErrors();
        $file = Attachment::find($d->fresh()->sent_attachment_id);
        $file->forceFill(['size' => 4])->save();
        $contact = Contact::create(['client_id' => $this->client->id, 'name' => 'سارة', 'email' => 'sara@ulfed.test']);
        $this->post("/crm/clients/{$this->client->id}/portal", ['contact_id' => $contact->id]);
        $client = User::where('email', 'sara@ulfed.test')->firstOrFail();

        $url = collect(app('router')->getRoutes())->first(fn ($r) => str_starts_with((string) $r->getName(), 'portal.') && str_contains($r->uri(), 'files/{attachment}') && in_array('GET', $r->methods()))->uri();
        $url = '/'.str_replace(['{deliverable}', '{attachment}'], [$d->id, $file->id], $url);
        $whole = $this->actingAs($client)->get($url)->assertOk()->assertHeader('Accept-Ranges', 'bytes')->assertHeader('Content-Length', '4');
        $this->assertSame('FILE', $whole->streamedContent());
        $part = $this->get($url, ['Range' => 'bytes=1-3'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 1-3/4')->assertHeader('Content-Length', '3');
        $this->assertSame('ILE', $part->streamedContent());
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->header('Range') === ['bytes=1-3']);
        $this->get($url, ['Range' => 'bytes=9-'])->assertStatus(416);
    }

    public function test_announcements_draft_and_scheduled_publishing(): void
    {
        $reader = $this->userWith();
        $doc = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'نص']]]]];
        $base = ['body' => $doc, 'kind' => 'news', 'audience' => 'all'];
        Carbon::setTestNow('2026-12-09 10:00');

        $this->actingAs($this->pm)->post('/announcements', $base + ['title' => 'مسودة', 'mode' => 'draft'])->assertSessionHasNoErrors();
        $draft = Announcement::sole();
        $this->assertSame('draft', $draft->state());
        $this->assertSame(0, $reader->notifications()->count());
        $this->assertSame(0, Announcements::unreadCount($reader));
        $this->actingAs($reader)->get("/announcements/{$draft->id}")->assertForbidden();
        $this->get('/announcements')->assertInertia(fn (Assert $p) => $p->has('announcements', 0));
        $this->actingAs($this->pm)->get('/announcements')->assertInertia(fn (Assert $p) => $p->where('announcements.0.state', 'draft'));

        // Scheduling needs a time ahead; the scheduler publishes it when due and only then people hear.
        $this->post('/announcements', $base + ['title' => 'خطأ', 'mode' => 'schedule', 'publish_at' => '2026-12-09 09:00'])->assertSessionHasErrors('publish_at');
        $this->put("/announcements/{$draft->id}", $base + ['title' => 'إجازة العيد', 'mode' => 'schedule', 'publish_at' => '2026-12-10 08:00'])->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $draft->fresh()->state());
        $this->assertSame(0, Announcements::publishDue());
        Carbon::setTestNow('2026-12-10 08:03');
        $this->assertSame(1, Announcements::publishDue());
        $draft->refresh();
        $this->assertSame('published', $draft->state());
        $this->assertSame('2026-12-10 08:03', $draft->published_at->format('Y-m-d H:i'));
        $this->assertSame(1, $reader->notifications()->count());
        $this->actingAs($reader)->get("/announcements/{$draft->id}")->assertOk();

        // Publish now from the page.
        $this->actingAs($this->pm)->post('/announcements', $base + ['title' => 'ثانٍ', 'mode' => 'draft']);
        $second = Announcement::latest('id')->first();
        $this->actingAs($reader)->post("/announcements/{$second->id}/publish")->assertForbidden();
        $this->actingAs($this->pm)->post("/announcements/{$second->id}/publish")->assertSessionHasNoErrors();
        $this->assertSame(2, $reader->notifications()->count());
    }

    public function test_automation_posts_in_the_project_channel(): void
    {
        $task = $this->task('بوستر المعرض');
        $this->project->members()->syncWithoutDetaching([$this->pm->id]);
        Chat::syncAuto(true);
        $channel = Channel::where('type', 'project')->where('project_id', $this->project->id)->firstOrFail();
        Automation::create(['name' => 'نشر', 'scope_type' => 'all', 'trigger' => 'status_changed', 'trigger_config' => ['to' => 'قيد التنفيذ'],
            'conditions' => [], 'actions' => [['type' => 'post_channel', 'channel_id' => 'project', 'message' => 'بدأ العمل على {title}']], 'is_active' => true, 'created_by' => $this->pm->id]);
        $this->moveTo($task, 'قيد التنفيذ');
        $m = Message::where('channel_id', $channel->id)->latest('id')->firstOrFail();
        $this->assertStringContainsString('بدأ العمل على بوستر المعرض', $m->body_text);
        $this->assertNotNull($channel->fresh()->last_message_at);
        $this->actingAs($this->pm)->get("/tasks/automations?project={$this->project->id}")->assertInertia(fn (Assert $p) => $p->has('channels')->where('actions.post_channel', 'النشر في قناة'));
    }

    public function test_lists_are_shared_with_contractors_not_with_clients(): void
    {
        $contact = Contact::create(['client_id' => $this->client->id, 'name' => 'سارة', 'email' => 'sara@ulfed.test']);
        $url = "/tasks/access/invite?type=project&id={$this->project->id}";
        $this->actingAs($this->pm)->postJson($url, ['name' => 'سارة', 'email' => 'Sara@ULFED.test', 'level' => 'view'])->assertJsonValidationErrors('email');
        $this->postJson($url, ['name' => 'مصوّر مستقل', 'email' => 'photo@freelance.test', 'level' => 'view'])->assertOk();

        $this->post("/crm/clients/{$this->client->id}/portal", ['contact_id' => $contact->id])->assertSessionHasNoErrors();
        $portal = User::where('email', 'sara@ulfed.test')->firstOrFail();
        $this->postJson("/tasks/access?type=project&id={$this->project->id}", ['user_id' => $portal->id, 'level' => 'view'])->assertJsonValidationErrors('user_id');
        $names = collect($this->getJson("/tasks/access?type=project&id={$this->project->id}")->json('users'))->pluck('id');
        $this->assertFalse($names->contains($portal->id));
    }
}
