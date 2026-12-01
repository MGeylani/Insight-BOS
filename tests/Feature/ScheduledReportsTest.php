<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Deliverable;
use App\Models\OutboxMail;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Setting;
use App\Models\User;
use App\Services\Mail\MailSettings;
use App\Services\Reports\ClientMonthlyReport;
use App\Services\Reports\WeeklyReport;
use App\Services\Tasks\TaskLists;
use App\Services\Tasks\Tasks;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScheduledReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, TaskSeeder::class]);
        Storage::fake('local');
    }

    private function portalUser(Client $client, string $email = 'contact@ulfed.org'): User
    {
        $contact = Contact::factory()->create(['client_id' => $client->id, 'email' => $email]);
        $u = User::factory()->create(['email' => $email, 'name' => 'أحمد']);
        $u->forceFill(['is_guest' => true, 'client_id' => $client->id, 'contact_id' => $contact->id])->save();

        return $u;
    }

    public function test_weekly_report_goes_to_admins_on_the_first_work_day_with_what_each_may_see(): void
    {
        // Sunday 13 Dec 2026 (the agency's week starts on Sunday): last week = 6–12 Dec.
        $this->travelTo(Carbon::parse('2026-12-13 08:15'));
        $admin = $this->admin();
        $pm = $this->userWith(['reports.view' => 'all', 'projects.view' => 'all']);
        Project::factory()->create(['name' => 'معرض STK', 'status' => 'active', 'due_date' => '2026-12-01']);

        $this->artisan('reports:weekly')->assertSuccessful();
        $mail = OutboxMail::where('kind', 'report.weekly')->sole();
        $this->assertSame($admin->id, $mail->user_id);
        $this->assertStringContainsString('2026-12-06', $mail->subject);
        foreach (['صحة المشاريع', 'المهام', 'استغلال الفريق', 'المبيعات', 'الحضور', 'المالية', 'معرض STK'] as $text) {
            $this->assertStringContainsString($text, $mail->html);
        }
        $this->assertStringContainsString(e(url('/reports/projects?from=2026-12-06&to=2026-12-12')), $mail->html);

        // Once a week; not on other days.
        WeeklyReport::send();
        $this->assertSame(1, OutboxMail::where('kind', 'report.weekly')->count());
        $this->travelTo(Carbon::parse('2026-12-14 08:15'));
        $this->assertSame(0, WeeklyReport::send());

        // Chosen recipients: each gets only the reports they may open.
        WeeklyReport::save(['enabled' => true, 'recipients' => [$pm->id]]);
        [$subject, $m] = WeeklyReport::mailFor($pm->fresh(), today());
        $this->assertSame(['صحة المشاريع', 'استغلال الفريق'], array_column($m['items'], 'title'), 'reports.view «الكل» also opens utilization');
        $this->assertNull(WeeklyReport::mailFor($this->userWith(['tasks.view' => 'all']), today()), 'no reports.view: nothing to send');
        $this->travelTo(Carbon::parse('2026-12-20 08:15'));
        $this->assertSame(1, WeeklyReport::send());
        $this->assertSame($pm->id, OutboxMail::where('kind', 'report.weekly')->latest('id')->first()->user_id);

        // Switched off.
        WeeklyReport::save(['enabled' => false, 'recipients' => [$pm->id]]);
        $this->travelTo(Carbon::parse('2026-12-27 08:15'));
        $this->assertSame(0, WeeklyReport::send());
    }

    public function test_weekly_settings_are_saved_from_the_mail_page(): void
    {
        $admin = $this->admin();
        $boss = $this->userWith(['reports.view' => 'all']);
        $this->actingAs($admin)->get('/settings/mail')->assertInertia(fn (Assert $p) => $p
            ->where('weekly.enabled', true)->where('weekly.recipients', [])
            ->where('staff', fn ($s) => collect($s)->pluck('id')->sort()->values()->all() === collect([$admin->id, $boss->id])->sort()->values()->all())
            ->where('reminders.monthly_report', false));
        $this->put('/settings/mail/automation', ['enabled' => true, 'digest' => 'managers', 'deliverables' => true, 'invoices' => false, 'monthly_report' => true,
            'weekly_enabled' => true, 'weekly_recipients' => [$boss->id]])->assertSessionHasNoErrors();
        $this->assertSame(['enabled' => true, 'recipients' => [$boss->id]], WeeklyReport::settings());
        $this->assertTrue(MailSettings::clientReminders()['monthly_report']);
        // The older form (without the weekly fields) leaves them as they are.
        $this->put('/settings/mail/automation', ['enabled' => true, 'digest' => 'managers', 'deliverables' => true, 'invoices' => false])->assertSessionHasNoErrors();
        $this->assertSame([$boss->id], WeeklyReport::settings()['recipients']);
    }

    /** A client with a project in November: one task done, a milestone done, a deliverable approved and one waiting. */
    private function november(): array
    {
        $this->travelTo(Carbon::parse('2026-11-10 10:00'));
        $client = Client::factory()->create(['name' => 'ULFED']);
        $project = Project::factory()->create(['client_id' => $client->id, 'name' => 'معرض STK Fuarı', 'status' => 'active', 'due_date' => '2027-01-20']);
        $list = TaskLists::create($client, $project, ['name' => 'عام'], null, false);
        $boss = $this->admin();
        $t = Tasks::create($list, ['title' => 'تصميم الجناح'], $boss);
        $t->forceFill(['completed_at' => '2026-11-12 10:00'])->saveQuietly();
        $internal = Tasks::create($list, ['title' => 'داخلية'], $boss);
        $internal->forceFill(['completed_at' => '2026-11-12 10:00', 'is_internal' => true])->saveQuietly();
        (new ProjectMilestone(['project_id' => $project->id, 'title' => 'الهوية', 'status' => 'done']))->forceFill(['done_at' => '2026-11-20 10:00'])->save();
        ProjectMilestone::create(['project_id' => $project->id, 'title' => 'التركيب', 'status' => 'pending', 'due_date' => '2026-12-15']);
        $ok = new Deliverable(['project_id' => $project->id, 'client_id' => $client->id, 'title' => 'تصاميم الجناح']);
        $ok->forceFill(['status' => 'approved', 'sent_at' => '2026-11-15 10:00', 'approved_at' => '2026-11-18 10:00'])->save();
        $wait = new Deliverable(['project_id' => $project->id, 'client_id' => $client->id, 'title' => 'فيديو الافتتاح']);
        $wait->forceFill(['status' => 'sent', 'sent_at' => '2026-11-28 10:00'])->save();

        return [$client, $project];
    }

    public function test_monthly_report_data_shows_only_what_the_client_may_see(): void
    {
        [$client] = $this->november();
        $this->travelTo(Carbon::parse('2026-12-01 09:30'));
        $d = ClientMonthlyReport::data($client, '2026-11');
        $this->assertSame('تشرين الثاني 2026', $d['label']);
        $this->assertSame(['projects' => 1, 'tasks_done' => 1, 'sent' => 2, 'approved' => 1, 'milestones' => 1, 'requests' => 0], $d['totals']);
        $this->assertSame(['الهوية'], $d['projects'][0]['milestones_done']);
        $this->assertSame('فيديو الافتتاح', $d['waiting'][0]['title']);
        $this->assertSame('التركيب', $d['next'][0]['title']);
        $this->assertNotNull($d['finance']);
        Setting::put('portal.show_finance', false);
        $this->assertNull(ClientMonthlyReport::data($client, '2026-11')['finance'], 'no finance when the portal hides it');
        Setting::put('portal.show_finance', true);
        $this->assertSame(0.0, ClientMonthlyReport::data($client, '2026-11')['finance']['invoiced_usd']);
        $this->assertStringStartsWith('%PDF', ClientMonthlyReport::pdf($client, '2026-11'));
        $this->assertSame([['month' => '2026-11', 'label' => 'تشرين الثاني 2026']], ClientMonthlyReport::months($client));
    }

    public function test_portal_lists_months_and_opens_only_its_own_finished_months(): void
    {
        [$client] = $this->november();
        $this->travelTo(Carbon::parse('2026-12-05 10:00'));
        $u = $this->portalUser($client);
        $this->actingAs($u)->get('/portal/reports')->assertOk()->assertInertia(fn (Assert $p) => $p->component('portal/Reports')->where('months.0.month', '2026-11'));
        $this->get('/portal/reports/2026-11')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/portal/reports/2026-12')->assertNotFound();
        // Another client's account sees its own (empty) list.
        $other = $this->portalUser(Client::factory()->create(), 'x@other.org');
        $this->actingAs($other)->get('/portal/reports')->assertInertia(fn (Assert $p) => $p->where('months', []));
        // Staff open it from the client page.
        $staff = $this->userWith(['crm.view' => 'all']);
        $this->actingAs($staff)->get("/crm/clients/{$client->id}")->assertInertia(fn (Assert $p) => $p->where('monthlyReports.0.month', '2026-11'));
        $this->get("/crm/clients/{$client->id}/monthly-report/2026-11")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->userWith(['crm.view' => 'own']))->get("/crm/clients/{$client->id}/monthly-report/2026-11")->assertForbidden();
    }

    public function test_monthly_report_is_emailed_on_the_first_when_switched_on(): void
    {
        [$client] = $this->november();
        $this->portalUser($client);
        $quiet = Client::factory()->create(['name' => 'بلا مشاريع']);
        Contact::factory()->create(['client_id' => $quiet->id, 'email' => 'q@quiet.org']);
        $noPortal = Client::factory()->create(['name' => 'عطاء']);
        Contact::factory()->create(['client_id' => $noPortal->id, 'email' => 'info@ataa.org', 'is_primary' => true]);
        Project::factory()->create(['client_id' => $noPortal->id, 'status' => 'active']);

        $this->travelTo(Carbon::parse('2026-12-01 09:30'));
        $this->artisan('reports:client-monthly')->assertSuccessful();
        $this->assertSame(0, OutboxMail::where('kind', 'client.monthly_report')->count(), 'off by default');

        Setting::put('mail.client_reminders', ['deliverables' => true, 'invoices' => false, 'monthly_report' => true]);
        $this->assertSame(2, ClientMonthlyReport::sendAll());
        $mails = OutboxMail::where('kind', 'client.monthly_report')->orderBy('id')->get();
        $this->assertSame(['contact@ulfed.org', 'info@ataa.org'], $mails->pluck('to_email')->all());
        $this->assertStringContainsString('تشرين الثاني 2026', $mails[0]->subject);
        $this->assertStringContainsString('/portal/reports', $mails[0]->html);
        $this->assertStringNotContainsString('/portal/reports', $mails[1]->html, 'no portal account: no portal button');
        $this->assertCount(1, $mails[0]->attachments);
        $this->assertStringEndsWith('2026-11.pdf', $mails[0]->attachments[0]['name']);

        // Once a month; not on other days; not to clients who stopped automatic email.
        $this->assertSame(0, ClientMonthlyReport::sendAll());
        $this->travelTo(Carbon::parse('2026-12-02 09:30'));
        $this->assertSame(0, ClientMonthlyReport::sendAll());
        $this->travelTo(Carbon::parse('2027-01-01 09:30'));
        $client->forceFill(['mail_opt_out' => true])->save();
        $this->assertSame(1, ClientMonthlyReport::sendAll());
        $this->assertSame('info@ataa.org', OutboxMail::latest('id')->first()->to_email);
    }

    public function test_texts_are_editable_and_previewable(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/settings/mail-texts')->assertInertia(fn (Assert $p) => $p
            ->where('groups.reports', 'التقارير المجدولة')
            ->where('messages', fn ($m) => collect($m)->pluck('key')->intersect(['report.weekly', 'client.monthly_report'])->count() === 2));
        $this->post('/settings/mail-texts/client.monthly_report/preview', ['subject' => 'تقرير {الشهر}', 'title' => '', 'body' => 'مرحباً {الاسم}'])->assertOk();
    }
}
