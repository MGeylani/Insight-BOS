<?php

namespace App\Services\Portal;

use App\Models\Attachment;
use App\Models\Client;
use App\Models\Deliverable;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Task;
use App\Models\TaskList;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Services\ActivityLogger;
use App\Services\ExchangeRates;
use App\Services\Finance\Payments;
use App\Services\Finance\Receivables;
use App\Services\Storage\Attachments;
use App\Services\Tasks\TaskLists;
use App\Services\Tasks\Tasks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * What a client sees in the portal: their projects and progress, deliverables to review, invoices and
 * balance, their requests, and the files shared with them. Everything is read for the user's own client.
 */
class Portal
{
    public static function clientOf(User $user): Client
    {
        abort_unless($user->isPortal(), 403);

        return Client::findOrFail($user->client_id);
    }

    /** Projects shown to the client (not cancelled). */
    public static function projects(Client $client): Collection
    {
        return Project::where('client_id', $client->id)->where('status', '!=', 'cancelled')
            ->with('milestones')->orderByRaw("case status when 'active' then 0 when 'planning' then 1 when 'on_hold' then 2 else 3 end")
            ->latest('id')->get();
    }

    /** @return array<string, mixed> */
    public static function projectRow(Project $p): array
    {
        return [
            ...$p->only('id', 'number', 'name', 'type', 'status'),
            'start_date' => $p->start_date?->toDateString(),
            'due_date' => $p->due_date?->toDateString(),
            'progress' => $p->progress(),
            'awaiting' => Deliverable::forClient($p->client_id)->where('project_id', $p->id)->where('status', 'sent')->count(),
        ];
    }

    public static function project(Client $client, int $id): Project
    {
        return Project::where('client_id', $client->id)->where('status', '!=', 'cancelled')->findOrFail($id);
    }

    /** @return list<array<string, mixed>> */
    public static function milestones(Project $p): array
    {
        return ProjectMilestone::withTaskCounts($p->milestones()->getQuery())->get()
            ->map(fn (ProjectMilestone $m) => [
                ...$m->only('id', 'title', 'status'),
                'due_date' => $m->due_date?->toDateString(),
                'progress' => $m->progress(),
            ])->all();
    }

    public static function deliverable(Client $client, int $id): Deliverable
    {
        return Deliverable::forClient($client->id)->findOrFail($id);
    }

    /** @return list<array<string, mixed>> */
    public static function deliverables(Client $client, ?int $projectId = null): array
    {
        return Deliverable::forClient($client->id)->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->with('project:id,name,number')
            ->orderByRaw("case status when 'sent' then 0 when 'changes' then 1 else 2 end")->latest('sent_at')->get()
            ->map(fn (Deliverable $d) => [...Deliverables::row($d, true), 'project' => $d->project?->only('id', 'name')])->all();
    }

    public static function financeShown(): bool
    {
        return (bool) Deliverables::setting('show_finance');
    }

    /** Issued invoices with what is paid and left. @return list<array<string, mixed>> */
    public static function invoices(Client $client): array
    {
        return Invoice::where('client_id', $client->id)->where('status', 'issued')->with('project:id,name')->latest('issue_date')->latest('id')->get()
            ->map(fn (Invoice $i) => [
                ...$i->only('id', 'number', 'title', 'currency'),
                'issue_date' => $i->issue_date?->toDateString(),
                'due_date' => $i->due_date?->toDateString(),
                'total' => $i->grandTotal(),
                'paid' => round($i->paidAmount(), 2),
                'balance' => $i->balance(),
                'status' => $i->displayStatus(),
                'project' => $i->project?->name,
            ])->all();
    }

    public static function invoice(Client $client, int $id): Invoice
    {
        return Invoice::where('client_id', $client->id)->where('status', 'issued')->findOrFail($id);
    }

    /** Open balance in USD, the overdue part, and unused credit. @return array<string, float> */
    public static function balance(Client $client): array
    {
        $open = Invoice::where('client_id', $client->id)->where('status', 'issued')->get()->filter(fn (Invoice $i) => $i->balance() > 0);
        $usd = fn (Invoice $i) => $i->toBase($i->balance()) ?? 0.0;

        return [
            'due' => round($open->sum($usd), 2),
            'overdue' => round($open->filter->isOverdue()->sum($usd), 2),
            'open_count' => $open->count(),
            'credit' => round((float) Payments::credits($client)->sum(fn ($c) => ExchangeRates::toBase((float) $c['unallocated'], $c['currency']) ?? 0), 2),
        ];
    }

    /** The client statement, without links into the agency's pages. @return array<string, mixed> */
    public static function statement(Client $client, string $from, string $to): array
    {
        $s = Receivables::statement($client, $from, $to);
        $s['rows'] = collect($s['rows'])->map(fn ($r) => collect($r)->except(['url', 'id'])->all())->values()->all();
        unset($s['open_invoices'], $s['credits']);

        return $s;
    }

    // ── requests ───────────────────────────────────────────────────────

    /** Where a request lands: the project's first list, else the client's general list. */
    public static function requestList(Client $client, ?Project $project): TaskList
    {
        if ($project) {
            $list = TaskList::where('project_id', $project->id)->orderBy('sort')->orderBy('id')->first();
            if ($list) {
                return $list;
            }
        }

        return TaskLists::defaultFor($client, null);
    }

