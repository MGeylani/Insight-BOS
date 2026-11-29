<?php

namespace App\Services\Portal;

use App\Models\Attachment;
use App\Models\Contract;
use App\Models\ContractSchedule;
use App\Models\Deliverable;
use App\Models\DeliverableReview;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProofComment;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Services\ActivityLogger;
use App\Services\Finance\Invoices;
use App\Services\Storage\Attachments;
use App\Services\Tasks\Automations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only place that changes deliverables.
 *
 * draft → (send) sent → client approves → approved
 *                     → client asks for changes → changes (+1 revision round) → new version → send again …
 *
 * The client reviews the version that was sent last (and the earlier ones), comments on it (pinned to a point
 * of an image or a moment of a video, like task proofing) and decides. Rounds beyond what the contract allows
 * warn the project manager. Approval of a deliverable tied to a contract payment makes a draft invoice.
 */
class Deliverables
{
    public static function create(Project $project, array $d, User $by): Deliverable
    {
        $d = self::clean($project, $d);
        $d['revisions_allowed'] = array_key_exists('revisions_allowed', $d) && $d['revisions_allowed'] !== null
            ? $d['revisions_allowed'] : self::contractRounds($project);
        $del = Deliverable::create([...$d, 'project_id' => $project->id, 'client_id' => $project->client_id, 'created_by' => $by->id]);
        ActivityLogger::log('projects.deliverable_created', $project, "تسليم جديد: {$del->title}");

        return $del;
    }

    public static function update(Deliverable $del, array $d): Deliverable
    {
        self::assertOpen($del);
        $del->fill(self::clean($del->project, $d))->save();
        ActivityLogger::log('projects.deliverable_updated', $del->project, "تعديل التسليم: {$del->title}");

        return $del;
    }

    /** Drafts never sent are archived; anything the client has seen is cancelled (kept in its history). */
    public static function remove(Deliverable $del): void
    {
        if ($del->sent_at === null) {
            $del->delete();
            ActivityLogger::log('projects.deliverable_deleted', $del->project, "حذف التسليم: {$del->title}");

            return;
        }
        if ($del->status === 'approved') {
            throw ValidationException::withMessages(['status' => 'لا يُلغى تسليم اعتمده العميل.']);
        }
        $del->forceFill(['status' => 'cancelled', 'link_hash' => null, 'link_expires_at' => null])->save();
        ActivityLogger::log('projects.deliverable_cancelled', $del->project, "إلغاء التسليم: {$del->title}");
    }

    /** Upload the first file or a new version (on top of the latest). */
    public static function addFile(Deliverable $del, UploadedFile $file, User $by): Attachment
    {
        self::assertOpen($del);
        $latest = self::latest($del);
        $a = Attachments::store($del, $file, $by);
        if ($latest) {
            $a->forceFill(['previous_id' => $latest->id, 'version' => $latest->version + 1])->save();
        }
        ActivityLogger::log('projects.deliverable_version', $del->project, "«{$del->title}»: نسخة ن{$a->version} ({$a->name})");

        return $a;
    }

    public static function latest(Deliverable $del): ?Attachment
    {
        return $del->files()->orderByDesc('version')->orderByDesc('id')->first();
    }

    /** Versions the viewer may see: all for the team, up to the version last sent for the client. */
    public static function versions(Deliverable $del, bool $client): Collection
    {
        $sent = $client ? Attachment::find($del->sent_attachment_id) : null;

        return $del->files()->orderBy('version')->orderBy('id')->get()
            ->when($client, fn ($c) => $c->filter(fn (Attachment $a) => $sent && $a->version <= $sent->version))->values();
    }

    /** Put the latest version in front of the client. */
    public static function send(Deliverable $del, User $by): Deliverable
    {
        self::assertOpen($del);
        $latest = self::latest($del);
        if (! $latest) {
            throw ValidationException::withMessages(['file' => 'ارفع ملف التسليم قبل إرساله للعميل.']);
        }
        if ($latest->status === 'failed' && ! $latest->temp_path) {
            throw ValidationException::withMessages(['file' => 'تعذّر رفع آخر نسخة إلى خدمة التخزين. أعد المحاولة أولاً.']);
        }
        if ($del->status === 'sent' && (int) $del->sent_attachment_id === $latest->id) {
            throw ValidationException::withMessages(['status' => 'هذه النسخة عند العميل بالفعل.']);
        }
        $del->forceFill(['status' => 'sent', 'sent_attachment_id' => $latest->id, 'sent_at' => now(), 'sent_by' => $by->id])->save();
        ActivityLogger::log('projects.deliverable_sent', $del->project, "إرسال «{$del->title}» للعميل (ن{$latest->version})");

        return $del;
    }

