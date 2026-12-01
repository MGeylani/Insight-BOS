<?php

namespace Tests\Feature;

use App\Jobs\UploadAttachment;
use App\Models\Account;
use App\Models\Advance;
use App\Models\Attachment;
use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseAllocation;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Setting;
use App\Models\StorageConnection;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Dashboard\Widgets;
use App\Services\Finance\Accounts;
use App\Services\Finance\Invoices;
use App\Services\Finance\LaborCost;
use App\Services\Finance\Payables;
use App\Services\Finance\Payments;
use App\Services\Finance\Profitability;
use App\Services\Ops\Performance;
use App\Services\Storage\Attachments;
use App\Services\Tasks\TaskLists;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 11 performance work: the faster code paths give the same answers as the ones they replace,
 * caches follow their records, and slow requests are recorded.
 */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, ExpenseCategorySeeder::class, TaskSeeder::class]);
        $this->travelTo(Carbon::parse('2026-11-20 12:00'));
    }

    public function test_bulk_profitability_matches_the_single_project_figures(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();
        [$a, $b, $empty] = Project::factory()->count(3)->create(['client_id' => $client->id, 'budget' => 5000, 'currency' => 'USD']);
        $acc = Account::create(['name' => 'صندوق', 'type' => 'cash', 'currency' => 'USD', 'opening_balance' => 0, 'is_active' => true]);

        // Revenue and a part-payment on A.
        $inv = Invoices::issue(Invoices::saveDraft(new Invoice(['created_by' => $admin->id]), ['client_id' => $client->id, 'project_id' => $a->id, 'title' => 'x', 'currency' => 'USD'],
            [['name' => 'بند', 'quantity' => 1, 'unit_price' => 2000]]), $admin);
        Payments::receive(['client_id' => $client->id, 'account_id' => $acc->id, 'date' => today()->toDateString(), 'amount' => 800, 'method' => 'cash'],
            [['invoice_id' => $inv->id, 'amount' => 800]], $admin->id);
        // An expense of A alone, and one split 60/40 between A and B.
        $cat = ExpenseCategory::first();
        $mk = fn (array $x) => tap(new Expense($x + ['date' => today(), 'category_id' => $cat->id, 'description' => 'x', 'currency' => 'USD', 'fx_rate' => 1, 'paid_by' => 'account',
            'account_id' => $acc->id, 'user_id' => $admin->id, 'created_by' => $admin->id]), function ($e) {
                $e->number = 'EXP-'.uniqid();
                $e->status = 'approved';
                $e->save();
            });
        $mk(['amount' => 150, 'project_id' => $a->id]);
        $split = $mk(['amount' => 1000, 'project_id' => $a->id]);
        ExpenseAllocation::create(['expense_id' => $split->id, 'project_id' => $a->id, 'percent' => 60]);
        ExpenseAllocation::create(['expense_id' => $split->id, 'project_id' => $b->id, 'percent' => 40]);
        // Time by a salaried person (cost from the salary) and by one with an hourly rate.
        $salaried = User::factory()->create();
        Employee::create(['user_id' => $salaried->id, 'status' => 'active', 'employment_type' => 'full_time', 'hire_date' => '2026-01-01', 'pay_type' => 'monthly',
            'base_salary' => 1200, 'allowances' => 0, 'pay_currency' => 'USD']);
        $hourly = User::factory()->create();
        foreach ([[$salaried, $a, 300, null], [$salaried, $b, 180, null], [$hourly, $a, 90, 12], [$salaried, null, 120, null]] as [$u, $p, $min, $rate]) {
            TimeEntry::create(['user_id' => $u->id, 'project_id' => $p?->id, 'client_id' => $client->id, 'started_at' => now()->subDays(3), 'ended_at' => now()->subDays(3)->addMinutes($min),
                'minutes' => $min, 'billable' => true, 'cost_rate' => $rate]);
        }

        $bulk = Profitability::projects(Project::whereKey([$a->id, $b->id, $empty->id])->get());
        foreach ([$a, $b, $empty] as $p) {
            $one = Profitability::project($p->fresh());
            unset($one['by_category']);
            $this->assertEquals($one, $bulk[$p->id], "project {$p->id}");
        }
        $this->assertSame(800.0, $bulk[$a->id]['collected']);
        $this->assertSame(750.0, $bulk[$a->id]['expenses']); // 150 + 60% of 1000
        $this->assertSame(400.0, $bulk[$b->id]['expenses']);
        // The salaried person's 480 logged minutes on projects + 120 internal = 600: 1200 / 600 per minute.
        $this->assertSame(round(300 * 2 + 90 * 12 / 60, 2), $bulk[$a->id]['labor']);
        $this->assertSame([], Profitability::projects([]));
    }

    public function test_labor_cost_on_plain_rows_equals_models(): void
    {
        $u = User::factory()->create();
        Employee::create(['user_id' => $u->id, 'status' => 'active', 'employment_type' => 'full_time', 'hire_date' => '2026-01-01', 'pay_type' => 'monthly',
            'base_salary' => 900, 'allowances' => 100, 'pay_currency' => 'USD']);
        foreach ([[now()->subMonth(), 120], [now()->subMonth()->addDay(), 60], [now()->subDay(), 45]] as [$at, $min]) {
            TimeEntry::create(['user_id' => $u->id, 'started_at' => $at, 'ended_at' => $at->copy()->addMinutes($min), 'minutes' => $min, 'billable' => false]);
        }
        $models = TimeEntry::all();
        $rows = TimeEntry::query()->toBase()->get();
        $this->assertSame(LaborCost::total($models), LaborCost::total($rows));
        $this->assertSame(1000.0 + 1000.0, LaborCost::total($models)); // each month's salary spread over that month's minutes
    }

    public function test_bulk_progress_matches_progress(): void
    {
        $client = Client::factory()->create();
        [$withTasks, $withMilestones, $none] = Project::factory()->count(3)->create(['client_id' => $client->id]);
        foreach ([$withTasks, $withMilestones] as $p) {
            TaskLists::createForProject($p, null);
        }
        $list = fn (Project $p) => \App\Models\TaskList::where('project_id', $p->id)->first();
        $task = function (Project $p, bool $done, ?int $milestone = null) use ($list, $client) {
            $l = $list($p);

            $t = Task::create(['task_list_id' => $l->id, 'client_id' => $client->id, 'project_id' => $p->id, 'project_milestone_id' => $milestone,
                'seq' => TaskLists::nextSeq($client), 'title' => 'x', 'status_id' => $l->statuses()->where('group', $done ? 'done' : 'not_started')->first()->id]);

            return tap($t)->forceFill(['completed_at' => $done ? now() : null])->save();
        };
        $task($withTasks, true);
        $task($withTasks, false);
        $task($withTasks, false);
        $m = ProjectMilestone::create(['project_id' => $withMilestones->id, 'title' => 'المرحلة 1', 'status' => 'active', 'sort' => 1]);
        $task($withMilestones, true, $m->id);
        $task($withMilestones, true, $m->id);

        $expected = [$withTasks->id => 33, $withMilestones->id => 100, $none->id => null];
        $projects = Project::whereKey(array_keys($expected))->get();
        Project::loadProgress($projects);
        DB::enableQueryLog();
        foreach ($projects as $p) {
            $this->assertSame($expected[$p->id], $p->progress());
            $this->assertSame($expected[$p->id], Project::find($p->id)->progress());
        }
        $this->assertNotEmpty(DB::getQueryLog()); // the fresh copies queried; the loaded ones did not need to
    }

    public function test_account_balance_sums_match_the_movements(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();
        $usd = Account::create(['name' => 'صندوق', 'type' => 'cash', 'currency' => 'USD', 'opening_balance' => 500, 'opening_date' => today()->subMonths(2), 'is_active' => true]);
        $bank = Account::create(['name' => 'بنك', 'type' => 'bank', 'currency' => 'USD', 'opening_balance' => 0, 'opening_date' => today()->subMonths(2), 'is_active' => true]);
        $p = Payments::receive(['client_id' => $client->id, 'account_id' => $usd->id, 'date' => today()->subMonth()->toDateString(), 'amount' => 900, 'method' => 'cash'], [], $admin->id);
        Payments::refund($p, ['amount' => 100, 'date' => today()->toDateString()], $admin->id);
        Accounts::transfer(['from_account_id' => $usd->id, 'to_account_id' => $bank->id, 'date' => today()->toDateString(), 'amount' => 200], $admin->id);
        $vendor = \App\Models\Vendor::create(['name' => 'مطبعة']);
        Payables::payVendor(['vendor_id' => $vendor->id, 'account_id' => $usd->id, 'date' => today()->toDateString(), 'amount' => 50, 'method' => 'cash'], [], $admin->id);
        $adv = Payables::giveAdvance(['user_id' => $admin->id, 'kind' => 'petty_cash', 'account_id' => $usd->id, 'date' => today()->toDateString(), 'amount' => 120], $admin->id);
        Payables::returnAdvance($adv, ['amount' => 20, 'account_id' => $usd->id], $admin->id);
        $e = new Expense(['date' => today(), 'category_id' => ExpenseCategory::first()->id, 'description' => 'x', 'amount' => 30, 'currency' => 'USD', 'fx_rate' => 1,
            'paid_by' => 'account', 'account_id' => $usd->id, 'user_id' => $admin->id, 'created_by' => $admin->id]);
        $e->number = 'EXP-1';
        $e->status = 'approved';
        $e->save();

        foreach ([$usd, $bank] as $acc) {
            foreach ([null, today()->subWeek()] as $at) {
                $expected = round((float) $acc->opening_balance + Accounts::movements($acc, null, $at?->toDateString())->sum('amount'), 2);
                $this->assertSame($expected, Accounts::balance($acc, $at));
            }
        }
        $this->assertSame(500.0 + 900 - 100 - 200 - 50 - 120 + 20 - 30, Accounts::balance($usd));
        $this->assertSame(1400.0, Accounts::balance($usd, today()->subWeek()));
        $this->assertSame(200.0, Accounts::balance($bank));
    }

    public function test_missing_settings_are_cached_and_put_refreshes_them(): void
    {
        Setting::get('nothing.here');
        DB::enableQueryLog();
        $this->assertNull(Setting::get('nothing.here'));
        $this->assertSame('x', Setting::get('nothing.here', 'x'));
        $this->assertCount(0, DB::getQueryLog(), 'a setting that was never saved costs no query after the first read');

        Setting::put('nothing.here', ['a' => 1]);
        $this->assertSame(['a' => 1], Setting::get('nothing.here'));
        Setting::flushMemo();
        $this->assertSame(['a' => 1], Setting::get('nothing.here')); // from the cache, after a new boot
    }

    public function test_management_cards_are_cached_until_their_records_change(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();
        $first = Widgets::data($admin, 'revenue_trend');
        DB::enableQueryLog();
        $this->assertEquals($first, Widgets::data($admin, 'revenue_trend'));
        $this->assertLessThanOrEqual(1, count(DB::getQueryLog()), 'served from the cache');

        // A new issued invoice bumps the version: the card is computed again and shows it.
        $v = Widgets::version();
        Invoices::issue(Invoices::saveDraft(new Invoice(['created_by' => $admin->id]), ['client_id' => $client->id, 'title' => 'x', 'currency' => 'USD'],
            [['name' => 'بند', 'quantity' => 1, 'unit_price' => 700]]), $admin);
        $this->assertGreaterThan($v, Widgets::version());
        $this->assertNotEquals($first, Widgets::data($admin, 'revenue_trend'));

        // Cards outside the list are never cached.
        $this->assertArrayNotHasKey('my_tasks', Widgets::CACHED);
    }

    public function test_chat_poll_brings_new_edited_and_deleted_messages(): void
    {
        $u = $this->userWith(['comms.view' => 'all']);
        $other = User::factory()->create();
        $other->syncPermissions(['comms.view' => 'all']);
        $c = Channel::create(['type' => 'public', 'name' => 'التصميم', 'created_by' => $u->id]);
        foreach ([$u, $other] as $m) {
            ChannelMember::create(['channel_id' => $c->id, 'user_id' => $m->id, 'last_read_message_id' => 0]);
        }
        $msg = fn (string $t) => Message::create(['channel_id' => $c->id, 'user_id' => $other->id, 'body_text' => $t, 'body' => ['type' => 'doc', 'content' => []]]);
        $old = $msg('قديمة');
        $gone = $msg('ستُحذف');
        $after = $gone->id;
        $since = now()->toIso8601String();

        $this->travel(5)->seconds();
        $new = $msg('جديدة');
        $old->forceFill(['body_text' => 'قديمة (معدّلة)', 'edited_at' => now()])->save();
        $gone->delete();
        $this->travel(1)->seconds(); // the poll comes a moment after the changes (the clock is frozen in tests)

        $r = $this->actingAs($u)->getJson("/chat/{$c->id}/poll?after=$after&since=".urlencode($since))->assertOk();
        $this->assertEqualsCanonicalizing([$old->id, $gone->id, $new->id], collect($r->json('messages'))->pluck('id')->all());
        $this->assertSame(2, $r->json('total')); // «قديمة» and «جديدة» are unread; the deleted one no longer counts

        // Nothing new: an empty answer.
        $r = $this->getJson("/chat/{$c->id}/poll?after={$new->id}&since=".urlencode($r->json('now')))->assertOk();
        $this->assertSame([], $r->json('messages'));
    }

    public function test_slow_requests_are_recorded_for_the_status_page(): void
    {
        Performance::clear();
        config(['ops.slow_request_ms' => 2000]);
        $admin = $this->admin();
        $this->actingAs($admin)->get('/dashboard')->assertOk();
        $this->assertSame(0, Performance::slowRequests()['count_24h']);

        config(['ops.slow_request_ms' => 0]); // everything is "slow"
        $this->get('/finance/invoices?page=2')->assertOk();
        $slow = Performance::slowRequests();
        $this->assertSame(1, $slow['count_24h']);
        $this->assertSame(['GET', '/finance/invoices', 200], [$slow['recent'][0]['method'], $slow['recent'][0]['path'], $slow['recent'][0]['status']]);
        $this->assertGreaterThan(0, $slow['recent'][0]['queries']);

        // Shown on «حالة النظام» with the queue.
        DB::table('failed_jobs')->insert(['uuid' => 'x', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => "RuntimeException: boom\n#0", 'failed_at' => now()]);
        $this->get('/settings/system')->assertInertia(fn ($p) => $p
            ->where('status.performance.queue.failed', 1)
            ->where('status.performance.queue.last_failure', 'RuntimeException: boom')
            ->where('status.performance.slow.count_24h', fn ($n) => $n >= 1));
    }

    public function test_large_files_upload_in_the_background(): void
    {
        Storage::fake('local');
        Http::fake(fn (HttpRequest $r) => match ($r->method()) {
            'PROPFIND' => Http::response('<multistatus/>', 207), 'MKCOL', 'PUT' => Http::response('', 201), 'HEAD' => Http::response('', 404), default => Http::response('', 204),
        });
        StorageConnection::create(['provider' => 'wd_mycloud', 'status' => 'connected', 'is_active' => true, 'root_folder_name' => 'Insight BOS', 'max_upload_mb' => 50,
            'credentials' => ['base_url' => 'https://nas.test/dav', 'username' => 'bos', 'password' => 'p']]);
        $admin = $this->admin();
        $client = Client::factory()->create();
        config(['queue.default' => 'database', 'ops.background_upload_mb' => 1]);
        Queue::fake();

        $small = Attachments::store($client, UploadedFile::fake()->create('brief.pdf', 200), $admin);
        $this->assertSame('uploaded', $small->fresh()->status);
        Queue::assertNothingPushed();

        $big = Attachments::store($client, UploadedFile::fake()->create('video.mp4', 3000), $admin);
        $this->assertSame('pending', $big->fresh()->status);
        Queue::assertPushed(UploadAttachment::class, fn ($job) => $job->attachmentId === $big->id);

        // The job sends it; running it again changes nothing.
        (new UploadAttachment($big->id))->handle();
        $this->assertSame('uploaded', $big->fresh()->status);
        (new UploadAttachment($big->id))->handle();
        $this->assertSame(1, Attachment::where('id', $big->id)->where('status', 'uploaded')->count());
    }

    public function test_volume_tools_refuse_production(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('bos:volume')->assertExitCode(1);
        $this->artisan('bos:measure')->assertExitCode(1);
    }
}
