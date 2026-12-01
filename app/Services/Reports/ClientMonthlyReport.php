<?php

namespace App\Services\Reports;

use App\Models\Client;
use App\Models\Deliverable;
use App\Models\Invoice;
use App\Models\OutboxMail;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Task;
use App\Models\User;
use App\Services\Mail\ClientMail;
use App\Services\Mail\MailSettings;
use App\Services\Mail\MailTexts;
use App\Services\Mail\Outbox;
use App\Services\Pdf\PdfRenderer;
use App\Services\Portal\Portal;
use App\Services\Sales\QuotePdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The client's monthly report, in the company's identity: what was done for them in a month — projects and their
 * progress, milestones reached, deliverables sent and approved, tasks finished — what waits for them, what comes
 * next, and (when the portal shows finance) invoices, payments and the balance. Only what the client may see:
 * no internal tasks, hours or costs. In the portal for every finished month, and emailed on the 1st when switched on.
 */
class ClientMonthlyReport
{
    public const KIND = 'client.monthly_report';

    /** Months shown in the portal. */
    public const MONTHS = 12;

    /** «2026-11» → «تشرين الثاني 2026». */
    public static function monthLabel(string $month): string
    {
        $names = [1 => 'كانون الثاني', 'شباط', 'آذار', 'نيسان', 'أيار', 'حزيران', 'تموز', 'آب', 'أيلول', 'تشرين الأول', 'تشرين الثاني', 'كانون الأول'];
        $d = Carbon::createFromFormat('!Y-m', $month);

        return $names[$d->month].' '.$d->year;
    }

