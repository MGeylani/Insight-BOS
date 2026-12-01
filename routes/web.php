<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\RoleTemplateController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Assets\AssetController;
use App\Http\Controllers\Assets\AssetOpsController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Comms\AnnouncementController;
use App\Http\Controllers\Comms\ChatController;
use App\Http\Controllers\Crm\ActivityController;
use App\Http\Controllers\Crm\ClientController;
use App\Http\Controllers\Crm\ContactController;
use App\Http\Controllers\Crm\ContractController;
use App\Http\Controllers\Crm\LeadController;
use App\Http\Controllers\Crm\OpportunityController;
use App\Http\Controllers\Crm\PortalAccessController;
use App\Http\Controllers\Crm\QuoteController;
use App\Http\Controllers\Crm\ServiceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Finance\AccountController;
use App\Http\Controllers\Finance\AdvanceController;
use App\Http\Controllers\Finance\BudgetController;
use App\Http\Controllers\Finance\ExpenseCategoryController;
use App\Http\Controllers\Finance\ExpenseController;
use App\Http\Controllers\Finance\FinanceReportController;
use App\Http\Controllers\Finance\InvoiceController;
use App\Http\Controllers\Finance\PaymentController;
use App\Http\Controllers\Finance\PayoutVoucherController;
use App\Http\Controllers\Finance\ReceivablesController;
use App\Http\Controllers\Finance\ReimbursementController;
use App\Http\Controllers\Finance\VendorController;
use App\Http\Controllers\Hr\AttendanceController;
use App\Http\Controllers\Hr\ChecklistController as HrChecklistController;
use App\Http\Controllers\Hr\EmployeeController;
use App\Http\Controllers\Hr\HrSettingsController;
use App\Http\Controllers\Hr\LeaveController;
use App\Http\Controllers\Hr\PayrollController;
use App\Http\Controllers\Hr\PrivacyController;
use App\Http\Controllers\Hr\ReviewController;
use App\Http\Controllers\Hr\SelfServiceController;
use App\Http\Controllers\Hr\StructureController;
use App\Http\Controllers\Hr\WorkLogController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\Portal\ReviewLinkController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Projects\DeliverableController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\ProjectItemController;
use App\Http\Controllers\Settings\CompanyController;
use App\Http\Controllers\Settings\CurrencyController;
use App\Http\Controllers\Settings\NumberingController;
use App\Http\Controllers\Settings\ServiceCategoryController;
use App\Http\Controllers\Settings\StorageController;
use App\Http\Controllers\Tasks\AccessController;
use App\Http\Controllers\Tasks\AutomationController;
use App\Http\Controllers\Tasks\ChecklistController;
use App\Http\Controllers\Tasks\CommentController;
use App\Http\Controllers\Tasks\CustomFieldController;
use App\Http\Controllers\Tasks\DependencyController;
use App\Http\Controllers\Tasks\IntakeFormController;
use App\Http\Controllers\Tasks\MyWorkController;
use App\Http\Controllers\Tasks\ProofController;
use App\Http\Controllers\Tasks\ReminderController;
use App\Http\Controllers\Tasks\SavedViewController;
use App\Http\Controllers\Tasks\TaskController;
use App\Http\Controllers\Tasks\TaskListController;
use App\Http\Controllers\Tasks\TaskSettingsController;
use App\Http\Controllers\Tasks\TaskTypeController;
use App\Http\Controllers\Tasks\TemplateController;
use App\Http\Controllers\Tasks\TimeController;
use App\Http\Controllers\Tasks\TimesheetController;
use App\Http\Controllers\Tasks\WorkloadController;
use App\Http\Controllers\VerifyController;
use Illuminate\Support\Facades\Route;

// Intake forms: public ones open without signing in; internal ones send guests to the login page.
Route::get('forms/{token}', [IntakeFormController::class, 'show'])->name('forms.show');
Route::post('forms/{token}', [IntakeFormController::class, 'submit'])->middleware('throttle:3,1')->name('forms.submit');

// Reviewing a deliverable from a temporary link (no account).
Route::get('review/done', [ReviewLinkController::class, 'done'])->name('review.done');
Route::get('review/{token}', [ReviewLinkController::class, 'show'])->name('review.show');
Route::get('review/{token}/files/{attachment}', [ReviewLinkController::class, 'file'])->name('review.file');
Route::post('review/{token}/files/{attachment}/comments', [ReviewLinkController::class, 'comment'])->middleware('throttle:30,1')->name('review.comment');
Route::post('review/{token}/decision', [ReviewLinkController::class, 'decide'])->middleware('throttle:10,1')->name('review.decide');

