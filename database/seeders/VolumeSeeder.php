<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Channel;
use App\Models\Client;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ExpenseCategory;
use App\Models\Project;
use App\Models\TaskList;
use App\Models\TaskStatus;
use App\Models\User;
use App\Services\Tasks\TaskLists;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * About a year of a busy agency, to measure pages and queries before launch (phase 11): `php artisan bos:volume`.
 * Never on the production database (the command refuses). Rows go in with bulk inserts, so totals and
 * links are realistic but nothing passes through the services' side effects (notifications, mail, audit).
 *
 * Default size: 30 staff, 80 clients, 240 projects, 14k tasks, 45k time entries, 1.2k invoices, 900 receipts,
 * 3k expenses, 60k chat messages, 25k notifications, 7k attendance days, 60k audit rows.
 */
class VolumeSeeder extends Seeder
{
    public float $scale = 1.0;

    private Carbon $from;

    /** @var list<int> */
    private array $staff = [];

    public function run(): void
    {
        $this->from = now()->subYear()->startOfMonth();
        mt_srand(11);
        $this->call([CurrencySeeder::class, NumberSequenceSeeder::class, TaskSeeder::class, ExpenseCategorySeeder::class, LeaveTypeSeeder::class]);

        $this->people();
        [$clients, $projects] = $this->clientsAndProjects();
        $this->tasksAndTime($clients, $projects);
        $this->money($clients, $projects);
        $this->chat($projects);
        $this->noise();
    }

    private function n(int $base): int
    {
        return max(1, (int) round($base * $this->scale));
    }

    private function people(): void
    {
        $dept = collect(['التصميم', 'الفيديو', 'المحتوى', 'الحسابات', 'الإدارة'])->map(fn ($n) => Department::firstOrCreate(['name' => $n]))->values();
        $password = Hash::make('password');
        $manager = User::firstOrCreate(['email' => 'manager@volume.test'], ['name' => 'مدير الحسابات', 'password' => $password, 'is_active' => true]);
        $manager->syncPermissions(array_fill_keys([
            'crm.view', 'crm.edit', 'projects.view', 'projects.edit', 'tasks.view', 'tasks.edit', 'tasks.approve_time', 'tasks.track_time',
            'finance.view', 'finance.view_costs', 'hr.view', 'reports.view', 'reports.export', 'assets.view', 'comms.view',
        ], 'all'));
        $this->staff[] = $manager->id;
        for ($i = 1; $i < $this->n(30); $i++) {
            $u = User::firstOrCreate(['email' => "staff$i@volume.test"], ['name' => "موظف $i", 'password' => $password, 'is_active' => true, 'capacity_hours' => 8]);
            $u->syncPermissions(['tasks.view' => 'own', 'tasks.edit' => 'own', 'tasks.track_time' => 'own', 'comms.view' => 'all', 'finance.expense' => 'own']);
            Employee::firstOrCreate(['user_id' => $u->id], [
                'status' => 'active', 'employment_type' => 'full_time', 'hire_date' => $this->from->toDateString(),
                'department_id' => $dept[$i % $dept->count()]->id, 'pay_type' => 'monthly', 'base_salary' => 600 + 50 * ($i % 10), 'allowances' => 0, 'pay_currency' => 'USD',
            ]);
            $this->staff[] = $u->id;
        }
    }

    /** @return array{0: list<array{id: int, list: int}>, 1: list<array{id: int, client: int, list: int}>} */
    private function clientsAndProjects(): array
    {
        $clients = [];
        $projects = [];
        for ($c = 1; $c <= $this->n(80); $c++) {
            $client = Client::create(['name' => "عميل تجريبي $c", 'type' => 'company', 'currency' => 'USD', 'owner_id' => $this->staff[0], 'created_by' => $this->staff[0]]);
            $clients[] = ['id' => $client->id, 'list' => TaskLists::defaultFor($client, $this->staff[0])->id];
            for ($p = 1; $p <= 3; $p++) {
                $start = $this->from->copy()->addDays(mt_rand(0, 330));
                $project = Project::create([
                    'name' => "مشروع $c-$p", 'type' => 'project', 'client_id' => $client->id, 'manager_id' => $this->staff[0],
                    'status' => mt_rand(0, 3) ? 'completed' : 'active', 'currency' => 'USD', 'budget' => mt_rand(1, 20) * 500,
                    'start_date' => $start, 'due_date' => $start->copy()->addDays(mt_rand(20, 90)), 'created_by' => $this->staff[0],
                ]);
                TaskLists::createForProject($project, $this->staff[0]);
                $list = TaskList::where('project_id', $project->id)->value('id');
                $projects[] = ['id' => $project->id, 'client' => $client->id, 'list' => $list];
            }
        }

        return [$clients, $projects];
    }

