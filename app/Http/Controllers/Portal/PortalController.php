<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\Deliverable;
use App\Models\User;
use App\Services\Finance\InvoicePdf;
use App\Services\Portal\Deliverables;
use App\Services\Portal\Portal;
use App\Services\Reports\ClientMonthlyReport;
use App\Services\Storage\Attachments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** The client portal: one client's projects, deliverables, invoices, requests and files (portal accounts only). */
class PortalController extends Controller
{
    private function client(Request $request): Client
    {
        return Portal::clientOf($request->user());
    }

    /** Shared by every portal page. @return array<string, mixed> */
    private function base(Client $client, string $section): array
    {
        return [
            'client' => $client->only('id', 'name'),
            'section' => $section,
            'nav' => [
                'awaiting' => Deliverable::forClient($client->id)->where('status', 'sent')->count(),
                'finance' => Portal::financeShown(),
            ],
            'projectStatuses' => config('projects.statuses'),
            'deliverableStatuses' => config('portal.deliverable_statuses'),
        ];
    }

    public function home(Request $request): Response
    {
        $client = $this->client($request);
        $projects = Portal::projects($client);
        $deliverables = collect(Portal::deliverables($client));

        return Inertia::render('portal/Home', [
            ...$this->base($client, 'home'),
            'projects' => $projects->whereIn('status', ['planning', 'active', 'on_hold'])->map(fn ($p) => Portal::projectRow($p))->values(),
            'awaiting' => $deliverables->where('status', 'sent')->values(),
            'recent' => $deliverables->whereIn('status', ['approved', 'changes'])->take(5)->values(),
            'balance' => Portal::financeShown() ? Portal::balance($client) : null,
            'requests' => array_slice(Portal::requests($client, 5), 0, 5),
        ]);
    }

    public function projects(Request $request): Response
    {
        $client = $this->client($request);

        return Inertia::render('portal/Projects', [
            ...$this->base($client, 'projects'),
            'projects' => Portal::projects($client)->map(fn ($p) => Portal::projectRow($p))->values(),
        ]);
    }

    public function project(Request $request, int $project): Response
    {
        $client = $this->client($request);
        $p = Portal::project($client, $project);

        return Inertia::render('portal/Project', [
            ...$this->base($client, 'projects'),
            'project' => Portal::projectRow($p),
            'milestones' => Portal::milestones($p),
            'deliverables' => Portal::deliverables($client, $p->id),
        ]);
    }

    public function deliverables(Request $request): Response
    {
        $client = $this->client($request);

        return Inertia::render('portal/Deliverables', [
            ...$this->base($client, 'deliverables'),
            'deliverables' => Portal::deliverables($client),
        ]);
    }

    public function deliverable(Request $request, int $deliverable): Response
    {
        $client = $this->client($request);
        $d = Portal::deliverable($client, $deliverable);
        $file = $request->integer('file') ? Attachment::findOrFail($request->integer('file')) : Attachment::findOrFail($d->sent_attachment_id);

        return Inertia::render('portal/Deliverable', [
            ...$this->base($client, 'deliverables'),
            ...$this->review($d, $file, 'client', $request->user()),
            'base' => "/portal/deliverables/{$d->id}",
        ]);
    }

    public function comment(Request $request, int $deliverable, Attachment $attachment): RedirectResponse
    {
        $d = Portal::deliverable($this->client($request), $deliverable);
        Deliverables::comment($d, $attachment, $request->only('body', 'parent_id', 'x', 'y', 'at_seconds'), $request->user(), null, true);

        return back();
    }

    public function decide(Request $request, int $deliverable): RedirectResponse
    {
        $d = Portal::deliverable($this->client($request), $deliverable);
        $data = $request->validate(['decision' => ['required', 'in:approved,changes'], 'note' => ['nullable', 'string', 'max:4000']]);
        Deliverables::decide($d, $data['decision'], $data['note'] ?? null, $request->user(), null, 'portal');

        return back()->with('success', $data['decision'] === 'approved' ? 'شكراً، تم اعتماد التسليم.' : 'وصلت ملاحظاتك للفريق، وسنرسل النسخة المعدّلة.');
    }

