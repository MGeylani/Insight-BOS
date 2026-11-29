<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Import\Importer;
use App\Support\SheetReader;
use App\Support\Xlsx;
use Database\Seeders\AssetCategorySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Phase 7, step 5: import from Excel / CSV with a preview and duplicate detection. */
class ImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, AssetCategorySeeder::class]);
        Storage::fake('local');
        $this->actingAs($this->admin());
    }

    /** @param list<list<mixed>> $rows */
    private function xlsx(array $rows, string $name = 'data.xlsx'): UploadedFile
    {
        $x = new Xlsx;
        $s = $x->sheet('بيانات');
        foreach ($rows as $r) {
            $s->row($r);
        }
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $x->save($path);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function csv(string $text, string $name = 'data.csv'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        file_put_contents($path, $text);

        return new UploadedFile($path, $name, null, null, true);
    }

    /** Upload, return the preview token. */
    private function upload(string $type, UploadedFile $file): string
    {
        $r = $this->post('/settings/import', ['type' => $type, 'file' => $file])->assertSessionHasNoErrors()->assertRedirect();
        parse_str((string) parse_url($r->headers->get('Location'), PHP_URL_QUERY), $q);

        return $q['preview'];
    }

    public function test_reader_handles_xlsx_and_csv(): void
    {
        $file = $this->xlsx([['الاسم', 'المبلغ', 'التاريخ', 'نعم؟'], ['سارة', 1200.5, new \DateTime('2026-12-31'), true], [null, null, null, null], ['علي', 300, '2026-01-05', false]]);
        $rows = SheetReader::read($file->getRealPath(), 'xlsx');
        $this->assertSame([['الاسم', 'المبلغ', 'التاريخ', 'نعم؟'], ['سارة', '1200.5', '2026-12-31', '1'], ['علي', '300', '2026-01-05', '0']], $rows);

        $csv = $this->csv("\xEF\xBB\xBFالاسم;المبلغ\nسارة;\"1,200\"\n\nعلي;300\n");
        $this->assertSame([['الاسم', 'المبلغ'], ['سارة', '1,200'], ['علي', '300']], SheetReader::read($csv->getRealPath(), 'csv'));
        $this->post('/settings/import', ['type' => 'clients', 'file' => UploadedFile::fake()->create('x.pdf', 5)])->assertSessionHasErrors('file');
    }

    public function test_clients_preview_marks_errors_and_duplicates_then_imports_the_rest(): void
    {
        Client::factory()->create(['name' => 'ULFED']);
        $token = $this->upload('clients', $this->xlsx([
            ['اسم العميل *', 'النوع', 'البريد', 'العملة', 'جهة الاتصال', 'بريد جهة الاتصال', 'عمود غريب'],
            ['جمعية عطاء', 'منظمة / جمعية', 'info@ataa.test', 'usd', 'منى', 'mona@ataa.test', 'x'],
            ['ulfed', '', '', '', '', '', ''],                       // exists (case-insensitive)
            ['شركة البركة', 'مصنع', 'not-an-email', 'EUR', '', '', ''], // unknown type, bad email, inactive currency
            ['', 'شركة', '', '', '', '', ''],                         // name missing
            ['جمعية عطاء', '', '', '', '', '', ''],                   // repeated in the file
            ['مؤسسة النور', '', '', 'TRY', '', '', ''],
        ]));
        $this->get("/settings/import?preview=$token")->assertOk()->assertInertia(fn (Assert $p) => $p->component('settings/Import')
            ->where('preview.counts', ['ok' => 2, 'duplicate' => 2, 'error' => 2, 'total' => 6])
            ->where('preview.unknown', ['عمود غريب'])->where('preview.rows.0.status', 'ok')->where('preview.rows.1.status', 'duplicate')
            ->where('preview.rows.2.status', 'error')->has('preview.rows.2.errors', 3)->where('preview.rows.4.status', 'duplicate')->missing('preview.rows.0.data'));
        $this->assertSame(1, Client::count());

        // Someone else cannot use the preview.
        $other = $this->admin();
        $this->actingAs($other)->post('/settings/import/run', ['token' => $token])->assertNotFound();

        $this->actingAs(User::where('is_super_admin', true)->orderBy('id')->first())->post('/settings/import/run', ['token' => $token])->assertRedirect('/settings/import')->assertSessionHas('import_result.created', 2);
        $ataa = Client::where('name', 'جمعية عطاء')->firstOrFail();
        $this->assertSame('organization', $ataa->type);
        $this->assertSame('USD', $ataa->currency);
        $this->assertSame('mona@ataa.test', Contact::where('client_id', $ataa->id)->where('is_primary', true)->value('email'));
        $this->assertSame('TRY', Client::where('name', 'مؤسسة النور')->value('currency'));
        $this->post('/settings/import/run', ['token' => $token])->assertNotFound(); // used once
    }

    public function test_missing_required_column_blocks_the_file(): void
    {
        $token = $this->upload('services', $this->csv("الخدمة,السعر\nتصميم شعار,300\n"));
        $this->get("/settings/import?preview=$token")->assertInertia(fn (Assert $p) => $p->where('preview.missing', ['التصنيف'])->where('preview.counts.ok', 0));
        $this->post('/settings/import/run', ['token' => $token])->assertSessionHas('import_result.created', 0);
        $this->assertSame(0, Service::count());
    }

    public function test_contacts_employees_services_and_assets(): void
    {
        $client = Client::factory()->create(['name' => 'ULFED']);
        Contact::create(['client_id' => $client->id, 'name' => 'قديم', 'is_primary' => true]);
        $this->post('/settings/import/run', ['token' => $this->upload('contacts', $this->csv("العميل,الاسم,البريد,أساسي\nULFED,سارة,sara@ulfed.test,نعم\nغير موجود,علي,,\n"))]);
        $this->assertSame('سارة', Contact::where('client_id', $client->id)->where('is_primary', true)->value('name'));
        $this->assertSame(2, Contact::count());

        $this->post('/settings/import/run', ['token' => $this->upload('employees', $this->xlsx([
            ['الاسم', 'البريد', 'القسم', 'نوع التوظيف', 'تاريخ المباشرة', 'الراتب الأساسي', 'عملة الراتب', 'يدخل النظام'],
            ['أحمد', 'Ahmad@Insight.test', 'التصميم', 'دوام كامل', '01/03/2025', '1,200', 'USD', 'نعم'],
            ['خالد', 'khaled@insight.test', 'التصميم', 'مستقل', '', '', '', 'لا'],
            ['مكرر', 'ahmad@insight.test', '', '', '', '', '', ''],
        ]))])->assertSessionHas('import_result.created', 2);
        $ahmad = User::where('email', 'ahmad@insight.test')->firstOrFail();
        $e = Employee::where('user_id', $ahmad->id)->firstOrFail();
        $this->assertSame('2025-03-01', $e->hire_date->toDateString());
        $this->assertSame('1200.00', $e->base_salary);
        $this->assertSame(1, Department::where('name', 'التصميم')->count());
        $this->assertNotNull($e->employee_no);
        $this->assertTrue($ahmad->is_active);
        $this->assertSame([], $ahmad->permissionMap());
        $khaled = User::where('email', 'khaled@insight.test')->firstOrFail();
        $this->assertFalse($khaled->is_active);
        $this->assertTrue($khaled->isContractor());

        ServiceCategory::create(['name' => 'تصميم', 'tax_rate' => 0]);
        $this->post('/settings/import/run', ['token' => $this->upload('services', $this->csv("الخدمة,التصنيف,السعر,الوحدة\nشعار,تصميم,300,مشروع\nإدارة منصات,سوشال ميديا,500,شهر\n"))])->assertSessionHas('import_result.created', 2);
        $this->assertSame(2, ServiceCategory::count());
        $this->assertSame('500.00', Service::where('name', 'إدارة منصات')->value('price'));
        // The same file again: everything exists.
        $again = $this->upload('services', $this->csv("الخدمة,التصنيف,السعر\nشعار,تصميم,300\n"));
        $this->get("/settings/import?preview=$again")->assertInertia(fn (Assert $p) => $p->where('preview.counts.duplicate', 1));

        $this->post('/settings/import/run', ['token' => $this->upload('assets', $this->xlsx([
            ['الأصل', 'الفئة', 'الرقم التسلسلي', 'تاريخ الشراء', 'التكلفة', 'الحالة'],
            ['كاميرا Sony', 'كاميرات جديدة', 'SN-1', new \DateTime('2025-01-15'), 2400, 'جيد'],
            ['حامل', 'كاميرات جديدة', '', '', '', ''],
            ['كاميرا مكررة', 'كاميرات جديدة', 'sn-1', '', '', ''],
        ]))])->assertSessionHas('import_result.created', 2);
        $cam = Asset::where('serial', 'SN-1')->firstOrFail();
        $this->assertSame('2025-01-15', $cam->purchase_date->toDateString());
        $this->assertSame('2400.00', $cam->cost);
        $this->assertNotNull($cam->tag);
        $this->assertSame(2, Asset::count());
    }

    public function test_opening_balances_and_receivables(): void
    {
        $this->post('/settings/import/run', ['token' => $this->upload('accounts', $this->csv("الحساب,النوع,العملة,الرصيد الافتتاحي,تاريخ الرصيد\nصندوق المكتب,صندوق نقدي,USD,1750,2026-12-31\nبنك,حساب بنكي,USD,-5,\n"))])
            ->assertSessionHas('import_result.created', 1);
        $acc = Account::sole();
        $this->assertSame('cash', $acc->type);
        $this->assertSame('1750.00', $acc->opening_balance);
        $this->assertSame(1750.0, \App\Services\Finance\Accounts::balance($acc));

        $client = Client::factory()->create(['name' => 'ULFED', 'currency' => 'USD']);
        $token = $this->upload('receivables', $this->csv("العميل,المبلغ المستحق,تاريخ الاستحقاق الأصلي,البيان\nULFED,750,2026-11-15,رصيد افتتاحي: تصاميم\nULFED,0,,\nمجهول,10,,\n"));
        $this->get("/settings/import?preview=$token")->assertInertia(fn (Assert $p) => $p->where('preview.counts.ok', 1)->where('preview.counts.error', 2));
        $this->post('/settings/import/run', ['token' => $token])->assertSessionHas('import_result.created', 1);
        $inv = Invoice::sole();
        $this->assertSame('issued', $inv->status);
        $this->assertSame('750.00', $inv->total);
        $this->assertSame('2026-11-15', $inv->issue_date->toDateString());
        $this->assertSame(750.0, $inv->balance());
        $this->assertNotNull($inv->number);
        // Importing the same receivable again is caught.
        $again = $this->upload('receivables', $this->csv("العميل,المبلغ المستحق,البيان\nULFED,750,رصيد افتتاحي: تصاميم\n"));
        $this->get("/settings/import?preview=$again")->assertInertia(fn (Assert $p) => $p->where('preview.counts.duplicate', 1));
    }

    public function test_templates_download_and_permission(): void
    {
        foreach (array_keys(Importer::TYPES) as $type) {
            $r = $this->get("/settings/import/template/$type")->assertOk();
            $rows = SheetReader::read($r->baseResponse->getFile()->getPathname(), 'xlsx');
            $this->assertCount(2, $rows);
            // The example row left in the template is ignored.
            $this->assertSame(0, Importer::preview($type, $rows)['counts']['total']);
        }
        $this->get('/settings/import')->assertOk()->assertInertia(fn (Assert $p) => $p->has('types', 7)->where('preview', null));
        $this->actingAs($this->userWith(['crm.view' => 'all']))->get('/settings/import')->assertForbidden();
    }
}