    private function tasksAndTime(array $clients, array $projects): void
    {
        $statuses = TaskStatus::query()->get(['id', 'status_scheme_id', 'group'])->groupBy('status_scheme_id');
        $schemeOf = TaskList::pluck('status_scheme_id', 'id');
        $seq = [];
        $rows = [];
        $total = $this->n(14000);
        for ($i = 0; $i < $total; $i++) {
            $p = $projects[$i % count($projects)];
            $created = $this->from->copy()->addMinutes(mt_rand(0, 365 * 24 * 60));
            $done = $created->lt(now()->subDays(20)) ? mt_rand(0, 9) < 8 : mt_rand(0, 9) < 3;
            $pool = $statuses[$schemeOf[$p['list']]];
            $status = $pool->firstWhere('group', $done ? 'done' : (mt_rand(0, 1) ? 'active' : 'not_started'));
            $seq[$p['client']] = ($seq[$p['client']] ?? 0) + 1;
            $rows[] = [
                'task_list_id' => $p['list'], 'client_id' => $p['client'], 'project_id' => $p['id'], 'seq' => $seq[$p['client']],
                'title' => 'مهمة '.Str::random(8), 'description_text' => null, 'status_id' => $status->id, 'priority' => ['normal', 'high', 'low', 'urgent'][mt_rand(0, 3)],
                'due_at' => $created->copy()->addDays(mt_rand(1, 21))->setTime(0, 0), 'position' => $i, 'completed_at' => $done ? $created->copy()->addDays(mt_rand(1, 25)) : null,
                'created_by' => $this->staff[array_rand($this->staff)], 'created_at' => $created, 'updated_at' => $created, 'depth' => 0,
            ];
            if (count($rows) === 1000) {
                DB::table('tasks')->insert($rows);
                $rows = [];
            }
        }
        $rows && DB::table('tasks')->insert($rows);
        foreach ($seq as $clientId => $n) {
            DB::table('clients')->where('id', $clientId)->update(['task_seq' => $n]);
        }

        // One or two assignees per task, and time on most done tasks.
        $assign = [];
        $time = [];
        DB::table('tasks')->select('id', 'project_id', 'client_id', 'created_at', 'completed_at')->orderBy('id')->chunk(2000, function ($tasks) use (&$assign, &$time) {
            foreach ($tasks as $t) {
                $who = $this->staff[$t->id % count($this->staff)];
                $assign[] = ['task_id' => $t->id, 'user_id' => $who];
                if ($t->id % 4 === 0) {
                    $assign[] = ['task_id' => $t->id, 'user_id' => $this->staff[($t->id + 3) % count($this->staff)]];
                }
                $entries = $t->completed_at ? mt_rand(1, 6) : mt_rand(0, 2);
                for ($e = 0; $e < $entries; $e++) {
                    $start = Carbon::parse($t->created_at)->addHours(mt_rand(1, 200));
                    $min = mt_rand(15, 240);
                    $time[] = ['user_id' => $who, 'task_id' => $t->id, 'project_id' => $t->project_id, 'client_id' => $t->client_id, 'started_at' => $start,
                        'ended_at' => $start->copy()->addMinutes($min), 'minutes' => $min, 'billable' => 1, 'source' => 'timer', 'created_at' => $start, 'updated_at' => $start];
                }
            }
            foreach (array_chunk($assign, 1000) as $chunk) {
                DB::table('task_assignees')->insertOrIgnore($chunk);
            }
            foreach (array_chunk($time, 1000) as $chunk) {
                DB::table('time_entries')->insert($chunk);
            }
            $assign = $time = [];
        });

        // Attendance: every working day of the year for every staff member.
        $att = [];
        for ($d = $this->from->copy(); $d->lt(today()); $d->addDay()) {
            if (in_array($d->dayOfWeek, [Carbon::FRIDAY, Carbon::SATURDAY], true)) {
                continue;
            }
            foreach ($this->staff as $u) {
                $in = $d->copy()->setTime(9, 0)->addMinutes(mt_rand(-10, 25));
                $att[] = ['user_id' => $u, 'check_in_at' => $in, 'check_out_at' => $in->copy()->addMinutes(mt_rand(440, 520)), 'in_ip' => '10.0.0.1', 'auto_closed' => 0, 'created_at' => $in, 'updated_at' => $in];
            }
            if (count($att) > 1000) {
                DB::table('attendance_sessions')->insert($att);
                $att = [];
            }
        }
        $att && DB::table('attendance_sessions')->insert($att);
    }

