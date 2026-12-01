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
use App\Services\ActivityLogger;
use App\Services\Hr\Payroll;
use App\Services\Hr\PayrollCost;
use App\Services\Hr\Payslips;
use App\Services\Hr\PayslipPdf;
use App\Support\Xlsx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
        $run = PayrollRun::with(['lines.items', 'lines.user:id,name', 'lines.department:id,name', 'lines.account:id,name,currency', 'lines.deliverer:id,name', 'lines.expense:id,number',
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
                'delivery' => Payroll::delivery($run),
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

    // ── Handover and payslips ────────────────────────────────────────

    /** Hand one salary over with its proof (signed payslip or transfer receipt). */
    public function deliver(Request $request, PayrollLine $line): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'payment_method' => ['required', Rule::in(array_keys(config('payroll.payment_methods')))],
            'account_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:20480'],
        ], ['proof.required' => 'ارفع صورة القسيمة الموقّعة أو إيصال التحويل.']);
        Payroll::deliver($line, $request->user(), $data, $request->file('proof'));

        return back()->with('success', "سُلِّم راتب {$line->user?->name}.");
    }

    public function undeliver(Request $request, PayrollLine $line): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        Payroll::undeliver($line, $request->user(), $data['note']);

        return back()->with('success', 'أُلغي التسليم وأُلغي مصروفه.');
    }

    /** One payslip to print (approved runs, payroll.pay). */
    public function payslip(Request $request, PayrollLine $line): HttpResponse
    {
        abort_unless(Payslips::canPrint($request->user(), $line->run), 403);

        return self::pdfResponse($request, PayslipPdf::render($line), PayslipPdf::filename($line));
    }

    /** Every payslip of the run in one file, a page each. */
    public function payslips(Request $request, PayrollRun $run): HttpResponse
    {
        abort_unless(Payslips::canPrint($request->user(), $run), 403);
        $lines = $run->lines()->with('user:id,name')->get()->sortBy(fn (PayrollLine $l) => $l->user?->name)->values();
        abort_if($lines->isEmpty(), 404);
        ActivityLogger::log('payroll.payslips_printed', $run, "طباعة قسائم {$run->label()}");

        return self::pdfResponse($request, PayslipPdf::render($lines), PayslipPdf::runFilename($run));
    }

    private static function pdfResponse(Request $request, string $pdf, string $name): HttpResponse
    {
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition."; filename=\"payslip.pdf\"; filename*=UTF-8''".rawurlencode($name),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    // ── Cost report ──────────────────────────────────────────────────

    public function report(Request $request): Response
    {
        $p = self::reportParams($request);

        return Inertia::render('hr/payroll/Report', [
            'report' => PayrollCost::report($p['from'], $p['to'], $p['drafts']),
            'statuses' => config('payroll.statuses'),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $p = self::reportParams($request);
        $r = PayrollCost::report($p['from'], $p['to'], $p['drafts']);
        $x = new Xlsx;
        $head = ['bold' => true, 'fill' => '00027C', 'color' => 'FFFFFF', 'border' => true, 'align' => 'center'];
        $num = ['border' => true, 'num' => '#,##0.00'];
        $sub = "من {$p['from']} إلى {$p['to']} · بالدولار · ".($p['drafts'] ? 'كل الكشوف بما فيها المسودات' : 'الكشوف المعتمدة والمصروفة');
        $money = ['الرواتب والبدلات', 'المكافآت', 'العمولات', 'الخصومات', 'التكلفة', 'الصافي المصروف'];
        $vals = fn (array $row) => [$row['salary'], $row['bonus'], $row['commission'], $row['deductions'], $row['cost'], $row['net']];
        $title = function ($s, string $t) use ($sub) {
            $s->row([['v' => "$t — Insight Media", 's' => ['bold' => true, 'size' => 14, 'color' => '00027C']]], [], 24);
            $s->row([$sub], ['color' => '64748B']);
        };

        $s = $x->sheet('حسب القسم');
        $title($s, 'تكلفة الرواتب حسب القسم');
        $s->widths([28, 10, 16, 14, 14, 14, 16, 16, 10]);
        $s->row(['القسم', 'الموظفون', ...$money, 'الساعات'], $head, 20)->freeze(3);
        foreach ($r['departments'] as $d) {
            $s->row([$d['name'], $d['people'], ...$vals($d), $d['hours']], $num);
        }
        $s->row(['المجموع', $r['totals']['people'], ...$vals($r['totals']), $r['totals']['hours']], $num + ['bold' => true, 'fill' => 'F1F5F9']);

        $s = $x->sheet('حسب المشروع');
        $title($s, 'تكلفة الرواتب حسب المشروع');
        $s->widths([36, 26, 10, 12, 16, 10]);
        $s->row(['المشروع', 'العميل', 'الموظفون', 'الساعات', 'التكلفة', '% من الكل'], $head, 20)->freeze(3);
        foreach ($r['projects'] as $pr) {
            $s->row([$pr['name'], $pr['client'] ?? '', $pr['people'], $pr['hours'], $pr['cost'], $r['totals']['cost'] ? round($pr['cost'] / $r['totals']['cost'] * 100, 1) : 0], $num);
        }
        $s->row(['المجموع', '', null, $r['totals']['hours'], $r['totals']['cost'], 100], $num + ['bold' => true, 'fill' => 'F1F5F9']);

        $s = $x->sheet('حسب الموظف');
        $title($s, 'تكلفة الرواتب حسب الموظف');
        $s->widths([26, 22, ...array_fill(0, 6, 15), 10, 10]);
        $s->row(['الموظف', 'القسم', ...$money, 'الساعات', 'المشاريع'], $head, 20)->freeze(3);
        foreach ($r['people'] as $pe) {
            $s->row([$pe['name'], $pe['department'] ?? '', ...$vals($pe), $pe['hours'], $pe['projects']], $num);
        }

        $s = $x->sheet('حسب الشهر');
        $title($s, 'تكلفة الرواتب حسب الشهر');
        $s->widths([12, 10, ...array_fill(0, 6, 15)]);
        $s->row(['الشهر', 'الموظفون', ...$money], $head, 20)->freeze(3);
        foreach ($r['months'] as $mo) {
            $s->row([$mo['month'], $mo['people'], ...$vals($mo)], $num);
        }

        $path = tempnam(sys_get_temp_dir(), 'pay');
        $x->save($path);
        ActivityLogger::log('payroll.report_exported', null, "تصدير تقرير تكلفة الرواتب ({$p['from']} – {$p['to']})");

        return response()->download($path, "payroll-cost-{$p['from']}-{$p['to']}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** @return array{from: string, to: string, drafts: bool} */
    private static function reportParams(Request $request): array
    {
        $ym = fn ($v, string $default) => is_string($v) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v) ? $v : $default;
        $from = $ym($request->query('from'), today()->startOfYear()->format('Y-m'));
        $to = $ym($request->query('to'), today()->format('Y-m'));
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to, 'drafts' => $request->boolean('drafts')];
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
            'delivered_on' => $l->delivered_on?->toDateString(), 'delivered_by' => $l->deliverer?->name,
            'expense' => $l->expense ? ['id' => $l->expense->id, 'number' => $l->expense->number] : null,
        ];
    }

    /** @return array<string, bool> */
    private function can(User $u): array
    {
        return [
            'prepare' => $u->hasPermission('payroll.prepare'),
            'approve' => $u->hasPermission('payroll.approve'),
            'pay' => $u->hasPermission('payroll.pay'),
            'print' => $u->hasPermission('payroll.pay'),
            'settings' => $u->hasPermission('payroll.approve'),
        ];
    }

    private static function accounts()
    {
        return Account::where('is_active', true)->orderBy('sort')->orderBy('name')->get(['id', 'name', 'currency', 'type']);
    }
}