// «أوقفوها من هنا» in automatic client emails: signed link, no login (MailUnsubscribeController).
Route::middleware(['signed', 'throttle:20,1'])->group(function () {
    Route::get('mail/unsubscribe/{client}', [\App\Http\Controllers\MailUnsubscribeController::class, 'show'])->name('mail.unsubscribe');
    Route::post('mail/unsubscribe/{client}', [\App\Http\Controllers\MailUnsubscribeController::class, 'store'])->name('mail.unsubscribe.store');
});

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:20,1');
    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:6,1')->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
    // Two-step sign-in: the code after the password (LoginController).
    Route::get('two-factor-challenge', [LoginController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('two-factor-challenge', [LoginController::class, 'verify'])->middleware('throttle:20,1')->name('two-factor.verify');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    Route::redirect('/', '/dashboard');
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::put('dashboard/layout', [DashboardController::class, 'layout'])->name('dashboard.layout');

    // Client portal (portal accounts only; checked in the controller).
    Route::prefix('portal')->name('portal.')->controller(PortalController::class)->group(function () {
        Route::get('/', 'home')->name('home');
        Route::get('projects', 'projects')->name('projects');
        Route::get('projects/{project}', 'project')->whereNumber('project')->name('project');
        Route::get('deliverables', 'deliverables')->name('deliverables');
        Route::get('deliverables/{deliverable}', 'deliverable')->whereNumber('deliverable')->name('deliverable');
        Route::post('deliverables/{deliverable}/files/{attachment}/comments', 'comment')->middleware('throttle:60,1')->name('comment');
        Route::post('deliverables/{deliverable}/decision', 'decide')->middleware('throttle:20,1')->name('decide');
        Route::get('invoices', 'invoices')->name('invoices');
        Route::get('invoices/{invoice}/pdf', 'invoicePdf')->whereNumber('invoice')->name('invoice.pdf');
        Route::get('requests', 'requests')->name('requests');
        Route::post('requests', 'storeRequest')->middleware('throttle:20,1')->name('requests.store');
        Route::get('files', 'files')->name('files');
        Route::get('files/{attachment}', 'file')->name('file');
        Route::get('reports', 'reports')->name('reports');
        Route::get('reports/{month}', 'report')->where('month', '\\d{4}-\\d{2}')->name('report');
    });

    // Verifying a signed financial document (the QR code on its PDF). Scoped to the people it concerns, in the controller.
    Route::get('verify', [VerifyController::class, 'index'])->name('verify');
    Route::get('verify/{code}', [VerifyController::class, 'show'])->where('code', '[A-Za-z0-9\-]{1,40}')->middleware('throttle:30,1')->name('verify.show');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('profile/sidebar', [ProfileController::class, 'sidebar'])->name('profile.sidebar');
    Route::put('profile/notifications', [ProfileController::class, 'notifications'])->name('profile.notifications');
    // The short guide, by role.
    Route::get('help', fn () => \Inertia\Inertia::render('Help', ['guide' => \App\Support\Guide::for(request()->user())]))->name('help');
    // «الإعدادات» in the sidebar: the first settings page this person may open.
    Route::get('settings', function (\Illuminate\Http\Request $request) {
        $pages = ['/admin/users' => 'users.view', '/admin/roles' => 'users.manage', '/admin/activity' => 'audit.view', '/settings/company' => 'settings.manage',
            '/settings/currencies' => 'settings.exchange_rates', '/settings/storage' => 'settings.storage'];
        foreach ($pages as $url => $perm) {
            if ($request->user()->hasPermission($perm)) {
                return redirect($url);
            }
        }
        abort(403);
    })->name('settings.home');
    Route::put('profile/password', [ProfileController::class, 'password'])->middleware('throttle:6,1')->name('profile.password');
    // «حسابي ← التحقق بخطوتين» (TwoFactorController).
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('profile/two-factor', [\App\Http\Controllers\TwoFactorController::class, 'begin'])->name('two-factor.begin');
        Route::post('profile/two-factor/confirm', [\App\Http\Controllers\TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
        Route::post('profile/two-factor/recovery-codes', [\App\Http\Controllers\TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery');
        Route::delete('profile/two-factor', [\App\Http\Controllers\TwoFactorController::class, 'disable'])->name('two-factor.disable');
    });

    // Attachments on any record; access follows the record's own permissions (checked in the controller).
    Route::post('attachments', [AttachmentController::class, 'store'])->middleware('throttle:60,1')->name('attachments.store');
    Route::get('attachments/{attachment}/open', [AttachmentController::class, 'open'])->name('attachments.open');
    Route::get('attachments/{attachment}/inline', [AttachmentController::class, 'inline'])->name('attachments.inline');
    Route::patch('attachments/{attachment}/client-visible', [AttachmentController::class, 'clientVisible'])->name('attachments.client-visible');
    Route::post('attachments/{attachment}/retry', [AttachmentController::class, 'retry'])->name('attachments.retry');
    Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/poll', [NotificationController::class, 'poll'])->name('notifications.poll');
    Route::post('notifications/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::post('notifications/unread', [InboxController::class, 'unread'])->name('notifications.unread');
    Route::delete('notifications', [InboxController::class, 'destroy'])->name('notifications.destroy');
    Route::get('inbox', [InboxController::class, 'index'])->name('inbox');

    // My Work, reminders and time tracking.
    Route::middleware('can:tasks.view')->group(function () {
        Route::get('my-work', [MyWorkController::class, 'index'])->name('my-work');
        Route::get('my-work/calendar', [MyWorkController::class, 'calendar'])->name('my-work.calendar');
        Route::post('reminders', [ReminderController::class, 'store'])->name('reminders.store');
        Route::patch('reminders/{reminder}', [ReminderController::class, 'update'])->name('reminders.update');
        Route::delete('reminders/{reminder}', [ReminderController::class, 'destroy'])->name('reminders.destroy');
    });
    Route::middleware('can:tasks.track_time')->group(function () {
        Route::get('my-work/time', [MyWorkController::class, 'time'])->name('my-work.time');
        Route::post('timer/start', [TimeController::class, 'start'])->name('timer.start');
        Route::post('timer/stop', [TimeController::class, 'stop'])->name('timer.stop');
        Route::post('time-entries', [TimeController::class, 'store'])->name('time-entries.store');
        Route::patch('time-entries/{entry}', [TimeController::class, 'update'])->name('time-entries.update');
        Route::delete('time-entries/{entry}', [TimeController::class, 'destroy'])->name('time-entries.destroy');
        Route::post('timesheets/submit', [TimesheetController::class, 'submit'])->name('timesheets.submit');
    });
    Route::middleware('can:tasks.approve_time')->group(function () {
        Route::get('tasks/timesheets', [TimesheetController::class, 'index'])->name('timesheets.index');
        Route::post('timesheets/{timesheet}/decide', [TimesheetController::class, 'decide'])->name('timesheets.decide');
    });

    // CRM. Record-level checks (own / assigned / all) happen in the controllers.
    Route::prefix('crm')->name('crm.')->group(function () {
        Route::middleware('can:crm.view')->group(function () {
            Route::get('leads', [LeadController::class, 'index'])->name('leads.index');
            Route::get('leads/duplicates', [LeadController::class, 'duplicates'])->name('leads.duplicates');
            Route::get('leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
            Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
            Route::get('clients/{client}', [ClientController::class, 'show'])->name('clients.show');
            Route::get('clients/{client}/monthly-report/{month}', [ClientController::class, 'monthlyReport'])->where('month', '\\d{4}-\\d{2}')->name('clients.monthly_report');
            Route::get('opportunities', [OpportunityController::class, 'index'])->name('opportunities.index');
            Route::get('opportunities/{opportunity}', [OpportunityController::class, 'show'])->name('opportunities.show');
            Route::get('activities', [ActivityController::class, 'index'])->name('activities.index');
            Route::post('activities', [ActivityController::class, 'store'])->name('activities.store');
            Route::put('activities/{activity}', [ActivityController::class, 'update'])->name('activities.update');
            Route::post('activities/{activity}/complete', [ActivityController::class, 'complete'])->name('activities.complete');
            Route::get('services', [ServiceController::class, 'index'])->name('services.index');
            Route::get('quotes', [QuoteController::class, 'index'])->name('quotes.index');
            Route::get('quotes/{quote}', [QuoteController::class, 'show'])->whereNumber('quote')->name('quotes.show');
            Route::get('quotes/{quote}/pdf', [QuoteController::class, 'pdf'])->name('quotes.pdf');
            Route::get('contracts', [ContractController::class, 'index'])->name('contracts.index');
            Route::get('contracts/{contract}', [ContractController::class, 'show'])->whereNumber('contract')->name('contracts.show');
            Route::get('contracts/{contract}/pdf', [ContractController::class, 'pdf'])->name('contracts.pdf');
        });
        Route::middleware('can:crm.create')->group(function () {
            Route::post('leads', [LeadController::class, 'store'])->name('leads.store');
            Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
            Route::post('opportunities', [OpportunityController::class, 'store'])->name('opportunities.store');
            Route::get('quotes/create', [QuoteController::class, 'create'])->name('quotes.create');
            Route::post('quotes', [QuoteController::class, 'store'])->name('quotes.store');
            Route::post('quotes/{quote}/duplicate', [QuoteController::class, 'duplicate'])->name('quotes.duplicate');
            Route::get('contracts/create', [ContractController::class, 'create'])->name('contracts.create');
            Route::post('contracts', [ContractController::class, 'store'])->name('contracts.store');
            Route::post('contracts/{contract}/duplicate', [ContractController::class, 'duplicate'])->name('contracts.duplicate');
        });
        Route::middleware('can:crm.edit')->group(function () {
            Route::put('leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
            Route::post('leads/{lead}/move', [LeadController::class, 'move'])->name('leads.move');
            Route::post('leads/{lead}/merge', [LeadController::class, 'merge'])->name('leads.merge');
            Route::put('clients/{client}', [ClientController::class, 'update'])->name('clients.update');
            Route::post('clients/{client}/contacts', [ContactController::class, 'store'])->name('contacts.store');
            Route::put('clients/{client}/contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
            Route::delete('clients/{client}/contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');
            Route::post('clients/{client}/portal', [PortalAccessController::class, 'store'])->name('clients.portal.store');
            Route::post('clients/{client}/portal/{user}/active', [PortalAccessController::class, 'active'])->name('clients.portal.active');
            Route::post('clients/{client}/portal/{user}/link', [PortalAccessController::class, 'link'])->name('clients.portal.link');
            Route::put('opportunities/{opportunity}', [OpportunityController::class, 'update'])->name('opportunities.update');
            Route::post('opportunities/{opportunity}/stage', [OpportunityController::class, 'stage'])->name('opportunities.stage');
            Route::delete('activities/{activity}', [ActivityController::class, 'destroy'])->name('activities.destroy');
            Route::get('quotes/{quote}/edit', [QuoteController::class, 'edit'])->name('quotes.edit');
            Route::put('quotes/{quote}', [QuoteController::class, 'update'])->name('quotes.update');
            Route::post('quotes/{quote}/issue', [QuoteController::class, 'issue'])->name('quotes.issue');
            Route::post('quotes/{quote}/email', [QuoteController::class, 'email'])->middleware('throttle:20,1')->name('quotes.email');
            Route::post('contracts/{contract}/email', [ContractController::class, 'email'])->middleware('throttle:20,1')->name('contracts.email');
            Route::put('clients/{client}/mail', [ClientController::class, 'mail'])->name('clients.mail');
            Route::post('quotes/{quote}/accept', [QuoteController::class, 'accept'])->name('quotes.accept');
            Route::post('quotes/{quote}/reject', [QuoteController::class, 'reject'])->name('quotes.reject');
            Route::post('quotes/{quote}/cancel', [QuoteController::class, 'cancel'])->name('quotes.cancel');
            Route::get('contracts/{contract}/edit', [ContractController::class, 'edit'])->name('contracts.edit');
            Route::put('contracts/{contract}', [ContractController::class, 'update'])->name('contracts.update');
            Route::post('contracts/{contract}/issue', [ContractController::class, 'issue'])->name('contracts.issue');
            Route::post('contracts/{contract}/sign', [ContractController::class, 'sign'])->name('contracts.sign');
            Route::post('contracts/{contract}/complete', [ContractController::class, 'complete'])->name('contracts.complete');
            Route::post('contracts/{contract}/terminate', [ContractController::class, 'terminate'])->name('contracts.terminate');
            Route::post('contracts/{contract}/cancel', [ContractController::class, 'cancel'])->name('contracts.cancel');
            Route::post('contracts/{contract}/renew', [ContractController::class, 'renew'])->name('contracts.renew');
            Route::post('contracts/{contract}/schedule/{row}', [ContractController::class, 'milestone'])->name('contracts.milestone');
        });
        Route::middleware('can:crm.delete')->group(function () {
            Route::delete('leads/{lead}', [LeadController::class, 'destroy'])->name('leads.destroy');
            Route::delete('clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');
            Route::delete('opportunities/{opportunity}', [OpportunityController::class, 'destroy'])->name('opportunities.destroy');
            Route::delete('quotes/{quote}', [QuoteController::class, 'destroy'])->name('quotes.destroy');
            Route::delete('contracts/{contract}', [ContractController::class, 'destroy'])->name('contracts.destroy');
        });
        Route::middleware('can:settings.manage')->group(function () {
            Route::post('services', [ServiceController::class, 'store'])->name('services.store');
            Route::put('services/{service}', [ServiceController::class, 'update'])->name('services.update');
            Route::delete('services/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');
        });
        Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->middleware('can:crm.convert')->name('leads.convert');
    });

    // Projects. Record-level checks (own / assigned / all) happen in the controllers.
    Route::prefix('projects')->group(function () {
        Route::middleware('can:projects.view')->group(function () {
            Route::get('/', [ProjectController::class, 'index'])->name('projects.index');
            Route::get('{project}', [ProjectController::class, 'show'])->whereNumber('project')->name('projects.show');
            Route::get('{project}/deliverables/{deliverable}', [DeliverableController::class, 'show'])->name('projects.deliverables.show');
            Route::post('{project}/deliverables/{deliverable}/files/{attachment}/comments', [DeliverableController::class, 'comment'])->name('projects.deliverables.comment');
            Route::patch('{project}/deliverables/{deliverable}/comments/{comment}', [DeliverableController::class, 'updateComment'])->name('projects.deliverables.comment.update');
            Route::delete('{project}/deliverables/{deliverable}/comments/{comment}', [DeliverableController::class, 'destroyComment'])->name('projects.deliverables.comment.destroy');
        });
        Route::middleware('can:projects.create')->group(function () {
            Route::get('create', [ProjectController::class, 'create'])->name('projects.create');
            Route::post('/', [ProjectController::class, 'store'])->name('projects.store');
        });
        Route::middleware('can:projects.edit')->group(function () {
            Route::get('{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
            Route::put('{project}', [ProjectController::class, 'update'])->name('projects.update');
            Route::post('{project}/status', [ProjectController::class, 'status'])->name('projects.status');

            Route::post('{project}/milestones', [ProjectItemController::class, 'storeMilestone'])->name('projects.milestones.store');
            Route::put('{project}/milestones/{milestone}', [ProjectItemController::class, 'updateMilestone'])->name('projects.milestones.update');
            Route::post('{project}/milestones/{milestone}/toggle', [ProjectItemController::class, 'toggleMilestone'])->name('projects.milestones.toggle');
            Route::post('{project}/milestones/{milestone}/move', [ProjectItemController::class, 'moveMilestone'])->name('projects.milestones.move');
            Route::delete('{project}/milestones/{milestone}', [ProjectItemController::class, 'destroyMilestone'])->name('projects.milestones.destroy');

            Route::post('{project}/risks', [ProjectItemController::class, 'storeRisk'])->name('projects.risks.store');
            Route::put('{project}/risks/{risk}', [ProjectItemController::class, 'updateRisk'])->name('projects.risks.update');
            Route::delete('{project}/risks/{risk}', [ProjectItemController::class, 'destroyRisk'])->name('projects.risks.destroy');

            Route::post('{project}/issues', [ProjectItemController::class, 'storeIssue'])->name('projects.issues.store');
            Route::put('{project}/issues/{issue}', [ProjectItemController::class, 'updateIssue'])->name('projects.issues.update');
            Route::delete('{project}/issues/{issue}', [ProjectItemController::class, 'destroyIssue'])->name('projects.issues.destroy');

            Route::post('{project}/changes', [ProjectItemController::class, 'storeChange'])->name('projects.changes.store');
            Route::delete('{project}/changes/{change}', [ProjectItemController::class, 'destroyChange'])->name('projects.changes.destroy');

            // Deliverables and the client's review (client portal).
            Route::post('{project}/deliverables', [DeliverableController::class, 'store'])->name('projects.deliverables.store');
            Route::put('{project}/deliverables/{deliverable}', [DeliverableController::class, 'update'])->name('projects.deliverables.update');
            Route::delete('{project}/deliverables/{deliverable}', [DeliverableController::class, 'destroy'])->name('projects.deliverables.destroy');
            Route::post('{project}/deliverables/{deliverable}/files', [DeliverableController::class, 'upload'])->middleware('throttle:60,1')->name('projects.deliverables.upload');
            Route::delete('{project}/deliverables/{deliverable}/files/{attachment}', [DeliverableController::class, 'removeFile'])->name('projects.deliverables.files.destroy');
            Route::post('{project}/deliverables/{deliverable}/send', [DeliverableController::class, 'send'])->name('projects.deliverables.send');
            Route::post('{project}/deliverables/{deliverable}/reopen', [DeliverableController::class, 'reopen'])->name('projects.deliverables.reopen');
            Route::post('{project}/deliverables/{deliverable}/link', [DeliverableController::class, 'link'])->name('projects.deliverables.link');
            Route::delete('{project}/deliverables/{deliverable}/link', [DeliverableController::class, 'revokeLink'])->name('projects.deliverables.link.revoke');
        });
        Route::middleware('can:projects.approve_changes')->group(function () {
            Route::post('{project}/changes/{change}/approve', [ProjectItemController::class, 'approveChange'])->name('projects.changes.approve');
            Route::post('{project}/changes/{change}/reject', [ProjectItemController::class, 'rejectChange'])->name('projects.changes.reject');
        });
        Route::delete('{project}', [ProjectController::class, 'destroy'])->middleware('can:projects.delete')->name('projects.destroy');
    });

    // Finance (phase 4). Record-level checks (own / all) happen in the controllers.
    Route::prefix('finance')->name('finance.')->group(function () {
        // Expenses and advances: employees submit their own (finance.expense); checks are in the controllers.
        Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::get('expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
        Route::post('expenses', [ExpenseController::class, 'store'])->middleware('once')->name('expenses.store');
        Route::get('expenses/{expense}', [ExpenseController::class, 'show'])->whereNumber('expense')->name('expenses.show');
        Route::get('expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
        Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::post('expenses/{expense}/approve', [ExpenseController::class, 'approve'])->name('expenses.approve');
        Route::put('expenses/{expense}/allocation', [ExpenseController::class, 'allocate'])->name('expenses.allocate');
        Route::post('expenses/{expense}/reject', [ExpenseController::class, 'reject'])->name('expenses.reject');
        Route::post('expenses/{expense}/cancel', [ExpenseController::class, 'cancel'])->name('expenses.cancel');
        Route::post('expense-categories', [ExpenseCategoryController::class, 'store'])->name('expense-categories.store');
        Route::put('expense-categories/{category}', [ExpenseCategoryController::class, 'update'])->name('expense-categories.update');
        Route::delete('expense-categories/{category}', [ExpenseCategoryController::class, 'destroy'])->name('expense-categories.destroy');
        Route::post('vendors', [VendorController::class, 'store'])->name('vendors.store');
        Route::get('advances', [AdvanceController::class, 'index'])->name('advances.index');
        Route::post('advances', [AdvanceController::class, 'store'])->middleware('once')->name('advances.store');
        Route::get('advances/{advance}', [AdvanceController::class, 'show'])->name('advances.show');
        Route::post('advances/{advance}/return', [AdvanceController::class, 'returnMoney'])->middleware('once')->name('advances.return');
        Route::post('advances/{advance}/reverse', [AdvanceController::class, 'reverse'])->name('advances.reverse');
        Route::post('advance-requests/{advanceRequest}/approve', [AdvanceController::class, 'approveRequest'])->name('advance-requests.approve');
        Route::post('advance-requests/{advanceRequest}/reject', [AdvanceController::class, 'rejectRequest'])->name('advance-requests.reject');
        Route::get('reimbursements', [ReimbursementController::class, 'index'])->name('reimbursements.index');
        Route::post('reimbursements', [ReimbursementController::class, 'store'])->middleware('once')->name('reimbursements.store');
        Route::post('reimbursements/{reimbursement}/reverse', [ReimbursementController::class, 'reverse'])->name('reimbursements.reverse');
        // Printed payment vouchers (finance.view «all», checked in the controller).
        Route::get('vendor-payments/{payment}/pdf', [PayoutVoucherController::class, 'vendorPayment'])->name('vendor-payments.pdf');
        Route::get('advances/{advance}/pdf', [PayoutVoucherController::class, 'advance'])->name('advances.pdf');
        Route::get('reimbursements/{reimbursement}/pdf', [PayoutVoucherController::class, 'reimbursement'])->name('reimbursements.pdf');
        // Budgets: finance or project budget managers (checked in the controller).
        Route::get('budgets', [BudgetController::class, 'index'])->name('budgets.index');
        Route::get('budgets/create', [BudgetController::class, 'create'])->name('budgets.create');
        Route::post('budgets', [BudgetController::class, 'store'])->name('budgets.store');
        Route::get('budgets/{budget}', [BudgetController::class, 'show'])->whereNumber('budget')->name('budgets.show');
        Route::get('budgets/{budget}/edit', [BudgetController::class, 'edit'])->name('budgets.edit');
        Route::put('budgets/{budget}', [BudgetController::class, 'update'])->name('budgets.update');
        Route::delete('budgets/{budget}', [BudgetController::class, 'destroy'])->name('budgets.destroy');
        Route::post('cost-centers', [BudgetController::class, 'storeCenter'])->name('cost-centers.store');
        Route::put('cost-centers/{center}', [BudgetController::class, 'updateCenter'])->name('cost-centers.update');
        Route::delete('cost-centers/{center}', [BudgetController::class, 'destroyCenter'])->name('cost-centers.destroy');
        Route::post('vendors/{vendor}/pay', [VendorController::class, 'pay'])->middleware('once')->name('vendors.pay');
        Route::post('vendor-payments/{payment}/allocate', [VendorController::class, 'allocate'])->middleware('once')->name('vendor-payments.allocate');
        Route::post('vendor-payments/{payment}/reverse', [VendorController::class, 'reversePayment'])->name('vendor-payments.reverse');
        Route::middleware('can:finance.view')->group(function () {
            Route::get('/', [FinanceReportController::class, 'dashboard'])->name('dashboard');
            Route::get('reports', [FinanceReportController::class, 'index'])->name('reports');
            Route::get('reports/xlsx', [FinanceReportController::class, 'export'])->name('reports.xlsx');
            Route::get('vendors', [VendorController::class, 'index'])->name('vendors.index');
            Route::get('vendors/{vendor}', [VendorController::class, 'show'])->name('vendors.show');
        });
        Route::middleware('can:finance.edit')->group(function () {
            Route::put('vendors/{vendor}', [VendorController::class, 'update'])->name('vendors.update');
            Route::delete('vendors/{vendor}', [VendorController::class, 'destroy'])->name('vendors.destroy');
        });

        Route::middleware('can:finance.view')->group(function () {
            Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
            Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
            Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
            Route::get('billable-time/{project}', [InvoiceController::class, 'billableTime'])->name('billable-time');
            Route::get('pending-schedules/{client}', [InvoiceController::class, 'pendingSchedules'])->name('pending-schedules');
            Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::get('payments/{payment}', [PaymentController::class, 'show'])->whereNumber('payment')->name('payments.show');
            Route::get('payments/{payment}/pdf', [PaymentController::class, 'pdf'])->name('payments.pdf');
            Route::get('client-open/{client}', [PaymentController::class, 'clientOpen'])->name('client-open');
            Route::get('convert', [PaymentController::class, 'convert'])->name('convert');
            Route::get('receivables', [ReceivablesController::class, 'index'])->name('receivables');
            Route::get('statements/{client}', [ReceivablesController::class, 'statement'])->name('statements.show');
            Route::get('statements/{client}/xlsx', [ReceivablesController::class, 'statementXlsx'])->name('statements.xlsx');
            Route::get('statements/{client}/pdf', [ReceivablesController::class, 'statementPdf'])->name('statements.pdf');
            Route::post('statements/{client}/email', [ReceivablesController::class, 'statementEmail'])->middleware('throttle:20,1')->name('statements.email');
            // Accounts check scope "all" in the controller.
            Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
            Route::get('accounts/{account}', [AccountController::class, 'show'])->name('accounts.show');
            Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
            Route::put('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
            Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');
            Route::post('accounts/{account}/restore', [AccountController::class, 'restore'])->name('accounts.restore');
            Route::post('transfers', [AccountController::class, 'transfer'])->middleware('once')->name('transfers.store');
            Route::post('transfers/{transfer}/reverse', [AccountController::class, 'reverseTransfer'])->name('transfers.reverse');
        });
        Route::middleware('can:finance.create')->group(function () {
            Route::get('invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
            Route::post('invoices', [InvoiceController::class, 'store'])->middleware('once')->name('invoices.store');
            Route::post('invoices/{invoice}/duplicate', [InvoiceController::class, 'duplicate'])->name('invoices.duplicate');
            Route::get('payments/create', [PaymentController::class, 'create'])->name('payments.create');
            Route::post('payments', [PaymentController::class, 'store'])->middleware('once')->name('payments.store');
        });
        Route::middleware('can:finance.edit')->group(function () {
            Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
            Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
            Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
            Route::post('invoices/{invoice}/email', [InvoiceController::class, 'email'])->middleware('throttle:20,1')->name('invoices.email');
            Route::post('payments/{payment}/allocate', [PaymentController::class, 'allocate'])->middleware('once')->name('payments.allocate');
            Route::delete('allocations/{allocation}', [PaymentController::class, 'deallocate'])->name('allocations.destroy');
            Route::post('payments/{payment}/refund', [PaymentController::class, 'refund'])->middleware('once')->name('payments.refund');
        });
        Route::middleware('can:finance.delete')->group(function () {
            Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
            Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
            Route::post('payments/{payment}/reverse', [PaymentController::class, 'reverse'])->name('payments.reverse');
        });
    });

    // Tasks. Record-level checks (own / assigned / all) happen in the controllers.
    Route::prefix('tasks')->name('tasks.')->group(function () {
        Route::middleware('can:tasks.view')->group(function () {
            Route::get('/', [TaskController::class, 'index'])->name('index');
            Route::get('export', [TaskController::class, 'export'])->name('export');
            Route::get('export/gantt', [TaskController::class, 'exportGantt'])->name('export.gantt');
            Route::get('lookup', [DependencyController::class, 'lookup'])->name('lookup');
            Route::get('workload', [WorkloadController::class, 'index'])->name('workload');
            Route::get('automations', [AutomationController::class, 'index'])->name('automations');
            Route::get('forms', [IntakeFormController::class, 'index'])->name('forms');
            Route::get('forms/fields', [IntakeFormController::class, 'fields'])->name('forms.fields');
            // Sharing (checked per place in the controller: who manages the client / project / list, or users.manage).
            Route::get('access', [AccessController::class, 'index'])->name('access.index');
            Route::post('access', [AccessController::class, 'store'])->name('access.store');
            Route::post('access/invite', [AccessController::class, 'invite'])->middleware('throttle:20,1')->name('access.invite');
            Route::post('access/link/{user}', [AccessController::class, 'link'])->name('access.link');
            Route::put('access/{grant}', [AccessController::class, 'update'])->name('access.update');
            Route::delete('access/{grant}', [AccessController::class, 'destroy'])->name('access.destroy');
            Route::get('{task}/proof/{attachment}', [ProofController::class, 'show'])->whereNumber('task')->name('proof');
            Route::post('proof/{attachment}/comments', [ProofController::class, 'comment'])->middleware('throttle:60,1')->name('proof.comment');
            Route::patch('proof-comments/{comment}', [ProofController::class, 'update'])->name('proof.update');
            Route::delete('proof-comments/{comment}', [ProofController::class, 'destroy'])->name('proof.destroy');
            Route::post('proof/{attachment}/version', [ProofController::class, 'version'])->name('proof.version');
            Route::put('workload/capacity/{person}', [WorkloadController::class, 'capacity'])->name('workload.capacity');
            Route::post('time-off', [WorkloadController::class, 'storeTimeOff'])->name('time-off.store');
            Route::delete('time-off/{timeOff}', [WorkloadController::class, 'destroyTimeOff'])->name('time-off.destroy');
            Route::post('views', [SavedViewController::class, 'store'])->name('views.store');
            Route::put('views/{view}', [SavedViewController::class, 'update'])->name('views.update');
            Route::delete('views/{view}', [SavedViewController::class, 'destroy'])->name('views.destroy');
            Route::post('bulk', [TaskController::class, 'bulk'])->name('bulk');
            Route::get('{task}', [TaskController::class, 'show'])->whereNumber('task')->name('show');
            Route::post('{task}/watch', [TaskController::class, 'watch'])->name('watch');
            Route::post('{task}/comments', [CommentController::class, 'store'])->middleware('throttle:60,1')->name('comments.store');
            Route::patch('comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
            Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
            Route::post('comments/{comment}/resolve', [CommentController::class, 'resolve'])->name('comments.resolve');
            Route::post('comments/{comment}/assign', [CommentController::class, 'assign'])->name('comments.assign');
        });
        Route::post('/', [TaskController::class, 'store'])->middleware('can:tasks.create')->name('store');
        Route::post('templates/{template}/apply', [TemplateController::class, 'apply'])->middleware('can:tasks.create')->name('templates.apply');
        Route::middleware('can:tasks.edit')->group(function () {
            Route::patch('{task}', [TaskController::class, 'update'])->name('update');
            Route::post('{task}/move', [TaskController::class, 'move'])->name('move');
            Route::post('{task}/lists', [TaskController::class, 'link'])->name('link');
            Route::delete('{task}/lists/{list}', [TaskController::class, 'unlink'])->name('unlink');
            Route::post('{task}/parent', [TaskController::class, 'parent'])->name('parent');
            Route::post('{task}/reorder', [TaskController::class, 'reorder'])->name('reorder');
            Route::post('{task}/checklists', [ChecklistController::class, 'store'])->name('checklists.store');
            Route::put('checklists/{checklist}', [ChecklistController::class, 'update'])->name('checklists.update');
            Route::delete('checklists/{checklist}', [ChecklistController::class, 'destroy'])->name('checklists.destroy');
            Route::post('checklists/{checklist}/items', [ChecklistController::class, 'storeItem'])->name('checklists.items.store');
            Route::patch('checklist-items/{item}', [ChecklistController::class, 'updateItem'])->name('checklists.items.update');
            Route::delete('checklist-items/{item}', [ChecklistController::class, 'destroyItem'])->name('checklists.items.destroy');
            Route::post('lists', [TaskListController::class, 'store'])->name('lists.store');
            Route::put('lists/{list}', [TaskListController::class, 'update'])->name('lists.update');
            Route::delete('lists/{list}', [TaskListController::class, 'destroy'])->name('lists.destroy');
            Route::put('lists/{list}/statuses', [TaskListController::class, 'statuses'])->name('lists.statuses');
            Route::post('tags', [TaskSettingsController::class, 'storeTag'])->name('tags.store');
            Route::post('fields', [CustomFieldController::class, 'store'])->name('fields.store');
            Route::put('fields/{field}', [CustomFieldController::class, 'update'])->name('fields.update');
            Route::delete('fields/{field}', [CustomFieldController::class, 'destroy'])->name('fields.destroy');
            Route::put('{task}/fields/{field}', [CustomFieldController::class, 'setValue'])->name('fields.value');
            Route::post('{task}/dependencies', [DependencyController::class, 'store'])->name('dependencies.store');
            Route::post('automations', [AutomationController::class, 'store'])->name('automations.store');
            Route::put('automations/{automation}', [AutomationController::class, 'update'])->name('automations.update');
            Route::delete('automations/{automation}', [AutomationController::class, 'destroy'])->name('automations.destroy');
            Route::post('templates', [TemplateController::class, 'store'])->name('templates.store');
            Route::post('forms', [IntakeFormController::class, 'store'])->name('forms.store');
            Route::put('forms/{form}', [IntakeFormController::class, 'update'])->name('forms.update');
            Route::delete('forms/{form}', [IntakeFormController::class, 'destroy'])->name('forms.destroy');
            Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');
            Route::delete('dependencies/{dependency}', [DependencyController::class, 'destroy'])->name('dependencies.destroy');
        });
        Route::middleware('can:tasks.delete')->group(function () {
            Route::delete('{task}', [TaskController::class, 'destroy'])->name('destroy');
            Route::post('{id}/restore', [TaskController::class, 'restore'])->whereNumber('id')->name('restore');
        });
    });

    // Self-service for every staff member: attendance, leave, daily work log.
    Route::prefix('self')->name('self.')->group(function () {
        Route::get('attendance', [SelfServiceController::class, 'attendance'])->name('attendance');
        Route::get('leave', [SelfServiceController::class, 'leave'])->name('leave');
        Route::post('leave', [SelfServiceController::class, 'storeLeave'])->name('leave.store');
        Route::get('leave/preview', [SelfServiceController::class, 'leavePreview'])->name('leave.preview');
        Route::post('leave/{leave}/cancel', [SelfServiceController::class, 'cancelLeave'])->name('leave.cancel');
        Route::get('work-log', [SelfServiceController::class, 'workLog'])->name('work-log');
        Route::post('work-log', [SelfServiceController::class, 'saveWorkLog'])->name('work-log.save');
        Route::get('advances', [SelfServiceController::class, 'advances'])->name('advances');
        Route::post('advances', [SelfServiceController::class, 'storeAdvanceRequest'])->middleware('once')->name('advances.request');
        Route::post('advance-requests/{advanceRequest}/cancel', [SelfServiceController::class, 'cancelAdvanceRequest'])->name('advances.cancel');
    });
    Route::get('privacy', [PrivacyController::class, 'show'])->name('privacy');
    Route::post('privacy/ack', [PrivacyController::class, 'acknowledge'])->name('privacy.ack');
    Route::post('attendance/check-in', [SelfServiceController::class, 'checkIn'])->name('attendance.check-in');
    Route::post('attendance/check-out', [SelfServiceController::class, 'checkOut'])->name('attendance.check-out');

    // Human resources. Own record and checklist items open without hr.view (checked in the controllers).
    Route::prefix('hr')->name('hr.')->group(function () {
        Route::get('/', fn () => redirect(match (true) {
            request()->user()->hasPermission('hr.view') => '/hr/employees',
            request()->user()->hasPermission('payroll.view') && ! request()->user()->hasPermission('hr.approve_leave') => '/hr/payroll',
            default => '/hr/leaves',
        }))->name('home');
        Route::get('leaves', [LeaveController::class, 'index'])->name('leaves');
        // Reviews: everyone sees their own; managers and HR their team's (checked in Reviews).
        Route::get('reviews', [ReviewController::class, 'index'])->name('reviews');
        Route::post('reviews', [ReviewController::class, 'store'])->name('reviews.store');
        Route::post('review-cycles', [ReviewController::class, 'storeCycle'])->name('review-cycles.store');
        Route::post('review-cycles/{cycle}/toggle', [ReviewController::class, 'closeCycle'])->name('review-cycles.toggle');
        Route::post('review-templates', [ReviewController::class, 'saveTemplate'])->name('reviews.templates.store');
        Route::put('review-templates/{template}', [ReviewController::class, 'saveTemplate'])->name('reviews.templates.update');
        Route::delete('review-templates/{template}', [ReviewController::class, 'destroyTemplate'])->name('reviews.templates.destroy');
        Route::get('reviews/{review}', [ReviewController::class, 'show'])->name('reviews.show');
        Route::put('reviews/{review}', [ReviewController::class, 'update'])->name('reviews.update');
        Route::post('reviews/{review}/goals', [ReviewController::class, 'storeGoal'])->name('reviews.goals.store');
        Route::put('review-goals/{goal}', [ReviewController::class, 'updateGoal'])->name('reviews.goals.update');
        Route::delete('review-goals/{goal}', [ReviewController::class, 'destroyGoal'])->name('reviews.goals.destroy');
        Route::post('reviews/{review}/self', [ReviewController::class, 'self'])->name('reviews.self');
        Route::post('reviews/{review}/share', [ReviewController::class, 'share'])->name('reviews.share');
        Route::post('reviews/{review}/acknowledge', [ReviewController::class, 'acknowledge'])->name('reviews.acknowledge');
        Route::post('leaves/{leave}/approve', [LeaveController::class, 'approve'])->name('leaves.approve');
        Route::post('leaves/{leave}/reject', [LeaveController::class, 'reject'])->name('leaves.reject');
        Route::post('leaves/{leave}/cancel', [LeaveController::class, 'cancel'])->name('leaves.cancel');
        Route::get('me', [EmployeeController::class, 'me'])->name('me');
        Route::get('employees/{employee}', [EmployeeController::class, 'show'])->whereNumber('employee')->name('employees.show');
        Route::post('checklist-items/{item}/toggle', [HrChecklistController::class, 'toggle'])->name('checklists.toggle');
        // Payroll (phase 9). Bonuses also come from a person's manager (checked in Payroll::canAdjust).
        Route::post('payroll/adjustments', [PayrollController::class, 'storeAdjustment'])->middleware('once')->name('payroll.adjustments.store');
        Route::delete('payroll/adjustments/{adjustment}', [PayrollController::class, 'destroyAdjustment'])->name('payroll.adjustments.destroy');
        Route::put('payroll/lines/{line}', [PayrollController::class, 'updateLine'])->name('payroll.lines.update');
        Route::middleware('can:payroll.view')->group(function () {
            Route::get('payroll', [PayrollController::class, 'index'])->name('payroll.index');
            Route::get('payroll/report', [PayrollController::class, 'report'])->name('payroll.report');
            Route::get('payroll/report/export', [PayrollController::class, 'export'])->name('payroll.report.export');
            Route::get('payroll/{month}', [PayrollController::class, 'show'])->where('month', '\\d{4}-\\d{2}')->name('payroll.show');
        });
        Route::middleware('can:payroll.prepare')->group(function () {
            Route::post('payroll', [PayrollController::class, 'store'])->name('payroll.store');
            Route::post('payroll/{run}/rebuild', [PayrollController::class, 'rebuild'])->name('payroll.rebuild');
            Route::post('payroll/{run}/submit', [PayrollController::class, 'submit'])->name('payroll.submit');
            Route::delete('payroll/{run}', [PayrollController::class, 'destroy'])->name('payroll.destroy');
            Route::put('payroll/items/{item}', [PayrollController::class, 'updateItem'])->name('payroll.items.update');
            Route::post('payroll/items/{item}/reset', [PayrollController::class, 'resetItem'])->name('payroll.items.reset');
        });
        Route::middleware('can:payroll.approve')->group(function () {
            Route::post('payroll/{run}/approve', [PayrollController::class, 'approve'])->name('payroll.approve');
            Route::post('payroll/{run}/reopen', [PayrollController::class, 'reopen'])->name('payroll.reopen');
            Route::put('payroll-settings', [PayrollController::class, 'settings'])->name('payroll.settings');
        });
        Route::middleware('can:payroll.pay')->group(function () {
            Route::post('payroll/lines/{line}/deliver', [PayrollController::class, 'deliver'])->middleware('once')->name('payroll.deliver');
            Route::post('payroll/lines/{line}/undeliver', [PayrollController::class, 'undeliver'])->name('payroll.undeliver');
            Route::get('payroll/lines/{line}/pdf', [PayrollController::class, 'payslip'])->name('payroll.lines.pdf');
            Route::get('payroll/{run}/payslips', [PayrollController::class, 'payslips'])->name('payroll.payslips');
        });
        Route::middleware('can:hr.view')->group(function () {
            Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');
            Route::get('structure', [StructureController::class, 'index'])->name('structure');
            Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance');
            Route::get('work-logs', [WorkLogController::class, 'index'])->name('work-logs');
            Route::post('work-logs/{log}/rate', [WorkLogController::class, 'rate'])->name('work-logs.rate');
        });
        Route::middleware('can:hr.create')->group(function () {
            Route::get('employees/create', [EmployeeController::class, 'create'])->name('employees.create');
            Route::post('employees', [EmployeeController::class, 'store'])->name('employees.store');
        });
        Route::middleware('can:hr.edit')->group(function () {
            Route::get('employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
            Route::put('employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
            Route::post('employees/{employee}/terminate', [EmployeeController::class, 'terminate'])->name('employees.terminate');
            Route::post('employees/{employee}/reinstate', [EmployeeController::class, 'reinstate'])->name('employees.reinstate');
            Route::post('employees/{employee}/checklists', [HrChecklistController::class, 'store'])->name('checklists.store');
            Route::post('checklists/{checklist}/items', [HrChecklistController::class, 'addItem'])->name('checklists.items.store');
            Route::delete('checklist-items/{item}', [HrChecklistController::class, 'destroyItem'])->name('checklists.items.destroy');
            Route::delete('checklists/{checklist}', [HrChecklistController::class, 'destroy'])->name('checklists.destroy');
            Route::post('departments', [StructureController::class, 'storeDepartment'])->name('departments.store');
            Route::put('departments/{department}', [StructureController::class, 'updateDepartment'])->name('departments.update');
            Route::delete('departments/{department}', [StructureController::class, 'destroyDepartment'])->name('departments.destroy');
            Route::post('teams', [StructureController::class, 'storeTeam'])->name('teams.store');
            Route::put('teams/{team}', [StructureController::class, 'updateTeam'])->name('teams.update');
            Route::delete('teams/{team}', [StructureController::class, 'destroyTeam'])->name('teams.destroy');
            Route::post('attendance', [AttendanceController::class, 'store'])->name('attendance.store');
            Route::put('attendance/{session}', [AttendanceController::class, 'update'])->name('attendance.update');
            Route::delete('attendance/{session}', [AttendanceController::class, 'destroy'])->name('attendance.destroy');
            Route::post('attendance/{session}/place', [AttendanceController::class, 'savePlace'])->name('attendance.place');
            Route::get('settings', [HrSettingsController::class, 'index'])->name('settings');
            Route::post('schedules', [HrSettingsController::class, 'storeSchedule'])->name('schedules.store');
            Route::delete('schedules/{schedule}', [HrSettingsController::class, 'destroySchedule'])->name('schedules.destroy');
            Route::post('holidays', [HrSettingsController::class, 'storeHoliday'])->name('holidays.store');
            Route::delete('holidays/{holiday}', [HrSettingsController::class, 'destroyHoliday'])->name('holidays.destroy');
            Route::put('policy', [HrSettingsController::class, 'updatePolicy'])->name('policy.update');
            Route::post('locations', [HrSettingsController::class, 'storeLocation'])->name('locations.store');
            Route::delete('locations/{location}', [HrSettingsController::class, 'destroyLocation'])->name('locations.destroy');
            Route::put('privacy', [HrSettingsController::class, 'updatePrivacy'])->name('privacy.update');
            Route::post('leave-types', [LeaveController::class, 'storeType'])->name('leave-types.store');
            Route::put('leave-types/{type}', [LeaveController::class, 'updateType'])->name('leave-types.update');
            Route::post('leave-allowances/{user}', [LeaveController::class, 'allowance'])->name('leave-allowances.store');
        });
    });

    // Reports module: each report also needs its own module's permission (checked in the controller).
    Route::prefix('reports')->name('reports.')->middleware('can:reports.view')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('{key}', [ReportController::class, 'show'])->where('key', '[a-z_]+')->name('show');
        Route::get('{key}/xlsx', [ReportController::class, 'xlsx'])->where('key', '[a-z_]+')->name('xlsx');
        Route::get('{key}/pdf', [ReportController::class, 'pdf'])->where('key', '[a-z_]+')->name('pdf');
    });

    // Assets. The current holder opens the asset they hold without assets.view (checked in show).
    Route::prefix('assets')->name('assets.')->group(function () {
        Route::get('{asset}', [AssetController::class, 'show'])->whereNumber('asset')->name('show');
        Route::middleware('can:assets.view')->group(function () {
            Route::get('/', [AssetController::class, 'index'])->name('index');
            Route::get('tag/{tag}', [AssetController::class, 'byTag'])->name('tag');
            Route::get('labels', [AssetController::class, 'labels'])->name('labels');
            Route::get('scan', [AssetController::class, 'scan'])->name('scan');
            Route::get('bookings', [AssetOpsController::class, 'bookings'])->name('bookings');
            Route::post('bookings', [AssetOpsController::class, 'storeBooking'])->name('bookings.store');
            Route::post('bookings/{booking}/cancel', [AssetOpsController::class, 'cancelBooking'])->name('bookings.cancel');
            Route::get('maintenance', [AssetOpsController::class, 'maintenance'])->name('maintenance.index');
            Route::get('subscriptions', [AssetOpsController::class, 'subscriptions'])->name('subscriptions');
        });
        Route::middleware('can:assets.create')->group(function () {
            Route::get('create', [AssetController::class, 'create'])->name('create');
            Route::post('/', [AssetController::class, 'store'])->name('store');
        });
        Route::middleware('can:assets.edit')->group(function () {
            Route::get('{asset}/edit', [AssetController::class, 'edit'])->name('edit');
            Route::put('{asset}', [AssetController::class, 'update'])->name('update');
            Route::post('{asset}/maintenance', [AssetController::class, 'maintenance'])->name('maintenance');
            Route::post('categories', [AssetController::class, 'storeCategory'])->name('categories.store');
            Route::put('categories/{category}', [AssetController::class, 'updateCategory'])->name('categories.update');
            Route::delete('categories/{category}', [AssetController::class, 'destroyCategory'])->name('categories.destroy');
            Route::post('maintenance', [AssetOpsController::class, 'storeMaintenance'])->name('maintenance.store');
            Route::post('maintenance/{maintenance}/complete', [AssetOpsController::class, 'completeMaintenance'])->name('maintenance.complete');
            Route::post('maintenance/{maintenance}/cancel', [AssetOpsController::class, 'cancelMaintenance'])->name('maintenance.cancel');
            Route::post('subscriptions', [AssetOpsController::class, 'storeSubscription'])->name('subscriptions.store');
            Route::put('subscriptions/{subscription}', [AssetOpsController::class, 'updateSubscription'])->name('subscriptions.update');
            Route::post('subscriptions/{subscription}/renew', [AssetOpsController::class, 'renewSubscription'])->name('subscriptions.renew');
            Route::delete('subscription-renewals/{renewal}', [AssetOpsController::class, 'destroyRenewal'])->name('subscriptions.renewals.destroy');
        });
        Route::middleware('can:assets.assign')->group(function () {
            Route::post('{asset}/assign', [AssetController::class, 'assign'])->name('assign');
            Route::post('{asset}/receive', [AssetController::class, 'receive'])->name('receive');
        });
        Route::middleware('can:assets.delete')->group(function () {
            Route::post('{asset}/dispose', [AssetController::class, 'dispose'])->name('dispose');
            Route::post('{asset}/undispose', [AssetController::class, 'undispose'])->name('undispose');
        });
    });

    // Internal chat (phase 6): access is checked per channel in the controller (members, open channels).
    Route::prefix('chat')->name('chat.')->middleware('can:comms.view')->group(function () {
        Route::get('/', [ChatController::class, 'index'])->name('index');
        Route::get('search', [ChatController::class, 'search'])->name('search');
        Route::get('task-lists', [ChatController::class, 'taskLists'])->name('task-lists');
        Route::post('channels', [ChatController::class, 'storeChannel'])->name('channels.store');
        Route::post('dm/{user}', [ChatController::class, 'dm'])->name('dm');
        Route::get('messages/{message}/thread', [ChatController::class, 'thread'])->name('thread');
        Route::patch('messages/{message}', [ChatController::class, 'update'])->name('messages.update');
        Route::delete('messages/{message}', [ChatController::class, 'destroy'])->name('messages.destroy');
        Route::post('messages/{message}/react', [ChatController::class, 'react'])->name('messages.react');
        Route::post('messages/{message}/task', [ChatController::class, 'toTask'])->name('messages.task');
        Route::get('{channel}', [ChatController::class, 'show'])->whereNumber('channel')->name('show');
        Route::get('{channel}/older', [ChatController::class, 'older'])->name('older');
        Route::get('{channel}/poll', [ChatController::class, 'poll'])->name('poll');
        Route::post('{channel}/messages', [ChatController::class, 'store'])->middleware('throttle:120,1')->name('messages.store');
        Route::put('{channel}', [ChatController::class, 'updateChannel'])->name('channels.update');
        Route::post('{channel}/members', [ChatController::class, 'addMembers'])->name('members.add');
        Route::delete('{channel}/members/{user}', [ChatController::class, 'removeMember'])->name('members.remove');
        Route::post('{channel}/members/{user}/admin', [ChatController::class, 'admin'])->name('members.admin');
        Route::post('{channel}/join', [ChatController::class, 'join'])->name('join');
        Route::post('{channel}/leave', [ChatController::class, 'leave'])->name('leave');
        Route::post('{channel}/archive', [ChatController::class, 'archive'])->name('archive');
        Route::post('{channel}/mute', [ChatController::class, 'mute'])->name('mute');
    });

    // Announcements: every staff member reads theirs; publishing is checked in the controller (comms.announce).
    Route::prefix('announcements')->name('announcements.')->group(function () {
        Route::get('/', [AnnouncementController::class, 'index'])->name('index');
        Route::post('/', [AnnouncementController::class, 'store'])->name('store');
        Route::get('{announcement}', [AnnouncementController::class, 'show'])->name('show');
        Route::put('{announcement}', [AnnouncementController::class, 'update'])->name('update');
        Route::delete('{announcement}', [AnnouncementController::class, 'destroy'])->name('destroy');
        Route::post('{announcement}/publish', [AnnouncementController::class, 'publish'])->name('publish');
        Route::post('{announcement}/acknowledge', [AnnouncementController::class, 'acknowledge'])->name('acknowledge');
        Route::post('{announcement}/remind', [AnnouncementController::class, 'remind'])->name('remind');
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('users', [UserController::class, 'index'])->middleware('can:users.view')->name('users.index');
        Route::middleware('can:users.manage')->group(function () {
            Route::get('users/create', [UserController::class, 'create'])->name('users.create');
            Route::post('users', [UserController::class, 'store'])->name('users.store');
            Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
            Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::post('users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
            Route::post('users/{user}/invite', [UserController::class, 'invite'])->middleware('throttle:10,1')->name('users.invite');
            Route::post('users/{user}/two-factor/reset', [\App\Http\Controllers\TwoFactorController::class, 'reset'])->name('users.two-factor.reset');

            Route::get('roles', [RoleTemplateController::class, 'index'])->name('roles.index');
            Route::post('roles', [RoleTemplateController::class, 'store'])->name('roles.store');
            Route::put('roles/{roleTemplate}', [RoleTemplateController::class, 'update'])->name('roles.update');
            Route::delete('roles/{roleTemplate}', [RoleTemplateController::class, 'destroy'])->name('roles.destroy');
        });
        Route::get('activity', [ActivityLogController::class, 'index'])->middleware('can:audit.view')->name('activity.index');
    });

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::middleware('can:settings.manage')->group(function () {
            // System status and backups.
            Route::get('system', [\App\Http\Controllers\Settings\SystemController::class, 'index'])->name('system');
            Route::post('system/backup', [\App\Http\Controllers\Settings\SystemController::class, 'backup'])->middleware('throttle:6,1')->name('system.backup');
            Route::get('system/backups/{backup}', [\App\Http\Controllers\Settings\SystemController::class, 'download'])->name('system.backups.download');
            Route::get('system/mail/{mail}', [\App\Http\Controllers\Settings\MailController::class, 'show'])->name('system.mail.show');
            Route::post('system/mail/{mail}/retry', [\App\Http\Controllers\Settings\MailController::class, 'retry'])->middleware('throttle:20,1')->name('system.mail.retry');
            // Outgoing mail: SMTP, test message, client reminders.
            Route::get('mail', [\App\Http\Controllers\Settings\MailController::class, 'edit'])->name('mail');
            Route::put('mail', [\App\Http\Controllers\Settings\MailController::class, 'update'])->name('mail.update');
            Route::post('mail/test', [\App\Http\Controllers\Settings\MailController::class, 'test'])->middleware('throttle:6,1')->name('mail.test');
            Route::put('mail/automation', [\App\Http\Controllers\Settings\MailController::class, 'automation'])->name('mail.automation');
            // Email texts (subject, title, body) of every automatic or ready-made message.
            Route::get('mail-texts', [\App\Http\Controllers\Settings\MailTextController::class, 'index'])->name('mail_texts');
            Route::put('mail-texts/{key}', [\App\Http\Controllers\Settings\MailTextController::class, 'update'])->where('key', '[a-z_.]+')->name('mail_texts.update');
            Route::delete('mail-texts/{key}', [\App\Http\Controllers\Settings\MailTextController::class, 'reset'])->where('key', '[a-z_.]+')->name('mail_texts.reset');
            Route::post('mail-texts/{key}/preview', [\App\Http\Controllers\Settings\MailTextController::class, 'preview'])->where('key', '[a-z_.]+')->middleware('throttle:120,1')->name('mail_texts.preview');
            // Import from Excel / CSV at launch.
            Route::get('import', [\App\Http\Controllers\Settings\ImportController::class, 'index'])->name('import');
            Route::get('import/template/{type}', [\App\Http\Controllers\Settings\ImportController::class, 'template'])->name('import.template');
            Route::post('import', [\App\Http\Controllers\Settings\ImportController::class, 'upload'])->middleware('throttle:30,1')->name('import.upload');
            Route::post('import/run', [\App\Http\Controllers\Settings\ImportController::class, 'run'])->name('import.run');
            Route::get('company', [CompanyController::class, 'edit'])->name('company');
            Route::put('company', [CompanyController::class, 'update'])->name('company.update');
            Route::put('quote-defaults', [CompanyController::class, 'updateQuotes'])->name('quote-defaults.update');
            Route::put('contract-defaults', [CompanyController::class, 'updateContracts'])->name('contract-defaults.update');
            Route::put('invoice-defaults', [CompanyController::class, 'updateInvoices'])->name('invoice-defaults.update');
            Route::put('portal', [CompanyController::class, 'updatePortal'])->name('portal.update');
            Route::put('signatures', [CompanyController::class, 'updateSignatures'])->name('signatures.update');
            Route::put('security', [\App\Http\Controllers\TwoFactorController::class, 'settings'])->name('security.update');
            Route::get('service-categories', [ServiceCategoryController::class, 'index'])->name('service-categories');
            Route::post('service-categories', [ServiceCategoryController::class, 'store'])->name('service-categories.store');
            Route::put('service-categories/{serviceCategory}', [ServiceCategoryController::class, 'update'])->name('service-categories.update');
            Route::get('numbering', [NumberingController::class, 'index'])->name('numbering');
            Route::put('numbering/{numberSequence}', [NumberingController::class, 'update'])->name('numbering.update');
            Route::put('currencies/{currency}', [CurrencyController::class, 'update'])->name('currencies.update');
            Route::get('tasks', [TaskSettingsController::class, 'index'])->name('tasks');
            Route::put('tags/{tag}', [TaskSettingsController::class, 'updateTag'])->name('tags.update');
            Route::delete('tags/{tag}', [TaskSettingsController::class, 'destroyTag'])->name('tags.destroy');
            Route::put('status-templates/{scheme}', [TaskSettingsController::class, 'updateTemplate'])->name('status-templates.update');
            Route::put('internal-prefix', [TaskSettingsController::class, 'updatePrefix'])->name('internal-prefix');
            Route::post('task-types', [TaskTypeController::class, 'store'])->name('task-types.store');
            Route::put('task-types/{type}', [TaskTypeController::class, 'update'])->name('task-types.update');
            Route::delete('task-types/{type}', [TaskTypeController::class, 'destroy'])->name('task-types.destroy');
        });
        Route::middleware('can:settings.exchange_rates')->group(function () {
            Route::get('currencies', [CurrencyController::class, 'index'])->name('currencies');
            Route::post('currencies/rates', [CurrencyController::class, 'storeRates'])->name('currencies.rates');
        });
        Route::middleware('can:settings.storage')->group(function () {
            Route::get('storage', [StorageController::class, 'show'])->name('storage');
            Route::put('storage', [StorageController::class, 'update'])->name('storage.update');
            Route::get('storage/connect/{provider}', [StorageController::class, 'connect'])->name('storage.connect');
            Route::get('storage/callback/{provider}', [StorageController::class, 'callback'])->name('storage.callback');
            Route::post('storage/webdav', [StorageController::class, 'webdav'])->name('storage.webdav');
            Route::post('storage/test', [StorageController::class, 'test'])->name('storage.test');
            Route::post('storage/disconnect', [StorageController::class, 'disconnect'])->name('storage.disconnect');
            Route::post('storage/retry', [StorageController::class, 'retry'])->name('storage.retry');
        });
    });
});
