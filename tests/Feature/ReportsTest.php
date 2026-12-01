<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\AttendanceSession;
use App\Models\Client;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Opportunity;
use App\Models\Project;
use App\Models\TaskStatus;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Hr\Employees;
use App\Services\Reports\Reports;
use App\Services\Tasks\TaskLists;
use App\Services\Tasks\Tasks;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, TaskSeeder::class, LeaveTypeSeeder::class]);
        // Wednesday 16 Dec 2026, 12:00.
        $this->travelTo(Carbon::parse('2026-12-16 12:00'));
    }

    /** Find a section of a report result by key. */
    private function section(array $result, string $key): array
    {
        return collect($result['sections'])->firstWhere('key', $key);
    }

    private function report(string $key, array $input, User $u): array
    {
        return Reports::run(Reports::find($key), $input, $u)['result'];
    }

    public function test_catalog_shows_only_reports_the_person_may_open(): void
    {
        $pm = $this->userWith(['reports.view' => 'all', 'tasks.view' => 'all', 'projects.view' => 'all']);
        $this->actingAs($pm)->get('/reports')->assertOk()->assertInertia(fn (Assert $p) => $p->component('reports/Index')
            ->where('groups.0.key', 'work')
            ->where('groups.0.items', fn ($items) => collect($items)->pluck('key')->all() === ['tasks', 'time', 'utilization', 'projects'])
            ->has('groups', 1));
        $this->get('/reports/tasks')->assertOk()->assertInertia(fn (Assert $p) => $p->component('reports/Show')->where('canExport', false));
        $this->get('/reports/payroll')->assertForbidden();
        $this->get('/reports/attendance')->assertForbidden();
        $this->get('/reports/nope')->assertNotFound();

        // The module permission alone opens nothing; no module permission, no page.
        $bare = $this->userWith(['reports.view' => 'all']);
        $this->actingAs($bare)->get('/reports/tasks')->assertForbidden();
        $this->actingAs($this->userWith(['tasks.view' => 'all']))->get('/reports')->assertForbidden();

        // Finance and payroll links for those who have them.
        $fin = $this->userWith(['reports.view' => 'all', 'finance.view' => 'all', 'payroll.view' => 'all']);
        $groups = Reports::catalog($fin->fresh());
        // reports.view «الكل» opens team utilization too (as the dashboard card).
        $this->assertSame(['work', 'team', 'finance'], array_column($groups, 'key'));
        $this->assertSame(['utilization'], array_column($groups[0]['items'], 'key'));
        $this->assertSame(['payroll', 'payroll_cost'], array_column($groups[1]['items'], 'key'));
        $this->assertNotContains('profit', array_column($groups[2]['items'], 'key'));
    }

    public function test_every_report_runs_and_exports_for_an_admin(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        foreach (array_keys(Reports::all()) as $key) {
            $this->get("/reports/$key")->assertOk()->assertInertia(fn (Assert $p) => $p->component('reports/Show')->where('report.key', $key)->has('result.sections'));
            $this->get("/reports/$key/xlsx")->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $pdf = $this->get("/reports/$key/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }
        $this->assertSame(count(Reports::all()) * 2, ActivityLog::where('action', 'reports.exported')->count());

        $viewer = $this->userWith(['reports.view' => 'all', 'tasks.view' => 'all']);
        $this->actingAs($viewer)->get('/reports/tasks/xlsx')->assertForbidden();
        $this->get('/reports/tasks/pdf')->assertForbidden();
    }

    public function test_filters_are_cleaned(): void
    {
        $u = $this->userWith(['reports.view' => 'all', 'tasks.view' => 'all']);
        $run = Reports::run(Reports::find('tasks'), ['from' => '2026-12-20', 'to' => '2026-12-01', 'group' => 'evil', 'client' => '999'], $u);
        $this->assertSame(['from' => '2026-12-01', 'to' => '2026-12-20', 'group' => 'assignee', 'client' => null, 'project' => null, 'user' => null], $run['params']);
        $run = Reports::run(Reports::find('tasks'), ['from' => 'x'], $u);
        $this->assertSame('2026-12-01', $run['params']['from']);
        $this->assertSame('2026-12-16', $run['params']['to']);
        // Months for payroll; a long attendance period is cut to 93 days.
        $hr = $this->userWith(['reports.view' => 'all', 'payroll.view' => 'all', 'hr.view' => 'all']);
        $this->assertSame(['from' => '2026-01', 'to' => '2026-12', 'drafts' => '0'], Reports::run(Reports::find('payroll'), [], $hr)['params']);
        $this->assertSame('2026-04-03', Reports::run(Reports::find('attendance'), ['from' => '2026-01-01', 'to' => '2026-12-31'], $hr)['params']['to']);
    }

    public function test_tasks_report_counts_by_assignee_and_lists_late_tasks(): void
    {
        $boss = $this->userWith(['reports.view' => 'all', 'tasks.view' => 'all']);
        $a = User::factory()->create(['name' => 'أحمد']);
        $b = User::factory()->create(['name' => 'بشرى']);
        $client = Client::factory()->create(['task_prefix' => 'ULF']);
        $list = TaskLists::create($client, null, ['name' => 'عام'], null, false);
        $done = TaskStatus::whereIn('group', TaskStatus::COMPLETE_GROUPS)->first();
        $mk = function (string $title, array $assignees, ?string $due, ?string $completed, string $created = '2026-12-02 10:00') use ($list, $boss, $done) {
            $t = Tasks::create($list, ['title' => $title, 'assignees' => $assignees, 'due_date' => $due], $boss);
            if ($completed) {
                Tasks::setStatus($t, $done);
            }
            $t->forceFill(['created_at' => $created, 'completed_at' => $completed])->saveQuietly();

            return $t;
        };
        $mk('في الموعد', [$a->id], '2026-12-10', '2026-12-10 18:00');      // on time (date-only due allows the day)
        $mk('متأخرة ومنجزة', [$a->id], '2026-12-05', '2026-12-08 09:00');  // done late
        $mk('مشتركة متأخرة', [$a->id, $b->id], '2026-12-14', null);        // open, late
        $mk('بلا مسؤول', [], null, null);
        $mk('قديمة', [$b->id], null, '2026-11-20 10:00', '2026-11-01 10:00'); // outside the period

        $r = $this->report('tasks', ['from' => '2026-12-01', 'to' => '2026-12-16'], $boss);
        $rows = collect($this->section($r, 'by_group')['rows'])->keyBy('label');
        $this->assertSame(['created' => 3, 'completed' => 2, 'on_time_pct' => 50.0, 'open' => 1, 'overdue' => 1], collect($rows['أحمد'])->only('created', 'completed', 'on_time_pct', 'open', 'overdue')->all());
        $this->assertSame(1, $rows['بشرى']['overdue']);
        $this->assertSame(1, $rows['بلا مسؤول']['created']);
        $totals = $this->section($r, 'by_group')['totals'];
        $this->assertSame([4, 2, 2, 1], [$totals['created'], $totals['completed'], $totals['open'], $totals['overdue']]);
        $late = $this->section($r, 'overdue')['rows'];
        $this->assertCount(1, $late);
        $this->assertSame('مشتركة متأخرة', $late[0]['title']);
        $this->assertSame(2, $late[0]['days_late']);
        $this->assertStringStartsWith('ULF-', $late[0]['code']);

        // By client, and someone who sees only their own tasks.
        $byClient = $this->report('tasks', ['from' => '2026-12-01', 'to' => '2026-12-16', 'group' => 'client'], $boss);
        $this->assertSame("/crm/clients/{$client->id}", $this->section($byClient, 'by_group')['rows'][0]['url']);
        $b->syncPermissions(['reports.view' => 'all', 'tasks.view' => 'own']);
        $mine = $this->report('tasks', ['from' => '2026-12-01', 'to' => '2026-12-16'], $b->fresh());
        $this->assertSame(1, $this->section($mine, 'by_group')['totals']['created']);
    }

    public function test_time_report_groups_hours_and_hides_costs(): void
    {
        $viewer = $this->userWith(['reports.view' => 'all', 'tasks.view' => 'all']);
        $owner = $this->userWith(['reports.view' => 'all', 'tasks.view' => 'all', 'finance.view_costs' => 'all']);
        $a = User::factory()->create(['name' => 'أحمد']);
        $client = Client::factory()->create();
        $project = Project::factory()->create(['client_id' => $client->id, 'name' => 'حملة الشتاء']);
        $entry = fn (int $min, ?int $project, string $at = '2026-12-03 10:00') => TimeEntry::create(['user_id' => $a->id, 'project_id' => $project, 'client_id' => $client->id,
            'started_at' => $at, 'ended_at' => Carbon::parse($at)->addMinutes($min), 'minutes' => $min, 'cost_rate' => 12]);
        $entry(120, $project->id);
        $entry(60, $project->id);
        $entry(30, null);
        $entry(600, $project->id, '2026-11-10 10:00'); // outside
        TimeEntry::create(['user_id' => $a->id, 'project_id' => $project->id, 'started_at' => '2026-12-16 11:00', 'minutes' => 0]); // running

        $r = $this->report('time', ['from' => '2026-12-01', 'to' => '2026-12-16'], $viewer);
        $row = $this->section($r, 'by_group')['rows'][0];
        $this->assertSame(['أحمد', 3.5, 3.0, 0.5, 3], [$row['label'], $row['hours'], $row['project_hours'], $row['internal_hours'], $row['entries']]);
        $this->assertNotContains('cost', collect($this->section($r, 'by_group')['columns'])->pluck('key'));

        $r = $this->report('time', ['from' => '2026-12-01', 'to' => '2026-12-16', 'group' => 'project'], $owner);
        $rows = collect($this->section($r, 'by_group')['rows'])->keyBy('label');
        $this->assertSame(3.0, $rows['حملة الشتاء']['hours']);
        $this->assertSame(0.5, $rows['بلا مشروع (أعمال داخلية)']['hours']);
        $this->assertSame(36.0, $rows['حملة الشتاء']['cost']); // 3h × $12 (no monthly salary on file)
    }

    public function test_utilization_takes_leave_off_capacity(): void
    {
        $boss = $this->userWith(['reports.view' => 'all']);
        $a = User::factory()->create(['name' => 'أحمد', 'capacity_hours' => 8, 'work_days' => [0, 1, 2, 3, 4]]);
        // 13–16 Dec (Sun–Wed) = 4 work days = 32h; one day of approved leave → 24h available.
        LeaveRequest::create(['user_id' => $a->id, 'leave_type_id' => LeaveType::where('name', 'إجازة سنوية')->value('id'),
            'starts_on' => '2026-12-14', 'ends_on' => '2026-12-14', 'days' => 1, 'status' => 'approved']);
        TimeEntry::create(['user_id' => $a->id, 'started_at' => '2026-12-13 09:00', 'ended_at' => '2026-12-13 21:00', 'minutes' => 720]);
        $r = $this->report('utilization', ['from' => '2026-12-13', 'to' => '2026-12-19'], $boss);
        $row = collect($this->section($r, 'people')['rows'])->firstWhere('label', 'أحمد');
        $this->assertSame([32.0, 8.0, 24.0, 12.0, 50.0], [$row['capacity'], $row['leave'], $row['available'], $row['tracked'], $row['utilization']]);

        $this->actingAs($this->userWith(['reports.view' => 'own', 'tasks.view' => 'all']))->get('/reports/utilization')->assertForbidden();
    }

    public function test_projects_report_flags_health(): void
    {
        $pm = $this->userWith(['reports.view' => 'all', 'projects.view' => 'all']);
        $client = Client::factory()->create();
        $late = Project::factory()->create(['client_id' => $client->id, 'name' => 'متأخر', 'status' => 'active', 'due_date' => '2026-12-10']);
        $ok = Project::factory()->create(['client_id' => $client->id, 'name' => 'سليم', 'status' => 'active', 'due_date' => '2027-02-01']);
        $watch = Project::factory()->create(['client_id' => $client->id, 'name' => 'فيه مهام متأخرة', 'status' => 'active', 'due_date' => '2027-02-01']);
        Project::factory()->create(['client_id' => $client->id, 'name' => 'منتهٍ', 'status' => 'completed']);
        $list = TaskLists::create($client, $watch, ['name' => 'عام'], null, false);
        Tasks::create($list, ['title' => 'متأخرة', 'due_date' => '2026-12-01'], $pm);

        $r = $this->report('projects', [], $pm);
        $rows = collect($this->section($r, 'projects')['rows']);
        $this->assertSame(['متأخر', 'فيه مهام متأخرة', 'سليم'], $rows->pluck('label')->all());
        $this->assertSame(['متأخر', 'بحاجة لانتباه', 'على المسار'], $rows->pluck('health')->all());
        $this->assertSame(-6, $rows[0]['days']);
        $this->assertSame(1, $rows[1]['late_tasks']);
        $this->assertNotContains('cost', collect($this->section($r, 'projects')['columns'])->pluck('key'));
        $this->assertCount(1, $this->section($this->report('projects', ['status' => 'late'], $pm), 'projects')['rows']);
        $this->assertCount(4, $this->section($this->report('projects', ['status' => 'all'], $pm), 'projects')['rows']);
    }

    public function test_sales_report_funnel(): void
    {
        $u = $this->userWith(['reports.view' => 'all', 'crm.view' => 'all']);
        $client = Client::factory()->create();
        Lead::factory()->create(['source' => 'website', 'created_at' => '2026-11-02', 'owner_id' => $u->id]);
        Lead::factory()->create(['source' => 'website', 'created_at' => '2026-11-05', 'converted_at' => '2026-11-20', 'stage' => 'converted', 'owner_id' => $u->id]);
        Lead::factory()->create(['source' => 'referral', 'created_at' => '2026-06-01']);
        Opportunity::factory()->create(['client_id' => $client->id, 'stage' => 'won', 'amount' => 1000, 'currency' => 'USD', 'closed_at' => '2026-11-25', 'created_at' => '2026-11-15', 'owner_id' => $u->id]);
        Opportunity::factory()->create(['client_id' => $client->id, 'stage' => 'lost', 'lost_reason' => 'price', 'amount' => 500, 'currency' => 'USD', 'closed_at' => '2026-12-01', 'owner_id' => $u->id]);
        Opportunity::factory()->create(['client_id' => $client->id, 'stage' => 'proposal', 'probability' => 30, 'amount' => 2000, 'currency' => 'USD']);

        $r = $this->report('sales', ['from' => '2026-10-01', 'to' => '2026-12-16'], $u);
        $stats = collect($r['summary'])->keyBy('label');
        $this->assertSame(2, $stats['محتملون جدد']['value']);
        $this->assertSame(1, $stats['حُوِّلوا لعملاء']['value']);
        $this->assertEquals(1000, $stats['صفقات مكسوبة']['value']);
        $this->assertEquals(50.0, $stats['نسبة الفوز']['value']);
        $this->assertEquals(2000, $stats['الصفقات المفتوحة']['value']);
        $pipeline = collect($this->section($r, 'pipeline')['rows'])->keyBy('label');
        $this->assertEquals(600, $pipeline[config('crm.opportunity_stages.proposal.label')]['weighted']);
        $sources = collect($this->section($r, 'sources')['rows'])->keyBy('label');
        $this->assertEquals(50.0, $sources['الموقع الإلكتروني']['rate']);
        $this->assertSame('السعر', $this->section($r, 'lost')['rows'][0]['label']);
    }

    public function test_attendance_report_counts_late_and_absence(): void
    {
        $hr = $this->userWith(['reports.view' => 'all', 'hr.view' => 'all']);
        $a = User::factory()->create(['name' => 'أحمد', 'work_days' => [0, 1, 2, 3, 4]]);
        Employees::syncMissing();
        // Sun 13: on time; Mon 14: 30 min late; Tue 15: absent; Wed 16 (today): not judged yet.
        AttendanceSession::create(['user_id' => $a->id, 'check_in_at' => '2026-12-13 09:00', 'check_out_at' => '2026-12-13 17:00']);
        AttendanceSession::create(['user_id' => $a->id, 'check_in_at' => '2026-12-14 09:30', 'check_out_at' => '2026-12-14 17:00']);
        $r = $this->report('attendance', ['from' => '2026-12-13', 'to' => '2026-12-16'], $hr);
        $row = collect($this->section($r, 'people')['rows'])->firstWhere('label', 'أحمد');
        $this->assertSame([4, 2, 1, 1, 30], [$row['work_days'], $row['present'], $row['absent'], $row['late'], $row['late_minutes']]);
        $this->assertSame(15.5, $row['hours']);
    }

    public function test_assets_report_values(): void
    {
        $u = $this->userWith(['reports.view' => 'all', 'assets.view' => 'all']);
        Asset::create(['tag' => 'AST-0001', 'name' => 'كاميرا', 'cost' => 1200, 'currency' => 'USD', 'fx_rate' => 1, 'purchase_date' => '2026-01-01', 'useful_life_months' => 12, 'status' => 'available']);
        Asset::create(['tag' => 'AST-0002', 'name' => 'قديم', 'cost' => 100, 'currency' => 'USD', 'fx_rate' => 1, 'status' => 'disposed']);
        $r = $this->report('assets', [], $u);
        $reg = $this->section($r, 'register');
        $this->assertCount(1, $reg['rows']);
        $this->assertEquals(1200, $reg['rows'][0]['cost']);
        $this->assertEquals(100, $reg['rows'][0]['book']); // 11 of 12 months gone
        $this->assertCount(2, $this->section($this->report('assets', ['status' => 'all'], $u), 'register')['rows']);
    }

    public function test_navigation_item_is_live(): void
    {
        $this->assertStringContainsString("href: '/reports'", file_get_contents(resource_path('js/lib/navigation.js')));
    }
}