    /**
     * A new request from the client: a task they own (created_by = their account), in the project's
     * or the client's list, with their files. The account manager and project manager are told.
     *
     * @param  list<UploadedFile>  $files
     */
    public static function submitRequest(User $user, array $d, array $files): Task
    {
        $client = self::clientOf($user);
        $project = ! empty($d['project_id']) ? self::project($client, (int) $d['project_id']) : null;
        $title = trim((string) ($d['title'] ?? ''));
        if ($title === '') {
            throw ValidationException::withMessages(['title' => 'اكتب عنوان الطلب.']);
        }
        $list = self::requestList($client, $project);
        $details = trim((string) ($d['details'] ?? ''));
        $task = Tasks::create($list, [
            'title' => mb_substr($title, 0, 250),
            'description' => trim($details."\n\n— طلب من بوابة العميل: {$user->name}"),
            'due_date' => $d['due_date'] ?? null,
        ], $user);
        foreach ($files as $f) {
            Attachments::store($task, $f, $user);
        }
        ActivityLogger::log('portal.request', $client, "طلب جديد من البوابة: {$task->code()} {$title}");
        $ids = array_unique(array_filter([$client->owner_id, $project?->manager_id]));
        foreach (User::whereIn('id', $ids)->where('is_active', true)->get() as $u) {
            $u->notify(new TaskNotification(['kind' => 'portal.request', 'title' => "طلب جديد من {$client->name}: {$title}",
                'body' => mb_substr($details, 0, 140), 'task_id' => $task->id, 'task_code' => $task->code(), 'url' => "/tasks/{$task->id}"]));
        }

        return $task;
    }

    /** Requests made from the portal by this client's people. @return list<array<string, mixed>> */
    public static function requests(Client $client, int $limit = 100): array
    {
        $people = User::where('client_id', $client->id)->where('is_guest', true)->pluck('id');

        return Task::with(['status:id,name,group,color', 'project:id,name'])->whereIn('created_by', $people)->where('client_id', $client->id)
            ->latest('id')->limit($limit)->get()
            ->map(fn (Task $t) => [
                'id' => $t->id, 'code' => $t->code(), 'title' => $t->title,
                'status' => $t->status?->only('name', 'group', 'color'),
                'project' => $t->project?->name,
                'created_at' => $t->created_at?->toIso8601String(),
                'due' => $t->due_at?->toDateString(),
                'done' => $t->completed_at !== null,
            ])->all();
    }

    // ── files ──────────────────────────────────────────────────────────

    /**
     * Files the client may open: files the team marked visible on the client or its projects, the versions
     * of deliverables sent to them, and what they uploaded with their requests.
     */
    public static function files(Client $client): Collection
    {
        $projects = Project::where('client_id', $client->id)->pluck('id');
        $shared = Attachment::where('client_visible', true)->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('attachable_type', 'client')->where('attachable_id', $client->id))
            ->orWhere(fn ($w) => $w->where('attachable_type', 'project')->whereIn('attachable_id', $projects)))->get();
        // Every file of the version each deliverable was last sent with.
        $sent = Deliverable::forClient($client->id)->whereNotNull('sent_version')->pluck('sent_version', 'id');
        $delivered = $sent->isEmpty() ? collect() : Attachment::where('attachable_type', 'deliverable')->whereIn('attachable_id', $sent->keys())->get()
            ->filter(fn (Attachment $a) => (int) $a->version === (int) $sent[$a->attachable_id])->values();
        $people = User::where('client_id', $client->id)->where('is_guest', true)->pluck('id');
        $own = Attachment::where('attachable_type', 'task')->whereIn('uploaded_by', $people)
            ->whereIn('attachable_id', Task::where('client_id', $client->id)->select('id'))->get();

        return $shared->concat($delivered)->concat($own)->unique('id')->sortByDesc('id')->values();
    }

    public static function canOpen(Client $client, Attachment $a): bool
    {
        return self::files($client)->contains('id', $a->id)
            || ($a->attachable_type === 'deliverable' && ($d = Deliverable::forClient($client->id)->find($a->attachable_id))
                && Deliverables::versions($d, true)->contains('id', $a->id));
    }

    /** @return list<array<string, mixed>> */
    public static function fileRows(Client $client): array
    {
        $files = self::files($client);
        $projects = Project::whereIn('id', $files->where('attachable_type', 'project')->pluck('attachable_id'))->pluck('name', 'id');
        $deliverables = Deliverable::whereIn('id', $files->where('attachable_type', 'deliverable')->pluck('attachable_id'))->get()->keyBy('id');
        $tasks = Task::whereIn('id', $files->where('attachable_type', 'task')->pluck('attachable_id'))->get()->keyBy('id');

        return $files->map(fn (Attachment $a) => [
            ...$a->only('id', 'name', 'size', 'mime', 'version'),
            'created_at' => $a->created_at?->toIso8601String(),
            'group' => match ($a->attachable_type) {
                'deliverable' => 'deliverables',
                'task' => 'mine',
                default => 'shared',
            },
            'source' => match ($a->attachable_type) {
                'project' => $projects[$a->attachable_id] ?? null,
                'deliverable' => $deliverables->get($a->attachable_id)?->title,
                'task' => $tasks->get($a->attachable_id)?->title,
                default => null,
            },
        ])->all();
    }
}
