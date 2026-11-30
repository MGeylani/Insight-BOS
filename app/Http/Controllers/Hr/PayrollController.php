<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Hr\Payroll;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR → الرواتب. payroll.view sees runs; payroll.prepare drafts and edits; payroll.approve approves (and returns
 * to draft) and sets the deduction switches; payroll.pay pays. Bonuses may also come from a person's manager.
 */
class PayrollController extends Controller
{
    public function index(Request $request): Response
    {
        $runs = PayrollRun::with('lines.items')->orderByDesc('period')->limit(36)->get();
        $taken = $runs->map->month()->all();
        $months = collect(range(0, 11))->map(fn ($i) => today()->startOfMonth()->subMonthsNoOverflow($i)->format('Y-m'))
            ->reject(fn ($m) => in_array($m, $taken, true))->values();

        return Inertia::render('hr/payroll/Index', [
            'runs' => $runs->map(fn (PayrollRun $r) => [
                'id' => $r->id, 'month' => $r->month(), 'status' => $r->status, 'pay_date' => $r->pay_date?->toDateString(), 'paid_on' => $r->paid_on?->toDateString(),
                ...collect(Payroll::totals($r))->only('earnings', 'deductions', 'net', 'people')->all(),
            ]),
            'months' => $months,
            'statuses' => config('payroll.statuses'),
            'settings' => Payroll::settings(),
            'accounts' => self::accounts(),
            'categories' => ExpenseCategory::orderBy('name')->get(['id', 'name']),
            'can' => $this->can($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $run = Payroll::create($data['month'], $request->user());

        return redirect("/hr/payroll/{$run->month()}")->with('success', "أُعدّ كشف {$run->month()}.");
    }

    public function show(Request $request, string $month): Response
    {
        $period = Payroll::period($month);
        $run = PayrollRun::with(['lines.items', 'lines.user:id,name', 'lines.department:id,name', 'lines.account:id,name,currency',
            'creator:id,name', 'submitter:id,name', 'approver:id,name', 'payer:id,name', 'expenses.account:id,name'])
            ->whereDate('period', $period)->firstOrFail();
        $lines = $run->lines->sortBy(fn (PayrollLine $l) => $l->user?->name)->values();

        return Inertia::render('hr/payroll/Show', [
            'run' => [
                'id' => $run->id, 'month' => $run->month(), 'status' => $run->status, 'notes' => $run->notes, 'return_note' => $run->return_note,
                'pay_date' => $run->pay_date?->toDateString(), 'paid_on' => $run->paid_on?->toDateString(),
                'history' => array_values(array_filter([
                    ['label' => 'أعدّه', 'by' => $run->creator?->name, 'at' => $run->created_at?->toIso8601String()],
                    $run->submitted_at ? ['label' => 'أرسله للاعتماد', 'by' => $run->submitter?->name, 'at' => $run->submitted_at->toIso8601String()] : null,
                    $run->approved_at ? ['label' => 'اعتمده', 'by' => $run->approver?->name, 'at' => $run->approved_at->toIso8601String()] : null,
                    $run->paid_at ? ['label' => 'صرفه', 'by' => $run->payer?->name, 'at' => $run->paid_at->toIso8601String()] : null,
                ])),
                'totals' => Payroll::totals($run),
                'expenses' => $run->expenses->where('status', 'approved')->values()->map(fn ($e) => [
                    'id' => $e->id, 'number' => $e->number, 'amount' => (float) $e->amount, 'currency' => $e->currency, 'account' => $e->account?->name,
                ]),
            ],
            'lines' => $lines->map(fn (PayrollLine $l) => self::line($l)),
            'skipped' => Payroll::skipped($period),
            'adjustments' => PayrollAdjustment::with(['user:id,name', 'creator:id,name'])->whereDate('period', $period)->orderBy('id')->get()
                ->map(fn (PayrollAdjustment $a) => [...$a->only('id', 'kind', 'reason', 'user_id'), 'amount' => (float) $a->amount, 'user' => $a->user?->name, 'by' => $a->creator?->name]),
            'people' => $lines->map(fn (PayrollLine $l) => ['id' => $l->user_id, 'name' => $l->user?->name])->values(),
            'accounts' => self::accounts(),
            'statuses' => config('payroll.statuses'),
            'methods' => config('payroll.payment_methods'),
            'default_accounts' => ['cash' => Payroll::settings()['cash_account_id'], 'transfer' => Payroll::settings()['transfer_account_id']],
            'can' => $this->can($request->user()),
        ]);
    }

    public function rebuild(PayrollRun $run): RedirectResponse
    {
        Payroll::build($run);

        return back()->with('success', 'أُعيد الحساب. التعديلات اليدوية بقيت كما هي.');
    }

    public function submit(Request $request, PayrollRun $run): RedirectResponse
    {
        Payroll::submit($run, $request->user());

        return back()->with('success', 'أُرسل الكشف للاعتماد.');
    }

    public function approve(Request $request, PayrollRun $run): RedirectResponse
    {
        Payroll::approve($run, $request->user());

        return back()->with('success', 'اعتُمد الكشف.');
    }

    public function reopen(Request $request, PayrollRun $run): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        Payroll::reopen($run, $request->user(), $data['note']);

        return back()->with('success', 'أُعيد الكشف إلى مسودة.');
    }

    public function pay(Request $request, PayrollRun $run): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'lines' => ['array'],
            'lines.*.payment_method' => ['nullable', Rule::in(array_keys(config('payroll.payment_methods')))],
            'lines.*.account_id' => ['nullable', 'integer'],
        ]);
        Payroll::pay($run, $request->user(), $data['date'], $data['lines'] ?? []);

