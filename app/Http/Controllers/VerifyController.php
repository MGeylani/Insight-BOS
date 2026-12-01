<?php

namespace App\Http\Controllers;

use App\Models\Deliverable;
use App\Models\DocumentSignature;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Portal\Portal;
use App\Services\Signatures\DocumentSigner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «التحقق من وثيقة»: type the code printed on a signed financial document (or, once public verification is switched
 * on, scan its QR code, which opens /verify/{code}). Login required. Until then the page exists only for the system
 * admin and finance.verify (404 for everyone else); afterwards the details also show to the people the document
 * concerns (DocumentSigner::canView). An unknown code and someone else's document get the same «not found».
 */
class VerifyController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        abort_unless(DocumentSigner::canVerify($request->user()), 404);
        if ($code = trim((string) $request->query('code'))) {
            return redirect('/verify/'.DocumentSigner::normalize($code));
        }

        return $this->page($request, null, null);
    }

    public function show(Request $request, string $code): Response
    {
        abort_unless(DocumentSigner::canVerify($request->user()), 404);
        $sig = DocumentSigner::find($code);
        $user = $request->user();
        if (! $sig || ! DocumentSigner::canView($user, $sig)) {
            return $this->page($request, DocumentSigner::normalize($code), ['found' => false]);
        }

        $check = DocumentSigner::check($sig);
        DocumentSigner::touch($sig);
        ActivityLogger::log('document.verified', $sig, 'تحقق من '.(DocumentSigner::KINDS[$sig->kind] ?? 'وثيقة').' '.($sig->number ?? '').' — '.$check['state']);
        $sig->load('signer:id,name');
        $p = $sig->payload;

        return $this->page($request, $sig->code, [
            'found' => true,
            'code' => $sig->formattedCode(),
            'kind' => DocumentSigner::KINDS[$sig->kind] ?? $sig->kind,
            'title' => $p['title'] ?? null,
            'number' => $p['number'] ?? null,
            'date' => $p['date'] ?? null,
            'party' => $p['party']['name'] ?? null,
            'amount' => $p['amount'] ?? null,
            'currency' => $p['currency'] ?? null,
            'fields' => $p['fields'] ?? [],
            'version' => $sig->version,
            'fingerprint' => $sig->fingerprint(),
            'signed_at' => $sig->signed_at?->toDateTimeString(),
            // Who printed it and how often it was checked: for the company's own staff only.
            'signed_by' => $user->isPortal() ? null : $sig->signer?->name,
            'verify_count' => $user->isPortal() ? null : $sig->verify_count + 1,
            ...$check,
            'link' => $this->link($user, $sig),
        ]);
    }

    /** Where the document lives in the system, for someone who can open it there. */
    private function link(User $user, DocumentSignature $sig): ?string
    {
        if ($user->isPortal()) {
            return Portal::financeShown() && in_array($sig->kind, ['invoice', 'receipt', 'refund'], true) ? '/portal/invoices' : null;
        }
        $doc = DocumentSigner::document($sig);
        if (! $doc) {
            return null;
        }
        $all = $user->permissionScope('finance.view') === 'all';

        return match ($sig->kind) {
            'invoice' => $doc->isVisibleTo($user, 'finance.view') ? "/finance/invoices/{$doc->id}" : null,
            'receipt', 'refund' => $doc->isVisibleTo($user, 'finance.view') ? "/finance/payments/{$doc->id}" : null,
            'payslip' => $user->hasPermission('payroll.view') ? '/hr/payroll/'.$doc->run?->month() : null,
            'vendor_payment' => $all ? "/finance/vendors/{$doc->vendor_id}" : null,
            'advance', 'salary_advance' => $all || (int) $doc->user_id === $user->id ? "/finance/advances/{$doc->id}" : null,
            'reimbursement' => $all ? '/finance/reimbursements' : null,
            default => null,
        };
    }

    /** @param array<string, mixed>|null $result */
    private function page(Request $request, ?string $code, ?array $result): Response
    {
        $user = $request->user();
        $portal = null;
        if ($user->isPortal()) {
            $client = Portal::clientOf($user);
            $portal = [
                'client' => $client->only('id', 'name'),
                'nav' => ['awaiting' => Deliverable::forClient($client->id)->where('status', 'sent')->count(), 'finance' => Portal::financeShown()],
            ];
        }

        return Inertia::render('Verify', ['code' => $code ? implode('-', str_split(substr($code, 0, 16), 4)) : '', 'result' => $result, 'portal' => $portal]);
    }
}
