<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Deliverable;
use App\Models\Invoice;
use App\Models\OutboxMail;
use App\Models\Project;
use App\Models\Quote;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Services\Mail\ClientMail;
use App\Services\Mail\MailSettings;
use App\Services\Mail\NotificationPrefs;
use App\Services\Mail\Outbox;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Phase 8: outgoing mail — outbox, SMTP settings, templates, preferences, account links, documents, client reminders. */
class MailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, TaskSeeder::class]);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return list<Email> what the «array» mailer sent */
    private function sent(): array
    {
        return array_map(fn ($m) => $m->getOriginalMessage(), iterator_to_array(Mail::mailer('array')->getSymfonyTransport()->messages()));
    }

    public function test_outbox_renders_the_branded_template_and_scheduler_sends_it(): void
    {
        $u = User::factory()->create(['name' => 'ريم', 'email' => 'reem@example.com']);
        $mail = Outbox::toUser($u, 'تجربة', ['title' => 'عنوان <b>', 'lines' => ['سطر أول'], 'button' => ['label' => 'افتح', 'url' => 'https://bos.test/x']], 'test');

        $this->assertSame('pending', $mail->status);
        $this->assertStringContainsString('dir="rtl"', $mail->html);
        $this->assertStringContainsString('عنوان &lt;b&gt;', $mail->html, 'content is escaped');
        $this->assertStringContainsString('cid:logo', $mail->html);

        $this->artisan('mail:send')->assertSuccessful();
        $this->assertSame('sent', $mail->fresh()->status);
        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertSame('reem@example.com', $sent[0]->getTo()[0]->getAddress());
        $this->assertSame('no-reply@insightpromedia.com', $sent[0]->getFrom()[0]->getAddress());
        $this->assertSame('Insight Media BOS', $sent[0]->getFrom()[0]->getName());
        $this->assertStringNotContainsString('cid:logo"', (string) $sent[0]->getHtmlBody(), 'logo embedded');
        $this->assertStringContainsString('سطر أول', (string) $sent[0]->getTextBody());
    }

    public function test_inactive_people_and_bad_addresses_get_nothing(): void
    {
        $off = User::factory()->create(['is_active' => false]);
        $this->assertNull(Outbox::toUser($off, 'x', [], 'test'));
        $this->assertNull(Outbox::queue('not-an-email', 'x', []));
        $this->assertSame(0, OutboxMail::count());
    }

    public function test_a_failing_send_is_retried_then_marked_failed_and_can_be_retried_from_status(): void
    {
        $admin = $this->admin();
        $mail = Outbox::queue('a@example.com', 'x', ['lines' => ['y']]);
        // Point the stored SMTP at a server that does not exist.
        MailSettings::save(['enabled' => true, 'host' => '127.0.0.1', 'port' => 1, 'encryption' => 'tls', 'username' => '', 'password' => '', 'from_address' => 'no-reply@insightpromedia.com', 'from_name' => 'Insight Media']);

        Outbox::deliver();
        $mail->refresh();
        $this->assertSame('pending', $mail->status);
        $this->assertSame(1, $mail->attempts);
        $this->assertNotNull($mail->error);
        $this->assertTrue($mail->available_at->isFuture());

        Outbox::deliver();
        $this->assertSame(1, $mail->fresh()->attempts, 'waits for its next try');

        $mail->forceFill(['attempts' => 4, 'available_at' => now()])->save();
        Outbox::deliver();
        $this->assertSame('failed', $mail->fresh()->status);

        $this->actingAs($admin)->get('/settings/system')->assertInertia(fn (Assert $p) => $p
            ->where('status.mail.failed', 1)->where('status.mail.recent.0.status', 'failed')
            ->where('status.checks', fn ($c) => collect($c)->firstWhere('title', 'البريد الصادر')['level'] === 'bad'));
        $this->get("/settings/system/mail/{$mail->id}")->assertOk()->assertSee('y');

        // Fixed: back to the array mailer, retry sends it.
        MailSettings::save(['enabled' => false, 'port' => 465, 'encryption' => 'ssl', 'from_address' => 'no-reply@insightpromedia.com', 'from_name' => 'Insight Media']);
        $this->post("/settings/system/mail/{$mail->id}/retry")->assertSessionHas('success');
        $this->assertSame('sent', $mail->fresh()->status);
    }

    public function test_smtp_settings_keep_the_password_encrypted_and_the_test_message_reports_errors(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/settings/mail')->assertInertia(fn (Assert $p) => $p->component('settings/Mail')
            ->where('smtp.from_address', 'no-reply@insightpromedia.com')->where('smtp.has_password', false));

        $this->put('/settings/mail', ['enabled' => true, 'host' => 'mail.insightpromedia.com', 'port' => 465, 'encryption' => 'ssl',
            'username' => 'no-reply@insightpromedia.com', 'password' => 'S3cret!', 'from_address' => 'no-reply@insightpromedia.com', 'from_name' => 'Insight Media'])
            ->assertSessionHasNoErrors();
        $stored = Setting::get('mail.smtp');
        $this->assertNotSame('S3cret!', $stored['password']);
        $this->assertSame('S3cret!', Crypt::decryptString($stored['password']));
        $this->get('/settings/mail')->assertInertia(fn (Assert $p) => $p->where('smtp.has_password', true)->missing('smtp.password')->where('env.live', true));

        // An empty password keeps the stored one; the mailer is configured from the settings.
        $this->put('/settings/mail', ['enabled' => true, 'host' => 'mail.insightpromedia.com', 'port' => 587, 'encryption' => 'tls',
            'username' => 'no-reply@insightpromedia.com', 'password' => '', 'from_address' => 'no-reply@insightpromedia.com', 'from_name' => 'Insight Media']);
        $this->assertSame('bos', MailSettings::mailer());
        $this->assertSame('S3cret!', config('mail.mailers.bos.password'));
        $this->assertSame('smtp', config('mail.mailers.bos.scheme'));
        $this->assertSame(587, config('mail.mailers.bos.port'));

        // No such server here: the test message shows the error instead of pretending.
        $this->put('/settings/mail', ['enabled' => true, 'host' => '127.0.0.1', 'port' => 1, 'encryption' => 'tls', 'from_address' => 'no-reply@insightpromedia.com', 'from_name' => 'Insight Media']);
        $this->post('/settings/mail/test', ['to' => 'me@example.com'])->assertSessionHas('error');

        // Others may not touch it.
        $this->actingAs($this->userWith(['users.view' => 'all']))->get('/settings/mail')->assertForbidden();
    }

    /** A staff member and their manager (a direct manager counts as «المدراء»). @return array{0: User, 1: User} */
    private function staffAndManager(): array
    {
        $mgr = User::factory()->create(['email' => 'lina@example.com', 'name' => 'لينا']);
        $staff = User::factory()->create(['email' => 'sami@example.com', 'name' => 'سامي']);
        \App\Models\Employee::for($staff)->update(['manager_id' => $mgr->id]);

        return [$staff, $mgr];
    }

    public function test_preferences_decide_mail_now_or_in_app_only_and_chat_stays_in_app(): void
    {
        [$u] = $this->staffAndManager();
        $this->assertSame('mentions', NotificationPrefs::groupOf('task.assigned'));
        $this->assertSame('tasks', NotificationPrefs::groupOf('task.comment'));
        $this->assertSame('approvals', NotificationPrefs::groupOf('hr.leave_requested'));
        $this->assertSame('mine', NotificationPrefs::groupOf('hr.review'));
        $this->assertSame('chat', NotificationPrefs::groupOf('chat.dm'));
        $this->assertSame('other', NotificationPrefs::groupOf('something.new'));

        // Defaults: assignment → email now; a task comment → in-app; private messages → in-app, always.
        $u->notify(new TaskNotification(['kind' => 'task.assigned', 'title' => 'أُسندت إليك مهمة', 'url' => '/tasks/1']));
        $u->notify(new TaskNotification(['kind' => 'task.comment', 'title' => 'تعليق جديد', 'url' => '/tasks/1']));
        $u->notify(new TaskNotification(['kind' => 'chat.dm', 'title' => 'رسالة خاصة', 'url' => '/chat']));
        $this->assertSame(['notify.task.assigned'], OutboxMail::pluck('kind')->all());
        $this->assertStringContainsString(url('/tasks/1'), OutboxMail::first()->html);

        // The person changes them from the profile page, within what is allowed (no digest for staff, chat locked).
        $this->actingAs($u)->get('/profile')->assertInertia(fn (Assert $p) => $p->where('notify.prefs.mentions', 'mail')->where('notify.prefs.tasks', 'app')
            ->where('notify.allowed.chat', ['app'])->where('notify.allowed.tasks', ['app', 'mail'])->where('notify.manager', false));
        $this->put('/profile/notifications', ['prefs' => ['mentions' => 'app', 'tasks' => 'bogus']])->assertSessionHasErrors('prefs.tasks');
        $this->put('/profile/notifications', ['prefs' => ['mentions' => 'app', 'tasks' => 'mail', 'finance' => 'digest', 'chat' => 'mail']])->assertSessionHasNoErrors();
        $u->refresh();
        $this->assertSame(['mentions' => 'app', 'tasks' => 'mail'], $u->notify_prefs, 'digest and chat email not allowed: not saved');
        $u->notify(new TaskNotification(['kind' => 'task.mentioned', 'title' => 'أشار إليك', 'url' => '/tasks/1']));
        $u->notify(new TaskNotification(['kind' => 'task.status', 'title' => 'تغيرت الحالة', 'url' => '/tasks/1']));
        $u->notify(new TaskNotification(['kind' => 'chat.dm', 'title' => 'رسالة', 'url' => '/chat']));
        $this->assertSame(['notify.task.assigned', 'notify.task.status'], OutboxMail::orderBy('id')->pluck('kind')->all());

        // Portal accounts get no notification emails (they have their own client emails).
        $portal = User::factory()->create();
        $portal->forceFill(['is_guest' => true, 'client_id' => Client::factory()->create()->id])->save();
        $this->assertFalse(NotificationPrefs::mailable($portal));
    }

    public function test_admin_controls_who_gets_automatic_email(): void
    {
        [$staff, $mgr] = $this->staffAndManager();
        $this->assertFalse(MailSettings::isManager($staff));
        $this->assertTrue(MailSettings::isManager($mgr));
        $approval = fn (User $u) => $u->notify(new TaskNotification(['kind' => 'hr.leave_requested', 'title' => 'طلب إجازة', 'url' => '/hr/leaves']));

        // «المدراء فقط» for every group: staff keep everything in-app, managers still get their follow-ups.
        $this->actingAs($this->admin())->get('/settings/mail')->assertInertia(fn (Assert $p) => $p->where('automation.enabled', true)
            ->where('automation.groups.approvals', 'all')->where('automation.groups.chat', 'off')->where('automation.digest', 'managers'));
        $groups = collect(NotificationPrefs::groups())->map(fn () => 'managers')->all();
        $this->put('/settings/mail/automation', ['enabled' => true, 'groups' => $groups + ['chat' => 'all'], 'digest' => 'managers', 'deliverables' => true, 'invoices' => false])
            ->assertSessionHasNoErrors();
        $this->assertSame('off', MailSettings::automation()['groups']['chat'], 'chat stays in-app');
        $staff->notify(new TaskNotification(['kind' => 'task.assigned', 'title' => 'مهمة', 'url' => '/tasks/1']));
        $approval($mgr);
        $this->assertSame(['lina@example.com'], OutboxMail::pluck('to_email')->all());
        $this->assertSame('app', NotificationPrefs::of($staff)['mentions']);

        // One group off for everyone.
        $this->put('/settings/mail/automation', ['enabled' => true, 'groups' => ['approvals' => 'off'], 'digest' => 'managers', 'deliverables' => true, 'invoices' => false]);
        $approval($mgr);
        $this->assertSame(1, OutboxMail::count());

        // Master switch off: no automatic email at all (but «forgot password» still works).
        $this->put('/settings/mail/automation', ['enabled' => false, 'groups' => [], 'digest' => 'all', 'deliverables' => true, 'invoices' => true]);
        $mgr->notify(new TaskNotification(['kind' => 'task.assigned', 'title' => 'مهمة', 'url' => '/tasks/1']));
        $this->assertSame(0, NotificationPrefs::sendDigests());
        $this->assertSame(0, ClientMail::remindDeliverables());
        $this->assertSame(1, OutboxMail::count());
        auth()->logout();
        $this->post('/forgot-password', ['email' => 'sami@example.com']);
        $this->assertSame(1, OutboxMail::where('kind', 'account.reset')->count());

        $this->actingAs($staff)->put('/settings/mail/automation', ['enabled' => true, 'digest' => 'all', 'deliverables' => true, 'invoices' => true])->assertForbidden();
    }

    public function test_daily_digest_is_for_managers_who_turn_it_on(): void
    {
        Carbon::setTestNow('2026-12-10 08:00');
        [$staff, $mgr] = $this->staffAndManager();
        foreach ([$staff, $mgr] as $u) {
            $u->notify(new TaskNotification(['kind' => 'task.comment', 'title' => 'تعليق على تصميم الجناح', 'url' => '/tasks/5']));
            $u->notify(new TaskNotification(['kind' => 'finance.budget_alert', 'title' => 'الميزانية قاربت', 'url' => '/finance/budgets/1']));
            $u->notify(new TaskNotification(['kind' => 'task.status', 'title' => 'قرأته سابقاً', 'url' => '/tasks/6']));
            $u->unreadNotifications()->where('data->title', 'قرأته سابقاً')->update(['read_at' => now()]);
        }
        // Off by default for everyone.
        $this->assertSame(0, NotificationPrefs::sendDigests());

        // The manager turns it on from «حسابي»; the staff member cannot.
        $this->actingAs($mgr)->get('/profile')->assertInertia(fn (Assert $p) => $p->where('notify.manager', true)->where('notify.allowed.tasks', ['app', 'mail', 'digest']));
        $this->put('/profile/notifications', ['prefs' => ['tasks' => 'digest', 'finance' => 'digest']])->assertSessionHasNoErrors();
        NotificationPrefs::save($staff, ['tasks' => 'digest', 'finance' => 'digest']);
        $this->assertSame('app', NotificationPrefs::of($staff)['tasks']);

        Carbon::setTestNow('2026-12-10 08:45');
        $mgr->forceFill(['digest_sent_at' => now()->subDay()])->save();
        $this->artisan('mail:digest')->assertSuccessful();
        $digest = OutboxMail::where('kind', 'notify.digest')->get();
        $this->assertCount(1, $digest);
        $this->assertSame('lina@example.com', $digest[0]->to_email);
        $this->assertStringContainsString('تعليق على تصميم الجناح', $digest[0]->html);
        $this->assertStringContainsString('الميزانية قاربت', $digest[0]->html);
        $this->assertStringNotContainsString('قرأته سابقاً', $digest[0]->html);

        // The next day only what is new since.
        Carbon::setTestNow('2026-12-11 08:45');
        NotificationPrefs::sendDigests();
        $this->assertSame(1, OutboxMail::where('kind', 'notify.digest')->count());

        // The admin can open the digest to everyone.
        MailSettings::saveAutomation(['enabled' => true, 'groups' => [], 'digest' => 'all']);
        NotificationPrefs::save($staff, ['tasks' => 'digest']);
        $this->assertSame('digest', NotificationPrefs::of($staff->fresh())['tasks']);
    }

    public function test_forgot_password_sends_the_branded_link(): void
    {
        $u = User::factory()->create(['email' => 'omar@example.com']);
        $this->post('/forgot-password', ['email' => 'omar@example.com'])->assertSessionHas('status');
        $mail = OutboxMail::where('kind', 'account.reset')->firstOrFail();
        $this->assertSame('omar@example.com', $mail->to_email);
        $this->assertStringContainsString('/reset-password/', $mail->html);
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('status');
        $this->assertSame(1, OutboxMail::count());
    }

    public function test_invitations_are_emailed_with_the_link_kept_as_fallback(): void
    {
        $admin = $this->admin();
        // A new user with «send invite» needs no password.
        $this->actingAs($admin)->post('/admin/users', ['name' => 'هبة', 'email' => 'heba@example.com', 'send_invite' => true, 'is_active' => true, 'permissions' => []])
            ->assertSessionHasNoErrors()->assertSessionHas('link');
        $heba = User::where('email', 'heba@example.com')->firstOrFail();
        $invite = OutboxMail::where('kind', 'account.invite_team')->firstOrFail();
        $this->assertSame($heba->id, $invite->user_id);
        $this->assertStringContainsString('/reset-password/', $invite->html);
        // Without it a password is still required.
        $this->post('/admin/users', ['name' => 'x', 'email' => 'x@example.com', 'is_active' => true, 'permissions' => []])->assertSessionHasErrors('password');
        // Imported people: «إرسال رابط كلمة المرور» from their page.
        $this->post("/admin/users/{$heba->id}/invite")->assertSessionHas('link');
        $this->assertSame(2, OutboxMail::where('kind', 'account.invite_team')->count());

        // Client portal.
        $client = Client::factory()->create(['name' => 'ULFED']);
        $contact = Contact::factory()->create(['client_id' => $client->id, 'email' => 'contact@ulfed.org', 'name' => 'أحمد']);
        $this->post("/crm/clients/{$client->id}/portal", ['contact_id' => $contact->id])->assertSessionHas('link');
        $portal = OutboxMail::where('kind', 'account.invite_portal')->firstOrFail();
        $this->assertSame('contact@ulfed.org', $portal->to_email);
        $this->assertStringContainsString('بوابة العملاء', $portal->html);
        $this->assertStringContainsString('ULFED', $portal->html);

        // A contractor invited to a project.
        $project = Project::factory()->create(['client_id' => $client->id, 'name' => 'STK Fuarı']);
        $r = $this->postJson("/tasks/access/invite?type=project&id={$project->id}", ['name' => 'مصمم حر', 'email' => 'free@example.com', 'level' => 'edit'])->assertOk();
        $this->assertTrue($r->json('mailed'));
        $this->assertNotEmpty($r->json('link'));
        $this->assertStringContainsString('STK Fuarı', OutboxMail::where('kind', 'account.invite_guest')->firstOrFail()->html);
    }

    private function issuedInvoice(Client $client, User $by, array $extra = []): Invoice
    {
        $this->actingAs($by)->post('/finance/invoices', $extra + ['client_id' => $client->id, 'title' => 'تصميم جناح STK', 'currency' => 'USD',
            'items' => [['name' => 'تصميم', 'quantity' => 1, 'unit_price' => 1200]]])->assertSessionHasNoErrors();
        $inv = Invoice::latest('id')->first();
        $this->post("/finance/invoices/{$inv->id}/issue")->assertSessionHasNoErrors();

        return $inv->fresh();
    }

    public function test_invoice_and_quote_are_sent_from_their_pages_with_the_pdf(): void
    {
        $fin = $this->userWith(['finance.view' => 'all', 'finance.create' => 'all', 'finance.edit' => 'all', 'crm.view' => 'all', 'crm.edit' => 'all']);
        $fin->update(['email' => 'acc@insightpromedia.com']);
        $client = Client::factory()->create(['name' => 'ULFED', 'email' => 'info@ulfed.org']);
        $c = Contact::factory()->create(['client_id' => $client->id, 'email' => 'Billing@ulfed.org', 'name' => 'المحاسبة', 'is_primary' => true]);

        $this->actingAs($fin)->post('/finance/invoices', ['client_id' => $client->id, 'title' => 'مسودة', 'currency' => 'USD', 'items' => [['name' => 'x', 'quantity' => 1, 'unit_price' => 5]]]);
        $draft = Invoice::latest('id')->first();
        $this->get("/finance/invoices/{$draft->id}")->assertInertia(fn (Assert $p) => $p->where('mail', null));
        $this->post("/finance/invoices/{$draft->id}/email", ['to' => 'billing@ulfed.org', 'subject' => 's', 'message' => 'm'])->assertSessionHasErrors('to');

        $inv = $this->issuedInvoice($client, $fin, ['contact_id' => $c->id]);
        $this->get("/finance/invoices/{$inv->id}")->assertInertia(fn (Assert $p) => $p
            ->where('mail.to', 'billing@ulfed.org')->where('mail.recipients.1.email', 'info@ulfed.org')
            ->where('mail.subject', "فاتورة {$inv->number} — تصميم جناح STK")->where('mail.reply_to', 'acc@insightpromedia.com'));

        $this->post("/finance/invoices/{$inv->id}/email", ['to' => 'billing@ulfed.org', 'cc' => ['info@ulfed.org'], 'subject' => "فاتورة {$inv->number}", 'message' => "مرحباً،\nمرفق الفاتورة."])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $mail = OutboxMail::where('kind', 'client.invoice')->firstOrFail();
        $this->assertSame(['info@ulfed.org'], $mail->cc);
        $this->assertSame('acc@insightpromedia.com', $mail->reply_to);
        $this->assertSame("{$inv->number}.pdf", $mail->attachments[0]['name']);
        Storage::disk('local')->assertExists($mail->attachments[0]['path']);
        $this->assertDatabaseHas('activity_log', ['action' => 'finance.invoice_emailed', 'subject_id' => $inv->id]);

        Outbox::deliver();
        $email = $this->sent()[0];
        $pdf = collect($email->getAttachments())->first(fn ($a) => $a->getFilename() === "{$inv->number}.pdf");
        $this->assertSame('application/pdf', $pdf->getMediaType().'/'.$pdf->getMediaSubtype());
        $this->assertSame('acc@insightpromedia.com', $email->getReplyTo()[0]->getAddress());
        Storage::disk('local')->assertMissing($mail->attachments[0]['path']);
        $this->get("/finance/invoices/{$inv->id}")->assertInertia(fn (Assert $p) => $p->where('mail.sent.0.status', 'sent'));

        // Quote: issued only.
        $quote = Quote::factory()->create(['client_id' => $client->id, 'status' => 'sent', 'number' => 'QT-2026-0007', 'contact_id' => $c->id]);
        $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $p) => $p->where('mail.to', 'billing@ulfed.org'));
        $this->post("/crm/quotes/{$quote->id}/email", ['to' => 'billing@ulfed.org', 'subject' => 'عرض', 'message' => 'مرفق العرض'])->assertSessionHasNoErrors();
        $this->assertSame('QT-2026-0007.pdf', OutboxMail::where('kind', 'client.quote')->firstOrFail()->attachments[0]['name']);
        $draftQ = Quote::factory()->create(['client_id' => $client->id, 'status' => 'draft']);
        $this->post("/crm/quotes/{$draftQ->id}/email", ['to' => 'billing@ulfed.org', 'subject' => 'عرض', 'message' => 'm'])->assertSessionHasErrors('to');

        // Without the edit permission: no sending.
        $viewer = $this->userWith(['finance.view' => 'all']);
        $this->actingAs($viewer)->post("/finance/invoices/{$inv->id}/email", ['to' => 'billing@ulfed.org', 'subject' => 's', 'message' => 'm'])->assertForbidden();
    }

    public function test_clients_are_reminded_of_deliverables_waiting_for_them(): void
    {
        Carbon::setTestNow('2026-12-10 10:00');
        $client = Client::factory()->create(['name' => 'ULFED']);
        $project = Project::factory()->create(['client_id' => $client->id, 'name' => 'STK Fuarı']);
        $contact = Contact::factory()->create(['client_id' => $client->id, 'email' => 'contact@ulfed.org']);
        $portal = User::factory()->create(['email' => 'contact@ulfed.org', 'name' => 'أحمد']);
        $portal->forceFill(['is_guest' => true, 'client_id' => $client->id, 'contact_id' => $contact->id])->save();
        $d = new Deliverable(['project_id' => $project->id, 'client_id' => $client->id, 'title' => 'تصميم الجناح']);
        $d->forceFill(['status' => 'sent', 'sent_at' => now()->subDay()])->save();

        $this->artisan('mail:client-reminders')->assertSuccessful();
        $this->assertSame(0, OutboxMail::count(), 'not before 2 days');

        Carbon::setTestNow('2026-12-11 10:00');
        ClientMail::remindDeliverables();
        $mail = OutboxMail::where('kind', 'client.deliverables')->sole();
        $this->assertSame('contact@ulfed.org', $mail->to_email);
        $this->assertStringContainsString('تصميم الجناح', $mail->html);
        $this->assertStringContainsString(url("/portal/deliverables/{$d->id}"), $mail->html);

        Carbon::setTestNow('2026-12-12 10:00');
        ClientMail::remindDeliverables();
        $this->assertSame(1, OutboxMail::count(), 'every 3 days');
        Carbon::setTestNow('2026-12-14 10:00');
        ClientMail::remindDeliverables();
        $this->assertSame(2, OutboxMail::count());

        // Decided: no more reminders. Switched off: none at all.
        $d->forceFill(['status' => 'approved'])->save();
        Carbon::setTestNow('2026-12-20 10:00');
        ClientMail::remindDeliverables();
        $this->assertSame(2, OutboxMail::count());
        $d->forceFill(['status' => 'sent'])->save();
        $this->actingAs($this->admin())->put('/settings/mail/automation', ['enabled' => true, 'digest' => 'managers', 'deliverables' => false, 'invoices' => false])->assertSessionHasNoErrors();
        $this->assertSame(0, ClientMail::remindDeliverables());
    }

    public function test_overdue_invoice_reminders_go_to_the_client_when_switched_on(): void
    {
        $fin = $this->userWith(['finance.view' => 'all', 'finance.create' => 'all', 'finance.edit' => 'all']);
        $client = Client::factory()->create(['email' => 'info@ulfed.org']);
        $inv = $this->issuedInvoice($client, $fin, ['issue_date' => '2026-11-01', 'due_date' => '2026-11-10']);

        Carbon::setTestNow('2026-11-13 10:00'); // 3 days late
        $this->assertFalse(MailSettings::clientReminders()['invoices'], 'off by default');
        $this->assertSame(0, ClientMail::remindInvoices());

        Setting::put('mail.client_reminders', ['deliverables' => true, 'invoices' => true]);
        $this->assertSame(1, ClientMail::remindInvoices());
        $this->assertSame(0, ClientMail::remindInvoices(), 'once a day');
        $mail = OutboxMail::where('kind', 'client.invoice_overdue')->sole();
        $this->assertSame('info@ulfed.org', $mail->to_email);
        $this->assertSame("{$inv->number}.pdf", $mail->attachments[0]['name']);
        $this->assertSame('2026-11-13', $inv->fresh()->client_reminded_on->toDateString());

        Carbon::setTestNow('2026-11-14 10:00'); // 4 days: not a reminder day
        $this->assertSame(0, ClientMail::remindInvoices());
    }

    public function test_old_mail_is_pruned_with_its_files(): void
    {
        $m = Outbox::queue('a@example.com', 'x', [], ['attachments' => [['name' => 'a.pdf', 'content' => '%PDF', 'mime' => 'application/pdf']]]);
        $m->forceFill(['status' => 'failed', 'created_at' => now()->subDays(367)])->save();
        $kept = Outbox::queue('c@example.com', 'z', []);
        $kept->forceFill(['status' => 'sent', 'created_at' => now()->subDays(300)])->save();
        Outbox::queue('b@example.com', 'y', []);
        $this->artisan('mail:prune')->assertSuccessful();
        $this->assertSame(['b@example.com', 'c@example.com'], OutboxMail::orderBy('to_email')->pluck('to_email')->all(), 'kept a year');
        Storage::disk('local')->assertMissing($m->attachments[0]['path']);
    }

    public function test_a_client_that_does_not_use_email_gets_no_reminders_and_can_stop_them_from_the_link(): void
    {
        Carbon::setTestNow('2026-12-10 10:00');
        $client = Client::factory()->create(['name' => 'ULFED', 'email' => 'info@ulfed.org']);
        $project = Project::factory()->create(['client_id' => $client->id]);
        $portal = User::factory()->create(['email' => 'contact@ulfed.org']);
        $portal->forceFill(['is_guest' => true, 'client_id' => $client->id])->save();
        $d = new Deliverable(['project_id' => $project->id, 'client_id' => $client->id, 'title' => 'تصميم الجناح']);
        $d->forceFill(['status' => 'sent', 'sent_at' => now()->subDays(3)])->save();

        // The reminder carries the stop link and the one-click header.
        $this->assertSame(1, ClientMail::remindDeliverables());
        $mail = OutboxMail::sole();
        $this->assertNotNull($mail->unsubscribe_url);
        $this->assertStringContainsString('أوقفوها من هنا', $mail->html);
        Outbox::deliver();
        $headers = $this->sent()[0]->getHeaders();
        $this->assertSame("<{$mail->unsubscribe_url}>", $headers->get('List-Unsubscribe')->getBodyAsString());
        $this->assertSame('List-Unsubscribe=One-Click', $headers->get('List-Unsubscribe-Post')->getBodyAsString());

        // Opening the link only asks (mail scanners open links); the button stops them. A tampered link does nothing.
        $this->get($mail->unsubscribe_url)->assertOk()->assertSee('نعم، أوقفوها');
        $this->assertFalse($client->fresh()->mail_opt_out);
        $other = Client::factory()->create();
        $this->post(str_replace("/{$client->id}?", "/{$other->id}?", $mail->unsubscribe_url))->assertForbidden();
        $this->assertFalse($other->fresh()->mail_opt_out);
        $this->post($mail->unsubscribe_url)->assertOk()->assertSee('أُوقفت الرسائل التلقائية');
        $this->assertTrue($client->fresh()->mail_opt_out);
        $this->assertSame('link', $client->fresh()->mail_opt_out_source);

        Carbon::setTestNow('2026-12-20 10:00');
        $this->assertSame(0, ClientMail::remindDeliverables());

        // The team turns them back on from the client page (and can turn them off there too).
        $crm = $this->userWith(['crm.view' => 'all', 'crm.edit' => 'all']);
        $this->actingAs($crm)->get("/crm/clients/{$client->id}")->assertInertia(fn (Assert $p) => $p->where('client.mail_opt_out', true)->where('client.mail_opt_out_source', 'link'));
        $this->put("/crm/clients/{$client->id}/mail", ['opt_out' => false])->assertSessionHasNoErrors();
        $this->assertSame(1, ClientMail::remindDeliverables());
        $this->put("/crm/clients/{$client->id}/mail", ['opt_out' => true]);
        $this->assertSame('team', $client->fresh()->mail_opt_out_source);
        $this->actingAs($this->admin())->get('/settings/mail')->assertInertia(fn (Assert $p) => $p->where('optedOut.0.name', 'ULFED'));
        $this->actingAs($this->userWith(['crm.view' => 'all']))->put("/crm/clients/{$client->id}/mail", ['opt_out' => false])->assertForbidden();
    }

    public function test_contract_and_statement_are_sent_with_their_pdf(): void
    {
        $user = $this->userWith(['crm.view' => 'all', 'crm.edit' => 'all', 'finance.view' => 'all', 'finance.create' => 'all', 'finance.edit' => 'all']);
        $client = Client::factory()->create(['name' => 'ULFED', 'email' => 'info@ulfed.org']);
        $client->forceFill(['mail_opt_out' => true])->save();

        $draft = \App\Models\Contract::factory()->create(['client_id' => $client->id, 'status' => 'draft']);
        $this->actingAs($user)->get("/crm/contracts/{$draft->id}")->assertInertia(fn (Assert $p) => $p->where('mail', null));
        $this->post("/crm/contracts/{$draft->id}/email", ['to' => 'info@ulfed.org', 'subject' => 's', 'message' => 'm'])->assertSessionHasErrors('to');

        $contract = \App\Models\Contract::factory()->create(['client_id' => $client->id, 'status' => 'sent', 'number' => 'CT-2026-0003', 'title' => 'إدارة حسابات']);
        $this->get("/crm/contracts/{$contract->id}")->assertInertia(fn (Assert $p) => $p->where('mail.to', 'info@ulfed.org')->where('mail.opted_out', true));
        $this->post("/crm/contracts/{$contract->id}/email", ['to' => 'info@ulfed.org', 'subject' => 'عقد', 'message' => 'مرفق العقد للتوقيع'])->assertSessionHasNoErrors();
        $c = OutboxMail::where('kind', 'client.contract')->sole();
        $this->assertSame('CT-2026-0003.pdf', $c->attachments[0]['name']);
        $this->assertNull($c->unsubscribe_url, 'sent by hand: no stop link');

        $this->issuedInvoice($client, $user, ['issue_date' => '2026-11-01', 'due_date' => '2026-11-20']);
        $this->get("/finance/statements/{$client->id}?from=2026-01-01&to=2026-11-30")->assertInertia(fn (Assert $p) => $p->where('mail.to', 'info@ulfed.org'));
        $this->get("/finance/statements/{$client->id}/pdf?from=2026-01-01&to=2026-11-30")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post("/finance/statements/{$client->id}/email?from=2026-01-01&to=2026-11-30", ['to' => 'info@ulfed.org', 'subject' => 'كشف حساب', 'message' => 'مرفق كشف الحساب'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $st = OutboxMail::where('kind', 'client.statement')->sole();
        $this->assertStringEndsWith('2026-11-30.pdf', $st->attachments[0]['name']);
        $this->assertStringContainsString('1,200.00 USD', $st->html);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($st->attachments[0]['path']));

        $this->actingAs($this->userWith(['finance.view' => 'all']))
            ->post("/finance/statements/{$client->id}/email", ['to' => 'info@ulfed.org', 'subject' => 's', 'message' => 'm'])->assertForbidden();
    }
}
