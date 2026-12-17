<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sends due CRM activity reminders to the responsible person (in-app notification).
// The server needs a cron entry: * * * * * php artisan schedule:run
Artisan::command('crm:reminders', function () {
    $this->info('Sent '.\App\Services\DueReminders::crm().' reminder(s).');
})->purpose('Send due CRM activity reminders');

\Illuminate\Support\Facades\Schedule::command('crm:reminders')->everyFiveMinutes()->withoutOverlapping();

// Retries attachments whose upload to the storage provider failed (temporary copy kept until it succeeds).
Artisan::command('storage:retry', function () {
    [$ok, $bad] = \App\Services\Storage\Attachments::retryFailed();
    $this->info("Uploaded $ok, still failing $bad.");
})->purpose('Retry failed attachment uploads');

\Illuminate\Support\Facades\Schedule::command('storage:retry')->everyTenMinutes()->withoutOverlapping();

// Personal task reminders ("remind me at …") become in-app notifications.
Artisan::command('tasks:reminders', function () {
    $this->info('Sent '.\App\Services\DueReminders::tasks().' reminder(s).');
})->purpose('Send due task reminders');

\Illuminate\Support\Facades\Schedule::command('tasks:reminders')->everyMinute()->withoutOverlapping();

// Morning summary: each person's tasks due today and overdue (one notification a day, only when there is something).
Artisan::command('tasks:digest', function () {
    $sent = 0;
    foreach (\App\Models\User::where('is_active', true)->get() as $user) {
        if (! $user->hasPermission('tasks.view')) {
            continue;
        }
        $mine = fn () => \App\Models\Task::query()->open()->whereIn('tasks.id', fn ($q) => $q->select('task_id')->from('task_assignees')->where('user_id', $user->id));
        $today = $mine()->whereDate('tasks.due_at', today())->count();
        $late = $mine()->overdue()->count();
        $comments = \App\Models\Comment::where('assigned_to', $user->id)->whereNull('resolved_at')->count();
        if (! $today && ! $late && ! $comments) {
            continue;
        }
        $already = $user->notifications()->where('created_at', '>=', today())->where('data->kind', 'task.digest')->exists();
        if ($already) {
            continue;
        }
        $parts = array_filter([
            $today ? "$today مهمة اليوم" : null, $late ? "$late متأخرة" : null, $comments ? "$comments تعليق مسند" : null,
        ]);
        $user->notify(new \App\Notifications\TaskNotification(['kind' => 'task.digest', 'title' => 'صباح الخير: '.implode('، ', $parts), 'url' => '/my-work']));
        $sent++;
    }
    $this->info("Sent $sent digest(s).");
})->purpose('Morning summary of due and overdue tasks');

\Illuminate\Support\Facades\Schedule::command('tasks:digest')->dailyAt('08:30')->withoutOverlapping();

// Recurring tasks "by schedule": the next instance appears on the current one's due date, done or not.
Artisan::command('tasks:recurring', function () {
    $this->info('Created '.\App\Services\Tasks\Recurrence::runScheduled().' recurring task(s).');
})->purpose('Create the next instance of scheduled recurring tasks');

\Illuminate\Support\Facades\Schedule::command('tasks:recurring')->dailyAt('00:10')->withoutOverlapping();

// Time-based automations: due soon, overdue, status unchanged for N days, first day of the month.
Artisan::command('tasks:automations', function () {
    $this->info('Ran '.\App\Services\Tasks\Automations::tick().' automation(s).');
})->purpose('Run time-based task automations');

\Illuminate\Support\Facades\Schedule::command('tasks:automations')->everyFifteenMinutes()->withoutOverlapping();

// Finance: draft invoices for retainer instalments coming due (owner notified to review and issue).
Artisan::command('finance:retainer-invoices', function () {
    $this->info('Drafted '.\App\Services\Finance\Invoices::draftRetainers().' invoice(s).');
})->purpose('Draft invoices for retainer instalments due soon');

\Illuminate\Support\Facades\Schedule::command('finance:retainer-invoices')->dailyAt('07:00')->withoutOverlapping();

// Finance: remind invoice owners of overdue invoices (1, 7, 14, 30, 60 days late).
Artisan::command('finance:overdue', function () {
    $this->info('Reminded '.\App\Services\Finance\Receivables::remindOverdue().' invoice(s).');
})->purpose('Remind owners of overdue invoices');

\Illuminate\Support\Facades\Schedule::command('finance:overdue')->dailyAt('09:10')->withoutOverlapping();