    public function invoices(Request $request): Response
    {
        $client = $this->client($request);
        abort_unless(Portal::financeShown(), 404);
        $from = $request->date('from')?->toDateString() ?? today()->startOfYear()->toDateString();
        $to = $request->date('to')?->toDateString() ?? today()->toDateString();

        return Inertia::render('portal/Invoices', [
            ...$this->base($client, 'invoices'),
            'invoices' => Portal::invoices($client),
            'balance' => Portal::balance($client),
            'statement' => Portal::statement($client, $from, $to),
            'range' => ['from' => $from, 'to' => $to],
            'invoiceStatuses' => config('finance.invoice_statuses'),
        ]);
    }

    public function invoicePdf(Request $request, int $invoice): HttpResponse
    {
        abort_unless(Portal::financeShown(), 404);
        $i = Portal::invoice($this->client($request), $invoice);

        return response(InvoicePdf::render($i), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.InvoicePdf::filename($i).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function requests(Request $request): Response
    {
        $client = $this->client($request);

        return Inertia::render('portal/Requests', [
            ...$this->base($client, 'requests'),
            'requests' => Portal::requests($client),
            'projects' => Portal::projects($client)->whereIn('status', ['planning', 'active', 'on_hold'])->map(fn ($p) => $p->only('id', 'name'))->values(),
            'policy' => Attachments::policy(),
        ]);
    }

    public function storeRequest(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:250'],
            'details' => ['nullable', 'string', 'max:10000'],
            'project_id' => ['nullable', 'integer'],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
            'files' => ['array', 'max:10'],
            'files.*' => ['file'],
        ]);
        $task = Portal::submitRequest($request->user(), $data, (array) $request->file('files', []));

        return back()->with('success', "وصل طلبك ({$task->code()})، وسيتواصل معك فريقنا قريباً.");
    }

    /** «التقارير الشهرية»: the finished months, each as a PDF. */
    public function reports(Request $request): Response
    {
        $client = $this->client($request);

        return Inertia::render('portal/Reports', [
            ...$this->base($client, 'reports'),
            'months' => ClientMonthlyReport::months($client),
        ]);
    }

    public function report(Request $request, string $month): HttpResponse
    {
        $client = $this->client($request);
        abort_unless(ClientMonthlyReport::validMonth($month), 404);

        return response(ClientMonthlyReport::pdf($client, $month), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline')."; filename=\"report-$month.pdf\"; filename*=UTF-8''".rawurlencode(ClientMonthlyReport::filename($client, $month)),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function files(Request $request): Response
    {
        $client = $this->client($request);

        return Inertia::render('portal/Files', [...$this->base($client, 'files'), 'files' => Portal::fileRows($client)]);
    }

    public function file(Request $request, Attachment $attachment): BaseResponse
    {
        abort_unless(Portal::canOpen($this->client($request), $attachment), 404);

        return Attachments::stream($attachment, $request->boolean('download'));
    }

    /** The review board and the deliverable's state, for the portal and the review link. @return array<string, mixed> */
    public static function review(Deliverable $d, Attachment $file, string $as, ?User $user): array
    {
        return [
            'deliverable' => [
                ...Deliverables::row($d, true),
                'project' => $d->project?->only('id', 'name'),
                'decisions' => $d->reviews()->with('user:id,name')->get()->map(fn ($r) => [
                    ...$r->only('id', 'decision', 'note'), 'author' => $r->authorName(), 'created_at' => $r->created_at?->toIso8601String(),
                ]),
            ],
            'board' => Deliverables::board($d, $file, $as, $user),
            // The decision is on the whole version: any of its files can be on screen.
            'canDecide' => $d->status === 'sent' && (int) $d->sent_version === (int) $file->version,
        ];
    }
}