    private function money(array $clients, array $projects): void
    {
        $acc = Account::firstOrCreate(['name' => 'البنك'], ['type' => 'bank', 'currency' => 'USD', 'opening_balance' => 50000, 'opening_date' => $this->from, 'is_active' => true]);
        $invoices = [];
        for ($i = 1; $i <= $this->n(1200); $i++) {
            $p = $projects[array_rand($projects)];
            $date = $this->from->copy()->addDays(mt_rand(0, 360));
            $invoices[] = [
                'number' => sprintf('INV-V-%05d', $i), 'client_id' => $p['client'], 'project_id' => $p['id'], 'title' => 'خدمات تسويق رقمي', 'status' => mt_rand(0, 19) ? 'issued' : 'cancelled',
                'issue_date' => $date, 'due_date' => $date->copy()->addDays(15), 'currency' => 'USD', 'fx_rate' => 1, 'total' => mt_rand(4, 60) * 100,
                'owner_id' => $this->staff[0], 'issued_at' => $date, 'created_by' => $this->staff[0], 'created_at' => $date, 'updated_at' => $date,
            ];
        }
        foreach (array_chunk($invoices, 500) as $chunk) {
            DB::table('invoices')->insert($chunk);
        }
        $items = [];
        $payments = [];
        $allocs = [];
        $n = 0;
        foreach (DB::table('invoices')->where('number', 'like', 'INV-V-%')->get(['id', 'client_id', 'total', 'issue_date', 'status']) as $inv) {
            $items[] = ['invoice_id' => $inv->id, 'name' => 'إدارة حسابات التواصل', 'quantity' => 1, 'unit_price' => $inv->total, 'discount_percent' => 0, 'tax_rate' => 0, 'sort' => 1,
                'created_at' => $inv->issue_date, 'updated_at' => $inv->issue_date];
            if ($inv->status === 'issued' && mt_rand(0, 3) && $n < $this->n(900)) {
                $n++;
                $paid = mt_rand(0, 2) ? $inv->total : round($inv->total / 2, 2);
                $date = Carbon::parse($inv->issue_date)->addDays(mt_rand(1, 40))->min(today());
                $payments[] = ['number' => sprintf('RCPT-V-%05d', $n), 'kind' => 'receipt', 'client_id' => $inv->client_id, 'account_id' => $acc->id, 'date' => $date, 'amount' => $paid,
                    'currency' => 'USD', 'fx_rate' => 1, 'method' => 'transfer', 'status' => 'posted', 'created_by' => $this->staff[0], 'created_at' => $date, 'updated_at' => $date,
                    '_inv' => $inv->id];
            }
        }
        foreach (array_chunk($items, 500) as $chunk) {
            DB::table('invoice_items')->insert($chunk);
        }
        foreach ($payments as $row) {
            $inv = $row['_inv'];
            unset($row['_inv']);
            $id = DB::table('payments')->insertGetId($row);
            $allocs[] = ['payment_id' => $id, 'invoice_id' => $inv, 'amount' => $row['amount'], 'payment_amount' => $row['amount'], 'created_at' => $row['date'], 'updated_at' => $row['date']];
        }
        foreach (array_chunk($allocs, 500) as $chunk) {
            DB::table('payment_allocations')->insert($chunk);
        }

        $cats = ExpenseCategory::pluck('id')->all();
        $exp = [];
        for ($i = 1; $i <= $this->n(3000); $i++) {
            $date = $this->from->copy()->addDays(mt_rand(0, 360));
            $p = $projects[array_rand($projects)];
            $exp[] = ['number' => sprintf('EXP-V-%05d', $i), 'date' => $date, 'category_id' => $cats[array_rand($cats)], 'description' => 'مصروف تشغيلي', 'amount' => mt_rand(5, 400),
                'currency' => 'USD', 'fx_rate' => 1, 'paid_by' => 'account', 'account_id' => $acc->id, 'project_id' => mt_rand(0, 1) ? $p['id'] : null, 'client_id' => $p['client'],
                'user_id' => $this->staff[array_rand($this->staff)], 'status' => 'approved', 'decided_by' => $this->staff[0], 'decided_at' => $date, 'created_by' => $this->staff[0],
                'created_at' => $date, 'updated_at' => $date];
        }
        foreach (array_chunk($exp, 500) as $chunk) {
            DB::table('expenses')->insert($chunk);
        }
    }