// Finance: budget alerts for running budgets (labor lines and anything missed), daily.
Artisan::command('finance:budgets', function () {
    $this->info('Sent '.\App\Services\Finance\Budgets::checkAll().' budget alert(s).');
})->purpose('Warn budget owners about lines near or over plan');

\Illuminate\Support\Facades\Schedule::command('finance:budgets')->dailyAt('07:40')->withoutOverlapping();

// HR: attendance sessions left open from earlier days close at check-in + the person's daily hours (flagged for review).
Artisan::command('hr:attendance-close', function () {
    $this->info('Closed '.\App\Services\Hr\Attendance::closeStale().' session(s).');
})->purpose('Close attendance sessions left open overnight');

\Illuminate\Support\Facades\Schedule::command('hr:attendance-close')->dailyAt('00:05')->withoutOverlapping();

// Assets: subscription renewals (7 days ahead), due maintenance (3 days ahead), ending warranties (30 days ahead).
Artisan::command('assets:reminders', function () {
    $this->info('Sent '.\App\Services\Assets\AssetOperations::reminders().' reminder(s).');
})->purpose('Remind the assets team of renewals, maintenance and warranties');

\Illuminate\Support\Facades\Schedule::command('assets:reminders')->dailyAt('08:05')->withoutOverlapping();

// Timers never run past the working day: stopped at the official end time for people not checked in.
Artisan::command('tasks:timers-stop', function () {
    $this->info('Stopped '.\App\Services\Tasks\TimeTracking::stopAfterHours().' timer(s).');
})->purpose('Stop timers left running after working hours');

\Illuminate\Support\Facades\Schedule::command('tasks:timers-stop')->everyFifteenMinutes()->withoutOverlapping();

// Last working day of the week, 16:00: remind people to send their week's hours for approval.
Artisan::command('tasks:timesheet-reminder', function () {
    $this->info('Reminded '.\App\Services\Tasks\Timesheets::remindToSubmit().' person(s).');
})->purpose('Remind people to submit the week timesheet');

\Illuminate\Support\Facades\Schedule::command('tasks:timesheet-reminder')->dailyAt('16:00')->withoutOverlapping();

// Announcements scheduled for a date and time go out (and notify their audience) when due.
Artisan::command('comms:publish', function () {
    $this->info('Published '.\App\Services\Comms\Announcements::publishDue().' announcement(s).');
})->purpose('Publish scheduled announcements');

\Illuminate\Support\Facades\Schedule::command('comms:publish')->everyFiveMinutes()->withoutOverlapping();

// HR: the morning after someone's last working day their record becomes «غادر» and their login stops.
Artisan::command('hr:offboard', function () {
    $this->info('Offboarded '.\App\Services\Hr\Employees::offboardDue().' person(s).');
})->purpose('Stop access for people whose last working day has passed');

\Illuminate\Support\Facades\Schedule::command('hr:offboard')->dailyAt('00:20')->withoutOverlapping();

// Operations: a heartbeat for the status page, and the nightly database backup to the connected storage provider.
\Illuminate\Support\Facades\Schedule::call(fn () => \App\Services\Ops\SystemStatus::beat())->everyMinute()->name('ops:heartbeat');

Artisan::command('backup:run', function () {
    $b = \App\Services\Ops\Backup::run();
    $this->{$b->status === 'failed' ? 'error' : 'info'}("Backup {$b->name}: {$b->status}".($b->error ? " ({$b->error})" : ''));

    return $b->status === 'failed' ? 1 : 0;
})->purpose('Back up the database, encrypted, to the connected storage provider');

\Illuminate\Support\Facades\Schedule::command('backup:run')->dailyAt('02:30')->withoutOverlapping();

// Restore a backup archive (or .sql dump) into the configured database. It REPLACES the data: use it on the
// test site to rehearse a restore, or on a rebuilt server. Example: php artisan backup:restore storage/app/restore/bos-….zip --force
Artisan::command('backup:restore {path : The .zip or .sql file on the server} {--password= : Archive password (defaults to BACKUP_PASSWORD)} {--force : Required: the current data is replaced}', function () {
    if (! $this->option('force')) {
        $this->error('This replaces every table with the backup. Run it again with --force.');

        return 1;
    }
    $path = $this->argument('path');
    $path = is_file($path) ? $path : base_path($path);
    try {
        $n = \App\Services\Ops\Backup::restore($path, $this->option('password'));
    } catch (\Illuminate\Validation\ValidationException $e) {
        $this->error(collect($e->errors())->flatten()->first());

        return 1;
    }
    \Illuminate\Support\Facades\Cache::flush();
    $this->info("Restored: $n statements. Run migrate --force if the code is newer than the backup.");

    return 0;
})->purpose('Restore a database backup (replaces the current data)');