    public static function validMonth(string $month): bool
    {
        return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) && $month < today()->format('Y-m');
    }

    /** Projects that were running during the month (not cancelled). */
    public static function projects(Client $client, Carbon $start, Carbon $end): Collection
    {
        return Project::where('client_id', $client->id)->where('status', '!=', 'cancelled')
            ->where('created_at', '<=', $end)
            ->where(fn ($q) => $q->whereIn('status', Project::OPEN_STATUSES)->orWhere('completed_at', '>=', $start))
            ->orderBy('name')->get();
    }

    /** Finished months the portal lists, newest first (from the client's first project). @return list<array{month: string, label: string}> */
    public static function months(Client $client): array
    {
        $first = Project::where('client_id', $client->id)->min('created_at');
        if (! $first) {
            return [];
        }
        $out = [];
        $m = today()->startOfMonth()->subMonth();
        $stop = Carbon::parse($first)->startOfMonth();
        while ($m->gte($stop) && count($out) < self::MONTHS) {
            $out[] = ['month' => $m->format('Y-m'), 'label' => self::monthLabel($m->format('Y-m'))];
            $m->subMonth();
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function data(Client $client, string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $in = fn ($q, string $col) => $q->whereBetween($col, [$start, $end]);
        $statuses = config('projects.statuses');
        $projects = self::projects($client, $start, $end);
        $ids = $projects->pluck('id');

        $doneTasks = Task::query()->where('tasks.client_id', $client->id)->where('tasks.is_internal', false)->whereBetween('tasks.completed_at', [$start, $end])
            ->get(['tasks.id', 'tasks.project_id']);
        $milestones = ProjectMilestone::whereIn('project_id', $ids)->get();
        $deliverables = Deliverable::forClient($client->id)->with('project:id,name')->get();
        $approved = $deliverables->filter(fn ($d) => $d->status === 'approved' && $d->approved_at?->between($start, $end))->sortBy('approved_at');
        $sent = $deliverables->filter(fn ($d) => $d->sent_at?->between($start, $end));
        $waiting = $deliverables->where('status', 'sent')->sortBy('sent_at');
        $requests = Task::where('client_id', $client->id)->whereIn('created_by', User::where('client_id', $client->id)->where('is_guest', true)->select('id'))
            ->whereBetween('created_at', [$start, $end])->count();

        $rows = $projects->map(fn (Project $p) => [
            'name' => $p->name,
            'status' => $statuses[$p->status] ?? $p->status,
            'progress' => $p->progress(),
            'due' => $p->due_date?->toDateString(),
            'tasks_done' => $doneTasks->where('project_id', $p->id)->count(),
            'milestones_done' => $milestones->where('project_id', $p->id)->filter(fn ($m) => $m->status === 'done' && $m->done_at?->between($start, $end))->pluck('title')->values()->all(),
            'approved' => $approved->where('project_id', $p->id)->count(),
        ])->values()->all();

        $next = $milestones->filter(fn ($m) => $m->status !== 'done' && $m->due_date && $m->due_date->gt($end) && $m->due_date->lte($end->copy()->addDays(45)))
            ->sortBy('due_date')->take(8)->map(fn ($m) => ['title' => $m->title, 'project' => $projects->firstWhere('id', $m->project_id)?->name, 'due' => $m->due_date->toDateString()])->values()->all();

        $finance = null;
        if (Portal::financeShown()) {
            $invoices = Invoice::where('client_id', $client->id)->where('status', 'issued')->whereBetween('issue_date', [$start->toDateString(), $end->toDateString()])->orderBy('issue_date')->get();
            $payments = Payment::where('client_id', $client->id)->where('kind', 'receipt')->where('status', 'posted')->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get();
            $finance = [
                'invoices' => $invoices->map(fn (Invoice $i) => ['number' => $i->number, 'title' => $i->title, 'date' => $i->issue_date?->toDateString(),
                    'total' => $i->grandTotal(), 'currency' => $i->currency, 'status' => config('finance.invoice_statuses')[$i->displayStatus()] ?? $i->displayStatus()])->all(),
                'invoiced_usd' => round($invoices->sum(fn (Invoice $i) => $i->totalInBase() ?? 0), 2),
                'paid_usd' => round($payments->sum(fn (Payment $p) => (float) $p->amount / max((float) $p->fx_rate, 0.000001)), 2),
                'balance' => Portal::balance($client),
            ];
        }

        return [
            'client' => $client->name,
            'month' => $month,
            'label' => self::monthLabel($month),
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'totals' => [
                'projects' => count($rows),
                'tasks_done' => $doneTasks->count(),
                'sent' => $sent->count(),
                'approved' => $approved->count(),
                'milestones' => array_sum(array_map(fn ($r) => count($r['milestones_done']), $rows)),
                'requests' => $requests,
            ],
            'projects' => $rows,
            'approved' => $approved->map(fn ($d) => ['title' => $d->title, 'project' => $d->project?->name, 'date' => $d->approved_at->toDateString()])->values()->all(),
            'waiting' => $waiting->map(fn ($d) => ['title' => $d->title, 'project' => $d->project?->name, 'date' => $d->sent_at->toDateString()])->values()->all(),
            'next' => $next,
            'finance' => $finance,
        ];
    }

    /** Anything to report? (a project running that month) */
    public static function hasActivity(array $d): bool
    {
        return $d['totals']['projects'] > 0;
    }

    public static function filename(Client $client, string $month): string
    {
        return 'التقرير-الشهري-'.preg_replace('/[\\\\\/:*?"<>|\s]+/u', '-', $client->name)."-$month.pdf";
    }

    public static function pdf(Client $client, string $month): string
    {
        $co = QuotePdf::company();
        $html = view('pdf.client-monthly', ['d' => self::data($client, $month) + [
            'logo' => resource_path('pdf/logo.png'),
            'company' => $co['name'] ?: 'Insight Media',
            'generated' => now()->format('Y-m-d'),
        ]])->render();

        return (new PdfRenderer)->render($html, [
            'title' => 'التقرير الشهري — '.$client->name.' — '.self::monthLabel($month),
            'author' => $co['name'],
            'footer' => PdfRenderer::footer(implode(' · ', array_filter([$co['name'], $co['website'], $co['email'], $co['phone']]))),
        ]);
    }

    // ---------------------------------------------------------------- email

    /** Switched on in «البريد الصادر ← تذكير العملاء» (off by default: it goes to clients). */
    public static function enabled(): bool
    {
        return MailSettings::clientReminders()['monthly_report'] && MailSettings::automation()['enabled'];
    }

    /**
     * On the 1st: last month's report to each client that had a project running, with the PDF, to their portal accounts
     * (or, without one, the client's first contact). Once per client per month; not to clients who stopped automatic email.
     *
     * @return int emails queued
     */
    public static function sendAll(?string $month = null, bool $force = false): int
    {
        if (! $force && (! self::enabled() || today()->day !== 1)) {
            return 0;
        }
        $month ??= today()->subMonthNoOverflow()->format('Y-m');
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $n = 0;
        $clients = Client::where('mail_opt_out', false)->whereIn('id', Project::where('status', '!=', 'cancelled')->where('created_at', '<=', $start->copy()->endOfMonth())->select('client_id'))->get();
        foreach ($clients as $client) {
            $done = OutboxMail::where('kind', self::KIND)->where('subject_type', $client->getMorphClass())->where('subject_id', $client->id)
                ->where('created_at', '>=', today()->startOfMonth())->exists();
            if ($done && ! $force) {
                continue;
            }
            $n += self::sendTo($client, $month);
        }

        return $n;
    }

    /** Queue the report to one client. @return int emails queued */
    public static function sendTo(Client $client, string $month): int
    {
        $d = self::data($client, $month);
        if (! self::hasActivity($d)) {
            return 0;
        }
        $accounts = User::where('client_id', $client->id)->where('is_guest', true)->where('is_active', true)->whereNotNull('email')->get();
        $to = $accounts->isNotEmpty()
            ? $accounts->map(fn (User $u) => ['email' => $u->email, 'name' => $u->name, 'user' => $u])->all()
            : array_slice(ClientMail::recipients($client), 0, 1);
        if (! $to) {
            return 0;
        }
        $pdf = self::pdf($client, $month);
        $t = $d['totals'];
        $n = 0;
        foreach ($to as $r) {
            [$subject, $m] = MailTexts::mail('client.monthly_report', ['الاسم' => $r['name'], 'العميل' => $client->name, 'الشهر' => $d['label']], [
                'items' => array_values(array_filter([
                    ['title' => 'المشاريع', 'meta' => $t['projects'].' مشروع خلال الشهر'],
                    $t['approved'] || $t['sent'] ? ['title' => 'التسليمات', 'meta' => "أُرسل {$t['sent']} · اعتُمد {$t['approved']}"] : null,
                    $t['milestones'] ? ['title' => 'مراحل أُنجزت', 'meta' => (string) $t['milestones']] : null,
                    $d['waiting'] ? ['title' => 'بانتظار مراجعتكم', 'meta' => count($d['waiting']).' تسليم'] : null,
                ])),
                'button' => isset($r['user']) ? ['label' => 'التقارير في بوابة العملاء', 'url' => url('/portal/reports')] : null,
                'after' => ['التقرير مرفق بصيغة PDF.'],
                'signature' => MailTexts::company(),
            ]);
            $opts = ['name' => $r['name'], 'record' => $client, 'kind' => self::KIND, 'unsubscribe' => ClientMail::unsubscribeUrl($client),
                'attachments' => [['name' => self::filename($client, $month), 'content' => $pdf, 'mime' => 'application/pdf']]];
            $mail = isset($r['user']) ? Outbox::toUser($r['user'], $subject, $m, self::KIND, $opts) : Outbox::queue($r['email'], $subject, $m, $opts);
            $mail && $n++;
        }

        return $n;
    }
}