    private function chat(array $projects): void
    {
        $general = Channel::firstOrCreate(['type' => 'general'], ['name' => 'عام', 'created_by' => $this->staff[0]]);
        $channels = [$general->id];
        foreach (array_slice($projects, 0, $this->n(20)) as $p) {
            $channels[] = Channel::create(['type' => 'project', 'name' => "قناة مشروع {$p['id']}", 'project_id' => $p['id'], 'created_by' => $this->staff[0]])->id;
        }
        foreach ($channels as $c) {
            DB::table('channel_members')->insertOrIgnore(array_map(fn ($u) => ['channel_id' => $c, 'user_id' => $u, 'is_admin' => 0, 'muted' => 0, 'last_read_message_id' => 0,
                'created_at' => now(), 'updated_at' => now()], $this->staff));
        }
        $rows = [];
        $total = $this->n(60000);
        for ($i = 0; $i < $total; $i++) {
            $at = $this->from->copy()->addSeconds((int) ($i * (365 * 86400 / $total)));
            $text = 'رسالة تجريبية رقم '.$i;
            $rows[] = ['channel_id' => $channels[$i % 3 === 0 ? 0 : mt_rand(1, count($channels) - 1)], 'user_id' => $this->staff[array_rand($this->staff)],
                'body' => json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]], JSON_UNESCAPED_UNICODE),
                'body_text' => $text, 'created_at' => $at, 'updated_at' => $at];
            if (count($rows) === 2000) {
                DB::table('messages')->insert($rows);
                $rows = [];
            }
        }
        $rows && DB::table('messages')->insert($rows);
        // Everyone has read up to a week ago.
        $mark = DB::table('messages')->where('created_at', '<', now()->subWeek())->max('id') ?? 0;
        DB::table('channel_members')->update(['last_read_message_id' => $mark]);
        foreach ($channels as $c) {
            DB::table('channels')->where('id', $c)->update(['last_message_at' => DB::table('messages')->where('channel_id', $c)->max('created_at')]);
        }
    }

    private function noise(): void
    {
        $rows = [];
        for ($i = 0; $i < $this->n(25000); $i++) {
            $at = $this->from->copy()->addMinutes(mt_rand(0, 365 * 24 * 60));
            $rows[] = ['id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\TaskNotification', 'notifiable_type' => (new User)->getMorphClass(), 'notifiable_id' => $this->staff[array_rand($this->staff)],
                'data' => json_encode(['kind' => 'task.assigned', 'title' => 'أُسندت إليك مهمة', 'body' => 'مهمة', 'url' => '/tasks'], JSON_UNESCAPED_UNICODE),
                'read_at' => $at->lt(now()->subDays(3)) ? $at : null, 'created_at' => $at, 'updated_at' => $at];
            if (count($rows) === 2000) {
                DB::table('notifications')->insert($rows);
                $rows = [];
            }
        }
        $rows && DB::table('notifications')->insert($rows);

        $rows = [];
        for ($i = 0; $i < $this->n(60000); $i++) {
            $rows[] = ['user_id' => $this->staff[array_rand($this->staff)], 'action' => 'task.updated', 'subject_type' => 'task', 'subject_id' => mt_rand(1, 14000),
                'description' => 'تعديل مهمة', 'created_at' => $this->from->copy()->addMinutes(mt_rand(0, 365 * 24 * 60))];
            if (count($rows) === 2000) {
                DB::table('activity_log')->insert($rows);
                $rows = [];
            }
        }
        $rows && DB::table('activity_log')->insert($rows);
    }
}
