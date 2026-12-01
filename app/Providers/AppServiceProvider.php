<?php

namespace App\Providers;

use App\Models\Account;
use App\Models\Advance;
use App\Models\Announcement;
use App\Models\Asset;
use App\Models\Channel;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Deliverable;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\IntakeForm;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Quote;
use App\Models\Reimbursement;
use App\Models\Service;
use App\Models\Task;
use App\Models\TaskList;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorPayment;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Settings and the base currency are remembered per process; a new app (each test, each queue run) starts clean.
        \App\Models\Setting::flushMemo();
        \App\Services\ExchangeRates::flush();
        // Request timing and slow queries for «حالة النظام» (phase 11).
        \App\Services\Ops\Performance::listen();

        // The status page shows how each scheduled command last went.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\ScheduledTaskFinished::class,
            fn ($e) => \App\Services\Ops\SystemStatus::recordTask((string) $e->task->command, $e->task->exitCode, $e->runtime));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\ScheduledTaskFailed::class,
            fn ($e) => \App\Services\Ops\SystemStatus::recordTask((string) $e->task->command, 1, null, $e->exception->getMessage()));

        // The cached management cards on the dashboard follow the records they are built from.
        foreach ([Invoice::class, Payment::class, Expense::class, Project::class, \App\Models\TimeEntry::class, \App\Models\PaymentAllocation::class,
            \App\Models\Task::class, \App\Models\AttendanceSession::class, \App\Models\LeaveRequest::class] as $model) {
            $model::saved(fn () => \App\Services\Dashboard\Widgets::bump());
            $model::deleted(fn () => \App\Services\Dashboard\Widgets::bump());
        }

        // Every catalog permission ("module.action") is usable with Gate / can: middleware.
        Gate::before(function (User $user, string $ability) {
            if (Permissions::exists($ability)) {
                return $user->hasPermission($ability);
            }

            return $user->is_super_admin ? true : null;
        });

        // Short, stable names in polymorphic columns (activities, attachments).
        Relation::morphMap([
            'lead' => Lead::class,
            'client' => Client::class,
            'opportunity' => Opportunity::class,
            'quote' => Quote::class,
            'service' => Service::class,
            'contract' => Contract::class,
            'project' => Project::class,
            'task' => Task::class,
            'task_list' => TaskList::class,
            'intake_form' => IntakeForm::class,
            'invoice' => Invoice::class,
            'payment' => Payment::class,
            'account' => Account::class,
            'expense' => Expense::class,
            'vendor' => Vendor::class,
            'advance' => Advance::class,
            'vendor_payment' => VendorPayment::class,
            'reimbursement' => Reimbursement::class,
            'employee' => Employee::class,
            'asset' => Asset::class,
            'channel' => Channel::class,
            'announcement' => Announcement::class,
            'deliverable' => Deliverable::class,
            'payroll_run' => \App\Models\PayrollRun::class,
            'advance_request' => \App\Models\AdvanceRequest::class,
            'payroll_line' => \App\Models\PayrollLine::class,
            'document_signature' => \App\Models\DocumentSignature::class,
        ]);

        Password::defaults(fn () => Password::min(10)->letters()->numbers());
    }
}