// Mail (phase 8): the outbox is emptied every minute (no queue worker on the hosting); failures retry 1/5/15/60 min.
Artisan::command('mail:send', function () {
    $r = \App\Services\Mail\Outbox::deliver();
    $this->info("Sent {$r['sent']}, failed {$r['failed']}.");
})->purpose('Send the emails waiting in the outbox');

\Illuminate\Support\Facades\Schedule::command('mail:send')->everyMinute()->withoutOverlapping(10);

// The daily email of unread notifications for the groups each person set to «ملخص يومي».
Artisan::command('mail:digest', function () {
    $this->info('Queued '.\App\Services\Mail\NotificationPrefs::sendDigests().' digest(s).');
})->purpose('Email each person the daily digest of their unread notifications');

\Illuminate\Support\Facades\Schedule::command('mail:digest')->dailyAt(config('notify.digest_at', '08:45'))->withoutOverlapping();

// Clients: deliverables waiting for their decision, and (when switched on) overdue invoices with the PDF.
Artisan::command('mail:client-reminders', function () {
    $d = \App\Services\Mail\ClientMail::remindDeliverables();
    $i = \App\Services\Mail\ClientMail::remindInvoices();
    $this->info("Queued $d deliverable reminder(s) and $i invoice reminder(s).");
})->purpose('Remind clients of deliverables awaiting approval and overdue invoices');

\Illuminate\Support\Facades\Schedule::command('mail:client-reminders')->dailyAt('10:00')->withoutOverlapping();

// Sent and failed mail is kept 30 days in «حالة النظام».
Artisan::command('mail:prune', function () {
    $this->info('Deleted '.\App\Services\Mail\Outbox::prune().' old email(s).');
})->purpose('Delete old sent and failed emails from the outbox log');

\Illuminate\Support\Facades\Schedule::command('mail:prune')->dailyAt('03:10')->withoutOverlapping();

// Reports (phase 10): last week in numbers to the chosen managers, on the first day of the working week.
Artisan::command('reports:weekly {--force : Send now, whatever the day (and again this week)}', function () {
    $this->info('Queued '.\App\Services\Reports\WeeklyReport::send((bool) $this->option('force')).' weekly report(s).');
})->purpose('Email the weekly management report');

\Illuminate\Support\Facades\Schedule::command('reports:weekly')->dailyAt('08:15')->withoutOverlapping();

// Reports: last month's report to each client, with the PDF, on the 1st (when switched on in «البريد الصادر»).
Artisan::command('reports:client-monthly {month? : YYYY-MM (default: last month)} {--force : Send now, whatever the day and the switch}', function () {
    $this->info('Queued '.\App\Services\Reports\ClientMonthlyReport::sendAll($this->argument('month'), (bool) $this->option('force')).' monthly report(s).');
})->purpose('Email clients their monthly report');

\Illuminate\Support\Facades\Schedule::command('reports:client-monthly')->dailyAt('09:30')->withoutOverlapping();

// Phase 11: background work (large uploads to the cloud storage) from the database queue, without a resident worker:
// each minute the Scheduler empties the queue for up to 50 seconds, then stops. Last in the list, after the minute's other tasks.
\Illuminate\Support\Facades\Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3 --sleep=1')
    ->everyMinute()->withoutOverlapping(5)->name('queue:work');

