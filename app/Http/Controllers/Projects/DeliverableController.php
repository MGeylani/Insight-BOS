<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\ContractSchedule;
use App\Models\Deliverable;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProofComment;
use App\Models\Task;
use App\Models\User;
use App\Services\Finance\Invoices;
use App\Services\Portal\Deliverables;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Deliverables of a project, from the team's side: prepare, upload versions, send to the client, follow the review. */
class DeliverableController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeRecord($project, 'projects.edit');
        $d = Deliverables::create($project, $this->validated($request), $request->user());
        if ($files = array_values((array) $request->file('files', []))) {
            Deliverables::addFiles($d, $files, $request->user());
        }

        return redirect("/projects/{$project->id}/deliverables/{$d->id}")->with('success', 'أُضيف التسليم.');
    }

    public function update(Request $request, Project $project, Deliverable $deliverable): RedirectResponse
    {
        $this->child($project, $deliverable, 'projects.edit');
        Deliverables::update($deliverable, $this->validated($request));

        return back()->with('success', 'تم حفظ التسليم.');
    }

    public function destroy(Project $project, Deliverable $deliverable): RedirectResponse
    {
        $this->child($project, $deliverable, 'projects.edit');
        Deliverables::remove($deliverable);

        return redirect("/projects/{$project->id}#deliverables")->with('success', $deliverable->trashed() ? 'حُذف التسليم.' : 'أُلغي التسليم.');
    }

    public function upload(Request $request, Project $project, Deliverable $deliverable): RedirectResponse
    {
        $this->child($project, $deliverable, 'projects.edit');
        $request->validate(['file' => ['required_without:files', 'file'], 'files' => ['required_without:file', 'array', 'max:30'], 'files.*' => ['file'], 'new_version' => ['boolean']]);
        $files = array_values(array_filter([...(array) $request->file('files', []), $request->file('file')]));
        $added = Deliverables::addFiles($deliverable, $files, $request->user(), $request->boolean('new_version'));
        $a = $added[0];

        return redirect("/projects/{$project->id}/deliverables/{$deliverable->id}?file={$a->id}")
            ->with('success', count($added) > 1 ? 'رُفع '.count($added)." ملف في النسخة ن{$a->version}." : "رُفع الملف في النسخة ن{$a->version}.");
    }

    /** Take a wrongly uploaded file out of a version not sent yet. */
    public function removeFile(Project $project, Deliverable $deliverable, Attachment $attachment): RedirectResponse
    {
        $this->child($project, $deliverable, 'projects.edit');
        Deliverables::removeFile($deliverable, $attachment);

        return redirect("/projects/{$project->id}/deliverables/{$deliverable->id}")->with('success', 'حُذف الملف من النسخة.');
    }

    public function send(Request $request, Project $project, Deliverable $deliverable): RedirectResponse
    {
        $this->child($project, $deliverable, 'projects.edit');
        Deliverables::send($deliverable, $request->user());
        $link = $request->boolean('link') ? Deliverables::makeLink($deliverable, $request->user()) : null;

        return back()->with('success', 'أُرسل التسليم للعميل، ويظهر في بوابته.')->with('link', $link);
    }

    /** An approved deliverable goes back for another round (project manager, while rounds remain). */
    public function reopen(Request $request, Project $project, Deliverable $deliverable): RedirectResponse
    {
        abort_unless((int) $deliverable->project_id === $project->id, 404);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:4000']]);
        Deliverables::reopen($deliverable, $request->user(), $data['note'] ?? null);

        return back()->with('success', 'أُعيد فتح التسليم. ارفع النسخة الجديدة ثم أرسلها للعميل.');
    }

    public function link(Request $request, Project $project, Deliverable $deliverable): RedirectResponse
    {
        $this->child($project, $deliverable, 'projects.edit');
        $data = $request->validate(['days' => ['nullable', 'integer', 'between:1,90']]);

        return back()->with('success', 'رابط المراجعة جاهز؛ انسخه وأرسله للعميل. الرابط السابق (إن وُجد) لم يعد يعمل.')
            ->with('link', Deliverables::makeLink($deliverable, $request->user(), $data['days'] ?? null));
    }

    public function revokeLink(Project $project, Deliverable $deliverable): RedirectResponse
    {
        $this->child($project, $deliverable, 'projects.edit');
        Deliverables::revokeLink($deliverable);

        return back()->with('success', 'أُلغي رابط المراجعة.');
    }

    public function show(Request $request, Project $project, Deliverable $deliverable): Response
    {
        $this->child($project, $deliverable, 'projects.view');
        $user = $request->user();
        $file = $request->integer('file') ? $deliverable->files()->findOrFail($request->integer('file')) : Deliverables::latest($deliverable);
        $invoice = $deliverable->invoice_id ? Invoice::find($deliverable->invoice_id) : null;
        $schedule = $deliverable->contract_schedule_id ? ContractSchedule::find($deliverable->contract_schedule_id) : null;

        return Inertia::render('projects/Deliverable', [
            'project' => [...$project->only('id', 'name', 'number', 'client_id'), 'client' => $project->client?->name],
            'deliverable' => [
                ...Deliverables::row($deliverable),
                'task' => $deliverable->task ? ['id' => $deliverable->task->id, 'code' => $deliverable->task->code(), 'title' => $deliverable->task->title] : null,
                'task_id' => $deliverable->task_id,
                'contract_schedule_id' => $deliverable->contract_schedule_id,
                'schedule' => $schedule ? ['title' => $schedule->title, 'amount' => (float) $schedule->amount, 'pending' => Invoices::schedulePending($schedule)] : null,
                'invoice' => $invoice ? $invoice->only('id', 'number', 'status') : null,
                'link_expires_at' => $deliverable->link_hash ? $deliverable->link_expires_at?->toIso8601String() : null,
                'sent_attachment_id' => $deliverable->sent_attachment_id,
                'creator' => $deliverable->creator?->name,
            ],
            'board' => $file ? Deliverables::board($deliverable, $file, 'staff', $user) : null,
            'reviews' => $deliverable->reviews()->with('user:id,name')->get()->map(fn ($r) => [
                ...$r->only('id', 'decision', 'note', 'via'), 'author' => $r->authorName(), 'created_at' => $r->created_at?->toIso8601String(),
                'version' => $r->attachment_id ? Attachment::withTrashed()->whereKey($r->attachment_id)->value('version') : null,
            ]),
            'portalUsers' => User::where('client_id', $project->client_id)->where('is_guest', true)->where('is_active', true)->count(),
            'can' => ['edit' => $project->isVisibleTo($user, 'projects.edit') && $user->hasPermission('projects.edit'), 'invoice' => $user->hasPermission('finance.create'),
                'reopen' => ((int) $project->manager_id === $user->id || $user->is_super_admin)
                    && ($deliverable->revisions_allowed === null || $deliverable->revision_count < $deliverable->revisions_allowed)],
            'statuses' => config('portal.deliverable_statuses'),
            ...$this->options($project),
        ]);
    }

    public function comment(Request $request, Project $project, Deliverable $deliverable, Attachment $attachment): RedirectResponse
    {
        $this->child($project, $deliverable, 'projects.view');
        Deliverables::comment($deliverable, $attachment, $request->only('body', 'parent_id', 'x', 'y', 'at_seconds'), $request->user(), null, false);

        return back();
    }

    public function updateComment(Request $request, Project $project, Deliverable $deliverable, ProofComment $comment): RedirectResponse
    {
        $this->child($project, $deliverable, 'projects.view');
        abort_unless((int) $comment->deliverable_id === $deliverable->id, 404);
        $comment->forceFill(['resolved_at' => $request->boolean('resolved') ? now() : null, 'resolved_by' => $request->boolean('resolved') ? $request->user()->id : null])->save();

        return back();
    }

    public function destroyComment(Request $request, Project $project, Deliverable $deliverable, ProofComment $comment): RedirectResponse
    {
        $this->child($project, $deliverable, 'projects.view');
        abort_unless((int) $comment->deliverable_id === $deliverable->id && (int) $comment->user_id === $request->user()->id, 403);
        $comment->delete();

        return back();
    }

    /** Tasks and contract payments a deliverable can be tied to. @return array<string, mixed> */
    public static function options(Project $project): array
    {
        return [
            'taskOptions' => Task::where('project_id', $project->id)->whereNull('parent_id')->latest('id')->limit(300)->get()
                ->map(fn (Task $t) => ['id' => $t->id, 'label' => $t->code().' '.$t->title])->values(),
            'scheduleOptions' => ContractSchedule::with('contract:id,number,currency')->whereIn('contract_id', Deliverables::contractIds($project))
                ->where('kind', 'payment')->where('status', '!=', 'cancelled')->orderBy('due_date')->get()
                ->map(fn (ContractSchedule $s) => ['id' => $s->id, 'label' => trim(($s->contract?->number ?? '').' — '.$s->title).' ('.number_format((float) $s->amount, 2).' '.$s->contract?->currency.')',
                    'pending' => Invoices::schedulePending($s)])->values(),
        ];
    }

    private function child(Project $project, Deliverable $deliverable, string $permission): void
    {
        abort_unless((int) $deliverable->project_id === $project->id, 404);
        $this->authorizeRecord($project, $permission);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'due_date' => ['nullable', 'date'],
            'task_id' => ['nullable', 'integer'],
            'contract_schedule_id' => ['nullable', 'integer'],
            'revisions_allowed' => ['nullable', 'integer', 'between:0,99'],
            'files' => ['array', 'max:30'],
            'files.*' => ['file'],
        ]);
    }
}
