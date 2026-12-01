<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Reimbursement;
use App\Services\Finance\Payables;
use App\Services\Finance\PayoutPdf;
use App\Services\Finance\PayoutProofs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Paying employees back for approved out-of-pocket expenses. Finance with scope all. */
class ReimbursementController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->permissionScope('finance.view') === 'all', 403);

        $recent = Reimbursement::with(['user:id,name', 'account:id,name'])->withCount('expenses')->latest('date')->latest('id')->limit(30)->get();
        $proofs = PayoutProofs::filesFor('reimbursement', $recent->pluck('id'));

        return Inertia::render('finance/reimbursements/Index', [
            'groups' => Payables::toReimburse(),
            'recent' => $recent->map(fn (Reimbursement $r) => [
                    ...$r->only('id', 'currency', 'reference', 'status', 'expenses_count'), 'date' => $r->date->toDateString(), 'amount' => (float) $r->amount,
                    'user' => $r->user?->name, 'account' => $r->account?->name, 'number' => PayoutPdf::number($r),
                    'proofs' => $proofs[$r->id] ?? [],
                ]),
            'proofPolicy' => \App\Services\Storage\Attachments::policy(),
            'accounts' => Account::where('is_active', true)->orderBy('sort')->orderBy('name')->get(['id', 'name', 'currency']),
            'can' => [
                'pay' => $request->user()->permissionScope('finance.create') === 'all',
                'attach' => PayoutProofs::canAttach($request->user()),
                'print' => true, // the page itself needs finance.view «all»
                'reverse' => $request->user()->permissionScope('finance.delete') === 'all',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->permissionScope('finance.create') === 'all', 403);
        $d = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'account_id' => ['required', 'exists:accounts,id'],
            'date' => ['required', 'date'],
            'expense_ids' => ['required', 'array', 'min:1'],
            'expense_ids.*' => ['integer'],
            'reference' => ['nullable', 'string', 'max:120'],
            'proof' => ['nullable', 'file', 'max:51200'],
        ]);
        $r = DB::transaction(function () use ($d, $request) {
            $r = Payables::reimburse((int) $d['user_id'], (int) $d['account_id'], $d['date'], array_map('intval', $d['expense_ids']), $d['reference'] ?? null, $request->user()->id);
            PayoutProofs::attach($r, $request->file('proof'), $request->user());

            return $r;
        });

        return back()->with('success', "سُجّل تعويض {$r->amount} {$r->currency}.");
    }

    public function reverse(Request $request, Reimbursement $reimbursement): RedirectResponse
    {
        abort_unless($request->user()->permissionScope('finance.delete') === 'all', 403);
        Payables::reverseReimbursement($reimbursement);

        return back()->with('success', 'عُكس التعويض وعادت المصروفات بانتظار التعويض.');
    }
}