// Phase 11: accounts for the k6 load test (scripts/load/bos.js) on the TEST site, removed afterwards with --remove.
// Refuses the real production domain. They can use tasks and chat only; their tasks go to the internal client.
Artisan::command('bos:load-users {count=30} {--password=} {--remove}', function () {
    if (str_contains((string) config('app.url'), 'bos.insightpromedia.com')) {
        $this->error('لا يُشغَّل على الإنتاج (bos.insightpromedia.com). استعمل موقع الاختبار.');

        return 1;
    }
    $emails = fn () => \App\Models\User::where('email', 'like', 'load%@load.test');
    if ($this->option('remove')) {
        $ids = $emails()->pluck('id');
        \App\Models\Task::whereIn('created_by', $ids)->get()->each->delete();
        \App\Models\ChannelMember::whereIn('user_id', $ids)->delete();
        $emails()->get()->each(function ($u) {
            $u->grants()->delete();
            $u->forceFill(['is_active' => false])->save();
            $u->delete();
        });
        $this->info("Removed {$ids->count()} load-test accounts and their tasks.");

        return 0;
    }
    $password = (string) $this->option('password');
    if (strlen($password) < 10) {
        $this->error('حدّد --password بعشرة أحرف على الأقل.');

        return 1;
    }
    $internal = \App\Services\Tasks\TaskLists::internalClient();
    $list = \App\Services\Tasks\TaskLists::defaultFor($internal, null);
    for ($i = 1; $i <= (int) $this->argument('count'); $i++) {
        $u = \App\Models\User::withTrashed()->firstOrNew(['email' => "load$i@load.test"]);
        $u->fill(['name' => "اختبار حمل $i", 'password' => $password, 'is_active' => true])->save();
        $u->deleted_at && $u->restore();
        $u->syncPermissions(['tasks.view' => 'own', 'tasks.create' => 'all', 'tasks.edit' => 'own', 'comms.view' => 'all']);
    }
    \App\Services\Comms\Chat::syncAuto(true);
    $channel = \App\Models\Channel::where('type', 'general')->value('id');
    $this->info("Ready: load1..load{$this->argument('count')}@load.test, list {$list->id}, general channel {$channel}.");
    $this->line("k6 run -e BASE_URL=https://test.insightpromedia.com -e PASSWORD=… -e LIST_ID={$list->id} -e CHANNEL_ID={$channel} scripts/load/bos.js");
})->purpose('Create or remove the k6 load-test accounts (test site only)');

// Phase 11: about a year of agency data in a NON-production database, to measure pages and queries (docs/DEPLOY.md ← «الأداء»).
Artisan::command('bos:volume {--scale=1 : 0.1 for a quick run, 2 for two years\' worth} {--fresh : migrate:fresh first}', function () {
    if (app()->environment('production')) {
        $this->error('لا يُشغَّل على الإنتاج.');

        return 1;
    }
    if ($this->option('fresh')) {
        $this->call('migrate:fresh', ['--force' => true]);
    }
    $seeder = new \Database\Seeders\VolumeSeeder;
    $seeder->scale = (float) $this->option('scale');
    $seeder->setContainer(app())->setCommand($this);
    $t = microtime(true);
    $seeder->__invoke();
    $this->info(sprintf('Done in %.1fs. Sign in as manager@volume.test / password.', microtime(true) - $t));
})->purpose('Fill a test database with a year of agency data (never production)');

// Phase 11: time the main pages as a given user (after bos:volume): time, number of queries, the slowest query.
Artisan::command('bos:measure {email=manager@volume.test} {--url=* : extra paths} {--runs=3}', function () {
    if (app()->environment('production')) {
        $this->error('لا يُشغَّل على الإنتاج.');

        return 1;
    }
    $user = \App\Models\User::where('email', $this->argument('email'))->firstOrFail();
    $paths = $this->option('url') ?: ['/dashboard', '/my-work', '/tasks', '/tasks?view=board', '/projects', '/crm/clients', '/finance', '/finance/invoices', '/finance/receivables',
        '/finance/reports', '/reports', '/reports/tasks', '/reports/time', '/reports/utilization', '/reports/projects', '/reports/attendance', '/inbox', '/chat', '/hr/attendance',
        '/notifications/poll', '/admin/activity'];
    $rows = [];
    foreach ($paths as $path) {
        $times = [];
        $count = 0;
        $slow = [0, ''];
        for ($i = 0; $i < (int) $this->option('runs'); $i++) {
            app('auth')->forgetGuards();
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            $request = \Illuminate\Http\Request::create($path, 'GET', [], [], [], ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()) ?? '']);
            $request->setLaravelSession($session = app('session')->driver());
            app('auth')->guard('web')->setUser($user);
            $t = microtime(true);
            $response = app(\Illuminate\Contracts\Http\Kernel::class)->handle($request);
            $times[] = (microtime(true) - $t) * 1000;
            $log = \Illuminate\Support\Facades\DB::getQueryLog();
            $count = count($log);
            foreach ($log as $q) {
                if ($q['time'] > $slow[0]) {
                    $slow = [$q['time'], \Illuminate\Support\Str::limit($q['query'], 90)];
                }
            }
            $status = $response->getStatusCode();
        }
        sort($times);
        $rows[] = [$path, $status, round($times[intdiv(count($times), 2)]), $count, round($slow[0], 1), $slow[1]];
    }
    $this->table(['path', 'status', 'ms (median)', 'queries', 'slowest ms', 'slowest query'], $rows);
})->purpose('Time the main pages for a user (test data only)');