        return back()->with('success', 'صُرفت الرواتب وسُجّل المصروف في المالية.');
    }

    public function unpay(Request $request, PayrollRun $run): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        Payroll::unpay($run, $request->user(), $data['note']);

        return back()->with('success', 'أُلغي الصرف وعاد الكشف معتمداً.');
    }

    public function destroy(PayrollRun $run): RedirectResponse
    {
        Payroll::delete($run);

        return redirect('/hr/payroll')->with('success', 'حُذفت المسودة.');
    }

    public function updateLine(Request $request, PayrollLine $line): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('payroll.prepare') || $user->hasPermission('payroll.pay'), 403);
        $data = $request->validate([
            'payment_method' => ['sometimes', Rule::in(array_keys(config('payroll.payment_methods')))],
            'account_id' => ['sometimes', 'nullable', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        Payroll::updateLine($line, $data);

        return back();
    }

    public function updateItem(Request $request, PayrollItem $item): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0', 'max:9999999'], 'note' => ['nullable', 'string', 'max:255']]);
        Payroll::editItem($item, (float) $data['amount'], $data['note'] ?? null, $request->user());

        return back()->with('success', 'عُدّل البند.');
    }

    public function resetItem(PayrollItem $item): RedirectResponse
    {
        Payroll::resetItem($item);

        return back()->with('success', 'عاد البند إلى المحسوب.');
    }

    /** Bonus (payroll or the person's manager) or one-off deduction (payroll). */
    public function storeAdjustment(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where('is_guest', false)],
            'month' => ['required', 'date_format:Y-m'],
            'kind' => ['required', Rule::in(['bonus', 'deduction'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        Payroll::addAdjustment($data, $request->user());

        return back()->with('success', $data['kind'] === 'bonus' ? 'أُضيفت المكافأة.' : 'أُضيف الخصم.');
    }

    public function destroyAdjustment(Request $request, PayrollAdjustment $adjustment): RedirectResponse
    {
        Payroll::deleteAdjustment($adjustment, $request->user());

        return back()->with('success', 'حُذف.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'deduct_absence' => ['boolean'], 'deduct_unpaid_leave' => ['boolean'], 'deduct_lateness' => ['boolean'], 'advance_requests' => ['boolean'],
            'cash_account_id' => ['nullable', Rule::exists('accounts', 'id')->whereNull('deleted_at')],
            'transfer_account_id' => ['nullable', Rule::exists('accounts', 'id')->whereNull('deleted_at')],
            'expense_category_id' => ['nullable', 'exists:expense_categories,id'],
        ]);
        Payroll::saveSettings($data, $request->user());

        return back()->with('success', 'حُفظت إعدادات الرواتب.');
    }

    /** @return array<string, mixed> */
    public static function line(PayrollLine $l): array
    {
        return [
            ...$l->only('id', 'user_id', 'job_title', 'pay_currency', 'work_days', 'employed_days', 'payment_method', 'account_id', 'payout', 'note'),
            'user' => $l->user?->only('id', 'name'), 'department' => $l->department?->name, 'account' => $l->account?->name,
            'base_salary' => (float) $l->base_salary, 'allowances' => (float) $l->allowances, 'fx_rate' => (float) $l->fx_rate, 'day_rate' => round((float) $l->day_rate, 2),
            'items' => $l->items->map(fn (PayrollItem $i) => [
                ...$i->only('id', 'kind', 'direction', 'label', 'meta', 'advance_id', 'adjustment_id', 'edited', 'note'),
                'amount' => (float) $i->amount, 'quantity' => $i->quantity !== null ? (float) $i->quantity : null, 'rate' => $i->rate !== null ? (float) $i->rate : null,
                'suggested' => $i->suggested !== null ? (float) $i->suggested : null,
            ])->values(),
            'earnings' => $l->earnings(), 'deductions' => $l->deductions(), 'net' => $l->net(),
        ];
    }

    /** @return array<string, bool> */
    private function can(User $u): array
    {
        return [
            'prepare' => $u->hasPermission('payroll.prepare'),
            'approve' => $u->hasPermission('payroll.approve'),
            'pay' => $u->hasPermission('payroll.pay'),
            'settings' => $u->hasPermission('payroll.approve'),
        ];
    }

    private static function accounts()
    {
        return Account::where('is_active', true)->orderBy('sort')->orderBy('name')->get(['id', 'name', 'currency', 'type']);
    }
}
