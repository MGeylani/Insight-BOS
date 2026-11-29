<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Deliverable;
use App\Services\Portal\Deliverables;
use App\Services\Storage\Attachments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** Reviewing one deliverable from a temporary link, without an account (name only). */
class ReviewLinkController extends Controller
{
    private function deliverable(string $token): Deliverable
    {
        return Deliverables::byToken($token) ?? abort(404, 'انتهت صلاحية رابط المراجعة أو أُلغي. اطلب رابطاً جديداً من فريق Insight Media.');
    }

    public function show(Request $request, string $token): Response
    {
        $d = $this->deliverable($token);
        $file = $request->integer('file') ? Attachment::findOrFail($request->integer('file')) : Attachment::findOrFail($d->sent_attachment_id);

        return Inertia::render('portal/Review', [
            ...PortalController::review($d, $file, 'link', null),
            'base' => "/review/$token",
            'client' => $d->client?->only('id', 'name'),
            'expires_at' => $d->link_expires_at?->toIso8601String(),
            'deliverableStatuses' => config('portal.deliverable_statuses'),
        ]);
    }

    public function comment(Request $request, string $token, Attachment $attachment): RedirectResponse
    {
        $d = $this->deliverable($token);
        $request->validate(['name' => ['required', 'string', 'max:120']]);
        Deliverables::comment($d, $attachment, $request->only('body', 'parent_id', 'x', 'y', 'at_seconds'), null, $request->input('name'), true);

        return back();
    }

    public function decide(Request $request, string $token): RedirectResponse
    {
        $d = $this->deliverable($token);
        $data = $request->validate(['decision' => ['required', 'in:approved,changes'], 'note' => ['nullable', 'string', 'max:4000'], 'name' => ['required', 'string', 'max:120']]);
        Deliverables::decide($d, $data['decision'], $data['note'] ?? null, null, $data['name'], 'link');

        return $data['decision'] === 'approved'
            ? redirect('/review/done')->with('success', 'شكراً، تم اعتماد التسليم.')
            : back()->with('success', 'وصلت ملاحظاتك للفريق، وسنرسل النسخة المعدّلة.');
    }

    public function done(): Response
    {
        return Inertia::render('portal/ReviewDone');
    }

    public function file(Request $request, string $token, Attachment $attachment): BaseResponse
    {
        $d = $this->deliverable($token);
        abort_unless($attachment->attachable_type === 'deliverable' && (int) $attachment->attachable_id === $d->id
            && Deliverables::versions($d, true)->contains('id', $attachment->id), 404);

        return Attachments::stream($attachment, $request->boolean('download'));
    }
}
