<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Deliverable;
use App\Models\Invoice;
use App\Models\OutboxMail;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Services\Mail\ClientMail;
use App\Services\Mail\MailTexts;
use App\Services\Mail\NotificationPrefs;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Phase 8 (`phase-8-mail-texts`): subject, title and body of each email edited from «نصوص الرسائل». */
class MailTextsTest extends TestCase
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

    public function test_every_message_has_valid_defaults_with_known_variables_only(): void
    {
        $this->assertCount(15, MailTexts::catalog());
        foreach (MailTexts::catalog() as $key => $m) {
            $this->assertArrayHasKey($m['group'], config('mail_texts.groups'), $key);
            $this->assertSame([], MailTexts::unknown($key, MailTexts::defaults($key)), $key);
            foreach ($m['vars'] as $v) {
                $this->assertArrayHasKey($v, config('mail_texts.vars'), "$key: $v");
            }
            $c = MailTexts::compose($key, MailTexts::samples($key));
            $this->assertNotSame('', $c['subject'], $key);
            $this->assertStringNotContainsString('{', $c['subject'].$c['title'].$c['text'], $key);
        }
    }

    public function test_compose_fills_variables_drops_lines_with_empty_ones_and_splits_at_the_button(): void
    {
        $c = MailTexts::compose('client.invoice', [
            'رقم_الفاتورة' => 'INV-1', 'عنوان_الفاتورة' => 'تصميم', 'المبلغ' => '100.00 USD', 'المدفوع' => '', 'المتبقي' => '100.00 USD', 'تاريخ_الاستحقاق' => '',
        ]);
        $this->assertSame('فاتورة INV-1 — تصميم', $c['subject']);
        $this->assertSame('فاتورة INV-1', $c['title']);
        $this->assertSame(['مرفق فاتورة INV-1 (تصميم) بمبلغ 100.00 USD.', 'شكراً لتعاملكم معنا.'], $c['lines']);

        $c = MailTexts::compose('account.reset', ['الاسم' => 'عمر', 'النظام' => 'Insight BOS', 'مدة_الرابط' => '3 أيام', 'الرابط' => 'x', 'البريد' => 'o@x']);
        $this->assertSame(['مرحباً عمر،', 'وصلنا طلب لإعادة تعيين كلمة مرور حسابك في Insight BOS.'], $c['lines']);
        $this->assertStringStartsWith('الرابط صالح 3 أيام.', $c['after'][0]);

        // Unknown names stay as written; texts given for a preview win over the saved ones.
        $c = MailTexts::compose('notify.instant', ['الاسم' => 'ريم', 'عنوان_الإشعار' => 'مهمة', 'نص_الإشعار' => ''], ['subject' => '{عنوان_الإشعار} {مجهول}', 'body' => "أهلاً {الاسم}\n{نص_الإشعار}\nتحياتي"]);
        $this->assertSame('مهمة {مجهول}', $c['subject']);
        $this->assertSame(["أهلاً ريم\nتحياتي"], $c['lines']);

        $this->assertSame('تسليم واحد', MailTexts::count(1, ['تسليم واحد', 'تسليمان', 'تسليمات', 'تسليماً']));
        $this->assertSame('تسليمان', MailTexts::count(2, ['تسليم واحد', 'تسليمان', 'تسليمات', 'تسليماً']));
        $this->assertSame('7 تسليمات', MailTexts::count(7, ['تسليم واحد', 'تسليمان', 'تسليمات', 'تسليماً']));
        $this->assertSame('12 تسليماً', MailTexts::count(12, ['تسليم واحد', 'تسليمان', 'تسليمات', 'تسليماً']));
    }

    public function test_admin_edits_restores_and_previews_texts(): void
    {
        $admin = $this->admin();
        $this->actingAs($this->userWith(['finance.view' => 'all']))->get('/settings/mail-texts')->assertForbidden();

        $this->actingAs($admin)->get('/settings/mail-texts')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('settings/MailTexts')->has('messages', 15)->where('messages.0.key', 'account.invite_team')->where('messages.0.changed', false));

        // Saving: an unknown variable is kept and flagged.
        $this->put('/settings/mail-texts/account.reset', ['subject' => 'استعادة الدخول إلى {النظام}', 'title' => '', 'body' => "أهلاً {الاسم} {اللقب}\n\n{الزر}\n\nشكراً"])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, '{اللقب}'));
        $this->assertSame('استعادة الدخول إلى {النظام}', MailTexts::get('account.reset')['subject']);
        $this->get('/settings/mail-texts')->assertInertia(fn (Assert $p) => $p->where('messages.3.key', 'account.reset')->where('messages.3.changed', true));

        $this->put('/settings/mail-texts/account.reset', ['subject' => '', 'body' => ''])->assertSessionHasErrors(['subject', 'body']);
        $this->put('/settings/mail-texts/nothing.here', ['subject' => 'x', 'body' => 'y'])->assertNotFound();

        // Preview renders the real template with sample values, without saving.
        $r = $this->postJson('/settings/mail-texts/client.invoice_overdue/preview', ['subject' => 'تذكير {رقم_الفاتورة}', 'title' => 'عنوان', 'body' => "مرحباً {الاسم}\nعليكم {المتبقي} {خطأ}"])->assertOk();
        $this->assertSame('تذكير INV-2026-0042', $r->json('subject'));
        $this->assertStringContainsString('عليكم 750.00 USD {خطأ}', $r->json('html'));
        $this->assertStringContainsString('أوقفوها من هنا', $r->json('html'));
        $this->assertSame(['خطأ'], $r->json('unknown'));
        $this->assertNull(Setting::get('mail.texts')['client.invoice_overdue'] ?? null);

        // Restore = the default again; saving the default text keeps nothing.
        $this->delete('/settings/mail-texts/account.reset')->assertSessionHas('success');
        $this->assertSame(MailTexts::defaults('account.reset'), MailTexts::get('account.reset'));
        $this->put('/settings/mail-texts/client.quote', MailTexts::defaults('client.quote'))->assertSessionHasNoErrors();
        $this->assertSame([], MailTexts::overrides());
    }

    public function test_edited_texts_are_what_goes_out(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put('/settings/mail-texts/account.reset', ['subject' => 'رابط جديد لـ {الاسم}', 'title' => 'كلمة مرور جديدة', 'body' => "يا {الاسم}، هذا رابطك.\n{الزر}\nصالح {مدة_الرابط} فقط."]);
        $this->put('/settings/mail-texts/notify.instant', ['subject' => '[BOS] {عنوان_الإشعار}', 'title' => '{عنوان_الإشعار}', 'body' => "{نص_الإشعار}\n\nفريق {الشركة}"]);
        $this->put('/settings/mail-texts/client.invoice', ['subject' => 'الفاتورة {رقم_الفاتورة}', 'title' => 'فاتورتكم {رقم_الفاتورة}', 'body' => "السادة {العميل}،\nالمبلغ {المبلغ}.\nالمدفوع {المدفوع}."]);
        $this->post('/logout');

        // Forgot password.
        User::factory()->create(['name' => 'عمر', 'email' => 'omar@example.com']);
        $this->post('/forgot-password', ['email' => 'omar@example.com']);
        $mail = OutboxMail::where('kind', 'account.reset')->sole();
        $this->assertSame('رابط جديد لـ عمر', $mail->subject);
        $this->assertStringContainsString('كلمة مرور جديدة', $mail->html);
        $this->assertStringContainsString('يا عمر، هذا رابطك.', $mail->html);
        // The text after {الزر} comes under the button.
        $this->assertGreaterThan(mb_strpos($mail->html, '/reset-password/'), mb_strpos($mail->html, 'صالح 3 أيام فقط.'));

        // An instant notification email; the empty body line is dropped.
        $u = User::factory()->create(['name' => 'ريم', 'email' => 'reem@example.com']);
        NotificationPrefs::mailNow($u, ['kind' => 'task.assigned', 'title' => 'أُسندت إليك مهمة', 'url' => '/tasks/1']);
        $n = OutboxMail::where('kind', 'notify.task.assigned')->sole();
        $this->assertSame('[BOS] أُسندت إليك مهمة', $n->subject);
        $this->assertStringContainsString('فريق Insight Media', $n->html);

        // The invoice send dialog starts from the edited text (nothing paid → that line is dropped); the title is used when sending.
        $fin = $this->userWith(['finance.view' => 'all', 'finance.create' => 'all', 'finance.edit' => 'all']);
        $client = Client::factory()->create(['name' => 'ULFED', 'email' => 'info@ulfed.org']);
        $this->actingAs($fin)->post('/finance/invoices', ['client_id' => $client->id, 'title' => 'تصميم', 'currency' => 'USD', 'items' => [['name' => 'x', 'quantity' => 1, 'unit_price' => 300]]]);
        $inv = Invoice::latest('id')->first();
        $this->post("/finance/invoices/{$inv->id}/issue")->assertSessionHasNoErrors();
        $inv->refresh();
        $draft = ClientMail::draft($inv, $fin);
        $this->assertSame("الفاتورة {$inv->number}", $draft['subject']);
        $this->assertSame("السادة ULFED،\nالمبلغ 300.00 USD.", $draft['message']);
        $this->post("/finance/invoices/{$inv->id}/email", ['to' => 'info@ulfed.org', 'subject' => $draft['subject'], 'message' => $draft['message']])->assertSessionHasNoErrors();
        $this->assertStringContainsString("فاتورتكم {$inv->number}", OutboxMail::where('kind', 'client.invoice')->sole()->html);
    }

    public function test_reminders_and_contract_texts(): void
    {
        $this->actingAs($this->admin())->put('/settings/mail-texts/client.deliverables', ['subject' => '{العميل}: {التسليمات} تنتظر', 'title' => 'تنتظركم', 'body' => 'أقدمها: {أول_تسليم} ({العدد})']);

        Carbon::setTestNow('2026-12-11 10:00');
        $client = Client::factory()->create(['name' => 'ULFED']);
        $project = Project::factory()->create(['client_id' => $client->id]);
        $contact = Contact::factory()->create(['client_id' => $client->id, 'email' => 'c@ulfed.org']);
        $portal = User::factory()->create(['email' => 'c@ulfed.org']);
        $portal->forceFill(['is_guest' => true, 'client_id' => $client->id, 'contact_id' => $contact->id])->save();
        foreach (['الجناح', 'الفيديو'] as $i => $t) {
            $d = new Deliverable(['project_id' => $project->id, 'client_id' => $client->id, 'title' => $t]);
            $d->forceFill(['status' => 'sent', 'sent_at' => now()->subDays(5 - $i)])->save();
        }
        ClientMail::remindDeliverables();
        $mail = OutboxMail::where('kind', 'client.deliverables')->sole();
        $this->assertSame('ULFED: تسليمان تنتظر', $mail->subject);
        $this->assertStringContainsString('أقدمها: الجناح (2)', $mail->html);
        $this->assertStringContainsString('الفيديو', $mail->html, 'the list stays');

        // A contract awaiting signature and a signed one start from different texts.
        $contract = Contract::factory()->create(['client_id' => $client->id, 'status' => 'sent', 'number' => 'CT-1', 'title' => 'إدارة الحسابات']);
        $this->assertSame('client.contract_sign', ClientMail::textKey($contract));
        $this->assertStringContainsString('للمراجعة والتوقيع', ClientMail::draft($contract, $this->admin())['message']);
        $contract->forceFill(['status' => 'active'])->saveQuietly();
        $this->assertSame('client.contract', ClientMail::textKey($contract));
        $this->assertStringNotContainsString('التوقيع', ClientMail::draft($contract, $this->admin())['message']);
    }
}