    /** A temporary review link (for people without a portal account). Returns the URL; the token is stored hashed. */
    public static function makeLink(Deliverable $del, User $by, ?int $days = null): string
    {
        if ($del->status !== 'sent') {
            throw ValidationException::withMessages(['status' => 'أرسل التسليم للعميل أولاً.']);
        }
        $days = max(1, min(90, $days ?? (int) self::setting('link_days')));
        $token = Str::random(40);
        $del->forceFill(['link_hash' => hash('sha256', $token), 'link_expires_at' => now()->addDays($days)])->save();
        ActivityLogger::log('projects.deliverable_link', $del->project, "رابط مراجعة لـ «{$del->title}» صالح $days يوماً", ['by' => $by->id]);

        return url("/review/$token");
    }

    public static function revokeLink(Deliverable $del): void
    {
        $del->forceFill(['link_hash' => null, 'link_expires_at' => null])->save();
    }

    public static function byToken(string $token): ?Deliverable
    {
        $del = strlen($token) === 40 ? Deliverable::where('link_hash', hash('sha256', $token))->first() : null;

        return $del && $del->status !== 'cancelled' && $del->link_expires_at?->isFuture() ? $del : null;
    }

    /**
     * The client's decision on the version in front of them.
     *
     * @param  'approved'|'changes'  $decision
     */
    public static function decide(Deliverable $del, string $decision, ?string $note, ?User $user, ?string $name, string $via): DeliverableReview
    {
        if ($del->status !== 'sent') {
            throw ValidationException::withMessages(['decision' => 'لا يوجد ما ينتظر قرارك في هذا التسليم.']);
        }
        if (! in_array($decision, ['approved', 'changes'], true)) {
            throw ValidationException::withMessages(['decision' => 'القرار غير معروف.']);
        }
        $note = trim((string) $note);
        if ($decision === 'changes' && $note === '') {
            throw ValidationException::withMessages(['note' => 'اكتب التعديلات المطلوبة.']);
        }
        $name = $user?->name ?? trim((string) $name);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'اكتب اسمك.']);
        }

        $review = DB::transaction(function () use ($del, $decision, $note, $user, $name, $via) {
            $review = DeliverableReview::create([
                'deliverable_id' => $del->id, 'attachment_id' => $del->sent_attachment_id, 'decision' => $decision,
                'note' => $note !== '' ? mb_substr($note, 0, 4000) : null, 'user_id' => $user?->id, 'author_name' => $user ? null : mb_substr($name, 0, 120), 'via' => $via,
            ]);
            if ($decision === 'approved') {
                $del->forceFill(['status' => 'approved', 'approved_at' => now(), 'approved_by_name' => mb_substr($name, 0, 120), 'link_hash' => null, 'link_expires_at' => null])->save();
            } else {
                $del->forceFill(['status' => 'changes', 'revision_count' => $del->revision_count + 1])->save();
            }

            return $review;
        });

        $label = $decision === 'approved' ? 'اعتمد' : 'طلب تعديلات على';
        ActivityLogger::log('projects.deliverable_'.$decision, $del->project, "{$name} {$label} «{$del->title}»".($note !== '' ? ': '.mb_substr($note, 0, 120) : ''));
        self::notifyTeam($del, 'portal.decision', "{$name} {$label} «{$del->title}»", $note !== '' ? mb_substr($note, 0, 140) : null);

        if ($decision === 'changes' && $del->overRevisions()) {
            $pm = array_filter([$del->project?->manager_id]);
            self::notify($del, $pm ?: self::team($del), 'portal.revisions',
                "تجاوز «{$del->title}» جولات التعديل المتفق عليها ({$del->revision_count} من {$del->revisions_allowed})",
                'يمكن فوترة الجولات الإضافية من صفحة التسليم.');
        }
        if ($decision === 'approved') {
            self::invoiceOnApproval($del);
        }
        if ($del->task_id && ($task = Task::find($del->task_id))) {
            Automations::fire('client_decision', $task, ['decision' => $decision, 'deliverable_id' => $del->id]);
        }

        return $review;
    }

    /** Approval of a deliverable tied to a pending contract payment → a draft invoice for that payment. */
    public static function invoiceOnApproval(Deliverable $del): ?Invoice
    {
        if (! self::setting('invoice_on_approval') || ! $del->contract_schedule_id) {
            return null;
        }
        $s = ContractSchedule::with('contract')->find($del->contract_schedule_id);
        if (! $s || ! $s->contract || ! Invoices::schedulePending($s)) {
            return null;
        }
        $form = Invoices::fromSchedules($s->contract, [$s->id]);
        $ownerId = $s->contract->owner_id ?? $s->contract->created_by;
        $invoice = Invoices::saveDraft(new Invoice(['created_by' => $ownerId]), [
            ...collect($form)->except('items')->all(), 'owner_id' => $ownerId, 'project_id' => $del->project_id,
        ], $form['items']);
        $del->forceFill(['invoice_id' => $invoice->id])->save();
        ActivityLogger::log('finance.invoice_created', $invoice, "مسودة فاتورة بعد اعتماد العميل «{$del->title}»");
        self::notify($del, array_filter([$ownerId, $del->project?->manager_id]), 'finance.invoice_draft',
            'مسودة فاتورة جاهزة بعد اعتماد العميل', "{$del->client?->name} — {$s->title}", "/finance/invoices/{$invoice->id}", false);

        return $invoice;
    }

    /** Comment on a version, from the team, the client's account or a review link (name only). */
    public static function comment(Deliverable $del, Attachment $file, array $data, ?User $user, ?string $name, bool $fromClient): ProofComment
    {
        self::assertFileOf($del, $file, $fromClient);
        if ($fromClient && $del->status === 'cancelled') {
            abort(404);
        }
        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'اكتب التعليق.']);
        }
        $name = $user?->name ?? trim((string) $name);
        if (! $user && $name === '') {
            throw ValidationException::withMessages(['name' => 'اكتب اسمك.']);
        }
        $parent = ! empty($data['parent_id']) ? ProofComment::where('attachment_id', $file->id)->whereNull('parent_id')->find($data['parent_id']) : null;
        if (! empty($data['parent_id']) && ! $parent) {
            throw ValidationException::withMessages(['parent_id' => 'التعليق الأصلي غير موجود.']);
        }
        $pin = fn ($v) => $v === null || $v === '' || $parent ? null : max(0, min(100, round((float) $v, 3)));
        $c = ProofComment::create([
            'attachment_id' => $file->id, 'task_id' => null, 'deliverable_id' => $del->id, 'parent_id' => $parent?->id,
            'user_id' => $user?->id, 'author_name' => $user ? null : mb_substr($name, 0, 120),
            'body' => mb_substr($body, 0, 4000),
            'x' => $pin($data['x'] ?? null), 'y' => $pin($data['y'] ?? null),
            'at_seconds' => $parent || ! is_numeric($data['at_seconds'] ?? null) ? null : max(0, round((float) $data['at_seconds'], 2)),
        ]);
        if ($fromClient) {
            self::notifyTeam($del, 'portal.comment', "{$name} علّق على «{$del->title}» (ن{$file->version})", mb_substr($body, 0, 140), $file->id, $c->id);
        }

        return $c;
    }

    // ── payloads ───────────────────────────────────────────────────────

    /** The review board (file, versions, comments) for one version. @param 'staff'|'client'|'link' $as */
    public static function board(Deliverable $del, Attachment $file, string $as, ?User $user): array
    {
        $client = $as !== 'staff';
        self::assertFileOf($del, $file, $client);
        $versions = self::versions($del, $client);
        $counts = ProofComment::whereIn('attachment_id', $versions->pluck('id'))->whereNull('parent_id')->whereNull('resolved_at')
            ->selectRaw('attachment_id, count(*) as n')->groupBy('attachment_id')->pluck('n', 'attachment_id');
        $comments = ProofComment::with(['user:id,name', 'replies.user:id,name'])->where('attachment_id', $file->id)->whereNull('parent_id')->orderBy('id')->get();
        $row = fn (ProofComment $c) => [
            ...$c->only('id', 'body', 'x', 'y', 'at_seconds'),
            'author' => $c->authorName(), 'created_at' => $c->created_at?->toIso8601String(),
            'resolved' => $c->resolved_at !== null,
            'can_edit' => $user !== null && (int) $c->user_id === $user->id,
        ];
        $open = in_array($del->status, ['draft', 'sent', 'changes'], true);

        return [
            'file' => [...$file->only('id', 'name', 'mime', 'version', 'status'), 'kind' => self::kind($file)],
            'versions' => $versions->map(fn (Attachment $v) => [...$v->only('id', 'version', 'name'), 'open' => (int) ($counts[$v->id] ?? 0),
                'created_at' => $v->created_at?->toIso8601String(), 'sent' => (int) $del->sent_attachment_id === $v->id])->values(),
            'comments' => $comments->map(fn (ProofComment $c) => [...$row($c), 'replies' => $c->replies->map($row)->values()])->values(),
            'can' => [
                'comment' => $open || $del->status === 'approved',
                'resolve' => $as === 'staff',
            ],
        ];
    }

    /** Summary row for lists. @return array<string, mixed> */
    public static function row(Deliverable $del, bool $client = false): array
    {
        $file = $client ? Attachment::find($del->sent_attachment_id) : self::latest($del);

        return [
            ...$del->only('id', 'title', 'status', 'revision_count', 'revisions_allowed', 'project_id'),
            'description' => $del->description,
            'due_date' => $del->due_date?->toDateString(),
            'sent_at' => $del->sent_at?->toIso8601String(),
            'approved_at' => $del->approved_at?->toIso8601String(),
            'approved_by' => $del->approved_by_name,
            'over' => $del->overRevisions(),
            'overdue' => ! $client && $del->isOverdue(),
            'file' => $file ? [...$file->only('id', 'name', 'version', 'mime'), 'kind' => self::kind($file)] : null,
        ];
    }

    /** image | video | pdf | other */
    public static function kind(Attachment $a): string
    {
        return match (true) {
            str_starts_with((string) $a->mime, 'image/') => 'image',
            str_starts_with((string) $a->mime, 'video/') => 'video',
            $a->mime === 'application/pdf' => 'pdf',
            default => 'other',
        };
    }

    public static function setting(string $key): mixed
    {
        return Setting::get("portal.$key", config("portal.$key"));
    }

    // ── internals ──────────────────────────────────────────────────────

    private static function clean(Project $project, array $d): array
    {
        $out = [];
        foreach (['title', 'description', 'due_date', 'revisions_allowed'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $d[$k] === '' ? null : $d[$k];
            }
        }
        if (array_key_exists('title', $out) && trim((string) $out['title']) === '') {
            throw ValidationException::withMessages(['title' => 'اكتب عنوان التسليم.']);
        }
        if (array_key_exists('task_id', $d)) {
            $out['task_id'] = null;
            if (! empty($d['task_id'])) {
                $out['task_id'] = Task::where('project_id', $project->id)->whereKey($d['task_id'])->value('id')
                    ?? throw ValidationException::withMessages(['task_id' => 'اختر مهمة من مهام هذا المشروع.']);
            }
        }
        if (array_key_exists('contract_schedule_id', $d)) {
            $out['contract_schedule_id'] = null;
            if (! empty($d['contract_schedule_id'])) {
                $s = ContractSchedule::whereIn('contract_id', self::contractIds($project))->where('kind', 'payment')->find($d['contract_schedule_id']);
                $out['contract_schedule_id'] = $s?->id ?? throw ValidationException::withMessages(['contract_schedule_id' => 'اختر دفعة من عقد هذا المشروع.']);
            }
        }

        return $out;
    }

    /** Contracts of the project: the one it was made from, and any linked back to it. @return list<int> */
    public static function contractIds(Project $project): array
    {
        return Contract::where('project_id', $project->id)->pluck('id')
            ->push($project->contract_id)->filter()->unique()->values()->all();
    }

    private static function contractRounds(Project $project): ?int
    {
        $ids = self::contractIds($project);

        // No contract, or a contract that does not say: the agency's default number of rounds.
        return ($ids ? Contract::whereIn('id', $ids)->whereNotNull('revision_rounds')->orderByDesc('id')->value('revision_rounds') : null)
            ?? config('portal.default_revision_rounds');
    }

    private static function assertOpen(Deliverable $del): void
    {
        if (in_array($del->status, ['approved', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => $del->status === 'approved' ? 'اعتمد العميل هذا التسليم؛ أنشئ تسليماً جديداً لأي عمل إضافي.' : 'هذا التسليم ملغى.']);
        }
    }

    private static function assertFileOf(Deliverable $del, Attachment $file, bool $client): void
    {
        abort_unless($file->attachable_type === 'deliverable' && (int) $file->attachable_id === $del->id, 404);
        if ($client) {
            abort_unless(self::versions($del, true)->contains('id', $file->id), 404);
        }
    }

    /** The team around a deliverable: project manager, its creator, whoever sent it, the task's assignees. @return list<int> */
    private static function team(Deliverable $del): array
    {
        $ids = [$del->project?->manager_id, $del->created_by, $del->sent_by];
        if ($del->task_id) {
            $ids = array_merge($ids, DB::table('task_assignees')->where('task_id', $del->task_id)->pluck('user_id')->all());
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    private static function notifyTeam(Deliverable $del, string $kind, string $title, ?string $body, ?int $fileId = null, ?int $commentId = null): void
    {
        $url = "/projects/{$del->project_id}/deliverables/{$del->id}".($fileId ? "?file=$fileId" : '').($commentId ? "#c$commentId" : '');
        self::notify($del, self::team($del), $kind, $title, $body, $url);
    }

    /** @param list<int> $ids */
    private static function notify(Deliverable $del, array $ids, string $kind, string $title, ?string $body, ?string $url = null, bool $checkProject = true): void
    {
        $url ??= "/projects/{$del->project_id}/deliverables/{$del->id}";
        foreach (User::whereIn('id', array_unique($ids))->where('is_active', true)->where('is_guest', false)->get() as $u) {
            if (! $checkProject || $del->isVisibleTo($u)) {
                $u->notify(new TaskNotification(array_filter(['kind' => $kind, 'title' => $title, 'body' => $body, 'url' => $url], fn ($v) => $v !== null)));
            }
        }
    }
}
