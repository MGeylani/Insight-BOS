<?php

namespace Tests\Feature;

use App\Models\Backup as BackupRecord;
use App\Models\Client;
use App\Models\StorageConnection;
use App\Models\User;
use App\Services\Ops\Backup;
use App\Services\Ops\SystemStatus;
use App\Support\Guide;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

/** Phase 7, step 6: backups and restore, the system status page, and the role guide. */
class LaunchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class]);
        Storage::fake('local');
    }

    private function connectStorage(): void
    {
        Http::fake(fn (Request $r) => match ($r->method()) {
            'PROPFIND' => Http::response('<multistatus/>', 207),
            'MKCOL', 'PUT' => Http::response('', 201),
            'HEAD' => Http::response('', 404),
            default => Http::response('', 200),
        });
        StorageConnection::create(['provider' => 'wd_mycloud', 'status' => 'connected', 'is_active' => true, 'root_folder_name' => 'Insight BOS',
            'max_upload_mb' => 20, 'credentials' => ['base_url' => 'https://nas.test/dav', 'username' => 'bos', 'password' => 'p']]);
    }

    public function test_dump_and_restore_round_trip(): void
    {
        Client::factory()->create(['name' => "عميل 'باقتباس'\nوسطر ثانٍ; -- ;;", 'notes' => null]);
        Client::factory()->count(3)->create();
        $path = tempnam(sys_get_temp_dir(), 'dump').'.sql';
        [$tables, $rows] = Backup::dump($path);
        $this->assertGreaterThan(40, $tables);
        $this->assertGreaterThanOrEqual(4, $rows);
        $sql = file_get_contents($path);
        $this->assertStringStartsWith('-- Insight BOS backup', $sql);
        $this->assertStringContainsString('DROP TABLE IF EXISTS `clients`', $sql);

        // Into an empty database: the same rows come back.
        $file = tempnam(sys_get_temp_dir(), 'restore').'.sqlite';
        touch($file);
        config(['database.connections.restore_test' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => false]]);
        $n = Backup::restore($path, null, 'restore_test');
        $this->assertGreaterThan($tables, $n);
        $this->assertSame(4, DB::connection('restore_test')->table('clients')->count());
        $this->assertSame(Client::orderBy('id')->value('name'), DB::connection('restore_test')->table('clients')->orderBy('id')->value('name'));
        $this->assertSame(DB::table('currencies')->count(), DB::connection('restore_test')->table('currencies')->count());
        $this->assertSame(0, DB::connection('restore_test')->table('sessions')->count());

        file_put_contents($path, "something else\n");
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        Backup::restore($path, null, 'restore_test');
    }

    public function test_backup_goes_to_the_storage_provider_and_old_ones_are_pruned(): void
    {
        $this->connectStorage();
        config(['ops.backup_password' => 'secret-pass', 'ops.backup_keep_days' => 14]);
        $admin = $this->admin();
        $old = BackupRecord::create(['name' => 'old.zip', 'status' => 'ok', 'external_id' => '/Insight BOS/old.zip', 'storage_connection_id' => StorageConnection::first()->id]);
        $old->forceFill(['created_at' => now()->subDays(20)])->save();

        $this->actingAs($admin)->post('/settings/system/backup')->assertSessionHas('success');
        $b = BackupRecord::latest('id')->first();
        $this->assertSame('ok', $b->status);
        $this->assertSame('wd_mycloud', $b->provider);
        $this->assertNotNull($b->external_id);
        $this->assertTrue($b->encrypted);
        $this->assertGreaterThan(0, $b->size);
        $this->assertSame([], Storage::disk('local')->files('backups')); // nothing left on the server
        // It goes to a folder of its own next to the BOS root, not inside it.
        $this->assertStringStartsWith('/Insight BOS - النسخ الاحتياطية/bos-', $b->external_id);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_contains(rawurldecode($r->url()), '/dav/Insight BOS - النسخ الاحتياطية/bos-') && str_ends_with($r->url(), '.zip'));
        Http::assertNotSent(fn (Request $r) => in_array($r->method(), ['PUT', 'MKCOL'], true) && preg_match('#/dav/Insight BOS(/|$)#u', rawurldecode($r->url())));
        // The 20-day-old one is gone, from the provider too.
        $this->assertNull(BackupRecord::find($old->id));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_contains($r->url(), 'old.zip'));

        $this->assertSame(0, Artisan::call('backup:run'));
        $this->assertSame(2, BackupRecord::count());
    }

    public function test_without_storage_the_backup_stays_on_the_server_and_can_be_downloaded_and_restored(): void
    {
        config(['ops.backup_password' => 'secret-pass']);
        $admin = $this->admin();
        $this->actingAs($admin)->post('/settings/system/backup')->assertSessionHas('error');
        $b = BackupRecord::sole();
        $this->assertSame('local', $b->status);
        $this->assertTrue($b->encrypted);
        $zipPath = Storage::disk('local')->path('backups/'.$b->name);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath));
        // The database only (no .env), and unreadable without the password.
        $this->assertSame(1, $zip->numFiles);
        $this->assertSame('database.sql', $zip->getNameIndex(0));
        $this->assertFalse($zip->getFromName('database.sql'));
        $zip->setPassword('secret-pass');
        $this->assertStringStartsWith('-- Insight BOS backup', (string) $zip->getFromName('database.sql'));
        $zip->close();
        $this->get("/settings/system/backups/{$b->id}")->assertOk()->assertDownload($b->name);

        // The archive restores (here into a scratch database), and the command refuses without --force.
        $file = tempnam(sys_get_temp_dir(), 'restore').'.sqlite';
        touch($file);
        config(['database.connections.restore_test' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => false]]);
        $this->assertGreaterThan(40, Backup::restore($zipPath, null, 'restore_test'));
        $this->assertSame(User::count(), DB::connection('restore_test')->table('users')->count());
        $this->assertSame(1, Artisan::call('backup:restore', ['path' => $zipPath]));

        // Taking the archive off the server is for the system admin alone, whatever else a person may manage.
        $manager = $this->userWith(['settings.manage' => 'all']);
        $this->actingAs($manager)->get("/settings/system/backups/{$b->id}")->assertForbidden();
        $this->actingAs($manager)->get('/settings/system')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('canDownloadBackups', false)->where('status.backup_settings.ready', true));
    }

    public function test_no_backup_is_taken_without_a_password(): void
    {
        $this->connectStorage();
        config(['ops.backup_password' => null]);
        $admin = $this->admin();

        $this->actingAs($admin)->post('/settings/system/backup')->assertSessionHas('error');
        $b = BackupRecord::sole();
        $this->assertSame('failed', $b->status);
        $this->assertStringContainsString('BACKUP_PASSWORD', $b->error);
        $this->assertNull($b->external_id);
        $this->assertSame([], Storage::disk('local')->allFiles()); // nothing was written, nothing was sent
        Http::assertNotSent(fn (Request $r) => $r->method() === 'PUT');
        $this->assertSame(1, Artisan::call('backup:run'));

        // The status page says why, in red, until the password is set.
        $check = collect(SystemStatus::report()['checks'])->firstWhere('title', 'النسخ الاحتياطي');
        $this->assertSame('bad', $check['level']);
        $this->assertStringContainsString('BACKUP_PASSWORD', $check['text']);
        $this->actingAs($admin)->get('/settings/system')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('status.backup_settings.ready', false)->where('canDownloadBackups', true));

        config(['ops.backup_password' => 'secret-pass']);
        $this->assertSame(0, Artisan::call('backup:run'));
        $this->assertSame('ok', BackupRecord::latest('id')->first()->status);
    }

    public function test_status_page_reports_scheduler_backups_and_errors(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/settings/system')->assertOk()->assertInertia(fn (Assert $p) => $p->component('settings/System')
            ->where('status.worst', 'bad')->where('status.scheduler.heartbeat', null)->has('status.checks')->where('status.environment.env', 'testing'));

        SystemStatus::beat();
        SystemStatus::recordTask("'/usr/bin/php' 'artisan' tasks:reminders", 0, 0.42);
        SystemStatus::recordTask("'/usr/bin/php' 'artisan' backup:run", 1, null, 'boom');
        config(['ops.backup_password' => 'secret-pass']);
        Backup::run($admin);
        $report = SystemStatus::report();
        $this->assertSame('ok', collect($report['checks'])->firstWhere('title', 'المهام المجدولة (Scheduler)')['level']);
        $this->assertSame('warn', collect($report['checks'])->firstWhere('title', 'النسخ الاحتياطي')['level']); // on the server only
        $tasks = collect($report['scheduler']['tasks'])->keyBy('name');
        $this->assertTrue($tasks['tasks:reminders']['ok']);
        $this->assertFalse($tasks['backup:run']['ok']);
        $this->assertCount(1, $report['backups']);

        // A stale heartbeat is a stopped scheduler.
        $this->travel(10)->minutes();
        $this->assertSame('bad', collect(SystemStatus::report()['checks'])->firstWhere('title', 'المهام المجدولة (Scheduler)')['level']);

        $log = tempnam(sys_get_temp_dir(), 'log');
        file_put_contents($log, '['.now()->subHours(2)->format('Y-m-d H:i:s')."] production.ERROR: Something broke {\"exception\":\"x\"}\n#0 stack\n"
            .'['.now()->subDays(3)->format('Y-m-d H:i:s')."] production.ERROR: Old one\n".'['.now()->format('Y-m-d H:i:s')."] production.INFO: fine\n");
        $errors = SystemStatus::recentErrors($log);
        $this->assertSame(1, $errors['count_24h']);
        $this->assertCount(2, $errors['recent']);
        $this->assertContains('Something broke', array_column($errors['recent'], 'message'));

        $this->actingAs($this->userWith(['crm.view' => 'all']))->get('/settings/system')->assertForbidden();
        $this->post('/settings/system/backup')->assertForbidden();
    }

    public function test_guide_shows_each_person_their_own_sections(): void
    {
        $designer = $this->userWith(['tasks.view' => 'assigned', 'tasks.track_time' => 'own']);
        $this->actingAs($designer)->get('/help')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Help')
            ->where('guide', fn ($g) => collect($g)->pluck('key')->all() === ['everyone', 'creative']));
        $fin = $this->userWith(['finance.view' => 'all']);
        $this->assertSame(['everyone', 'finance'], array_column(Guide::for($fin), 'key'));
        $this->assertCount(8, Guide::for($this->admin()));
        // The printed guide in docs/ is the same text.
        $this->assertSame(Guide::markdown(), file_get_contents(base_path('docs/GUIDE.md')));
    }
}
