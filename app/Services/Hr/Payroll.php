<?php

namespace App\Services\Hr;

use App\Models\Account;
use App\Models\Advance;
use App\Models\AdvanceReturn;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\LeaveRequest;
use App\Models\Payment;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Services\ActivityLogger;
use App\Services\Finance\Expenses;
use App\Services\NumberSequencer;
use App\Services\Storage\Attachments;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monthly payroll in USD (one currency for everyone), paid at the start of the next month.
 *
 *   net = base + allowances + bonuses + sales commission − deductions − advance instalments
 *
 * Who: people with an HR record on a monthly salary (base > 0), employed during the month; contractors
 * (employment_type freelancer) are paid through vendor bills and never appear here.
 *
 * A month is paid as 30 days (weekends are the employee's right): day = (base + allowances) ÷ 30, a minute = day ÷ 480.
 * Someone hired or leaving mid-month gets calendar days in service ÷ 30 (the whole month = the whole salary).
 * Automatic deductions (each a switch in the settings):
 *   absence      — a past working day with no attendance and no approved leave (Attendance::days)
 *   unpaid_leave — working days covered by approved leave of an unpaid type (day units)
 *   …and the weekends / holidays between two such days (Thursday + Sunday = 4 days); capped at 30 days a month.
 *   lateness     — late-arrival + early-leave minutes at day rate ÷ scheduled minutes; with the HR policy «deduct lateness from the
 *                  permission balance» on, the minutes the monthly permission balance still covers are excused.
 *
 * Bonuses and one-off deductions are PayrollAdjustments (person, month, amount, reason). Commission is proposed as
 * the person's rate (employee file) × what clients actually paid in the month for contracts / clients they own.
 * Salary advances are recovered at once or in instalments from their repay month; paying the run records the
 * deduction on the advance (an AdvanceReturn with no account).
 *
 * Any item can be changed by hand while the run is a draft (it is then kept by recalculations: `edited`).
 * draft → review (submit) → approved → each salary handed over with its proof (one approved expense per person,
 * category «رواتب وأجور») → paid when all are. Approving closes the month's attendance and leave.
 */
class Payroll
{
    public const STATUSES = ['draft', 'review', 'approved', 'paid'];

    /** A month is paid as 30 days: a day = salary ÷ 30 (weekends are the employee's right). */
    public const MONTH_DAYS = 30;

    /** A minute of lateness = salary ÷ 30 ÷ 8 ÷ 60 (it counts like absence). */
    public const DAY_MINUTES = 480;

    /** How far past a non-working stretch to look for the working day on its other side. */
    private const BRIDGE_REACH = 14;

    // ── Settings ──────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    public static function settings(): array
    {
        return array_merge(config('payroll.defaults'), (array) Setting::get('payroll.settings', []));
    }

    /** @param array<string, mixed> $data */
    public static function saveSettings(array $data, User $by): void
    {
        $clean = [];
        foreach (config('payroll.defaults') as $k => $default) {
            if (! array_key_exists($k, $data)) {
                continue;
            }
            $clean[$k] = is_bool($default) ? (bool) $data[$k] : ($data[$k] ? (int) $data[$k] : null);
        }
        $all = array_merge(self::settings(), $clean);
        Setting::put('payroll.settings', $all);
        ActivityLogger::log('payroll.settings', null, 'تعديل إعدادات الرواتب', $clean);
    }

    /** The expense category salaries are booked under: the chosen one, or «رواتب وأجور» (created when missing). */
    public static function expenseCategory(): ExpenseCategory
    {
        $id = self::settings()['expense_category_id'];

        return ($id ? ExpenseCategory::find($id) : null)
            ?? ExpenseCategory::firstOrCreate(['name' => 'رواتب وأجور'], ['kind' => 'overhead']);
    }

    public static function period(CarbonInterface|string $month): Carbon
    {
        return Carbon::parse(strlen((string) $month) === 7 ? "$month-01" : $month)->startOfMonth();
    }

    // ── Who is paid ───────────────────────────────────────────────────

    /** HR records paid through payroll in the month. @return Collection<int, Employee> */
    public static function eligible(Carbon $period): Collection
    {
        $from = $period->copy()->startOfMonth();
        $to = $period->copy()->endOfMonth();

        return Employee::with('user')
            ->whereHas('user', fn ($q) => $q->where('is_guest', false))
            ->where(fn ($q) => $q->whereNull('employment_type')->orWhere('employment_type', '!=', 'freelancer'))
            ->where(fn ($q) => $q->whereNull('pay_type')->orWhere('pay_type', 'monthly'))
            ->where('base_salary', '>', 0)
            ->where(fn ($q) => $q->whereNull('hire_date')->orWhereDate('hire_date', '<=', $to))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $from))
            ->where(fn ($q) => $q->where('status', '!=', 'left')->orWhereNotNull('end_date'))
            ->get()
            ->sortBy(fn (Employee $e) => $e->user?->name)->values();
    }

    /** Staff left out of the month, and why (for the run page). @return list<array<string, mixed>> */
    public static function skipped(Carbon $period): array
    {
        $in = self::eligible($period)->pluck('id');

        return Employee::with('user:id,name,is_guest,is_active')->whereNotIn('id', $in)->where('status', '!=', 'left')
            ->whereHas('user', fn ($q) => $q->where('is_guest', false))->get()
            ->map(fn (Employee $e) => ['user' => $e->user?->only('id', 'name'), 'employee_id' => $e->id, 'reason' => match (true) {
                $e->employment_type === 'freelancer' => 'متعاقد: يُدفع له بفواتير المورد',
                $e->pay_type && $e->pay_type !== 'monthly' => 'الأجر ليس راتباً شهرياً: حوّل ملفه إلى «مستقل» (متعاقد) واربطه بمورد',
                ! ($e->base_salary > 0) => 'لا راتب أساسي في ملفه',
                default => 'لم يكن على رأس العمل في هذا الشهر',
            }])->sortBy('user.name')->values()->all();
    }

    // ── Runs ──────────────────────────────────────────────────────────

    public static function create(CarbonInterface|string $month, User $by): PayrollRun
    {
        $period = self::period($month);
        if ($period->gt(today()->startOfMonth())) {
            throw ValidationException::withMessages(['period' => 'لا يُعدّ كشف لشهر لم يبدأ بعد.']);
        }
        if (PayrollRun::whereDate('period', $period)->exists()) {
            throw ValidationException::withMessages(['period' => 'يوجد كشف لهذا الشهر.']);
        }

        return DB::transaction(function () use ($period, $by) {
            $run = PayrollRun::create([
                'period' => $period->toDateString(), 'pay_date' => $period->copy()->addMonthNoOverflow()->toDateString(),
                'status' => 'draft', 'created_by' => $by->id,
            ]);
            self::build($run);
            ActivityLogger::log('payroll.created', $run, "إعداد كشف {$run->label()}");

            return $run;
        });
    }

    /** (Re)calculate a draft: everyone eligible gets a line; hand-edited items are kept. */
    public static function build(PayrollRun $run): void
    {
        self::assertStatus($run, ['draft']);
        $period = $run->period->copy()->startOfMonth();
        $people = self::eligible($period);
        $ctx = self::context($period, $people);

        DB::transaction(function () use ($run, $people, $ctx) {
            $run->lines()->whereNotIn('user_id', $people->pluck('user_id'))->get()->each->delete();
            foreach ($people as $e) {
                $line = PayrollLine::firstOrNew(['payroll_run_id' => $run->id, 'user_id' => $e->user_id]);
                self::computeLine($line, $e, $ctx);
            }
        });
    }

    /** Recalculate one person's line in a draft (after a bonus is added, say). */
    public static function rebuildLine(PayrollLine $line): void
    {
        $run = $line->run;
        self::assertStatus($run, ['draft']);
        $e = Employee::with('user')->where('user_id', $line->user_id)->first();
        if (! $e || ! self::eligible($run->period)->contains('id', $e->id)) {
            $line->delete();

            return;
        }
        self::computeLine($line, $e, self::context($run->period->copy()->startOfMonth(), collect([$e])));
    }

    /** What a run's lines need, computed once for everyone. @param Collection<int, Employee> $people @return array<string, mixed> */
    private static function context(Carbon $period, Collection $people): array
    {
        $users = $people->map->user->filter()->values();
        $to = $period->copy()->endOfMonth();
        // A weekend or holiday next to the month's edge is charged when the working days around it are unpaid,
        // so attendance and leave are read a little beyond the month.
        [$wideFrom, $wideTo] = [$period->copy()->subDays(self::BRIDGE_REACH), $to->copy()->addDays(self::BRIDGE_REACH)];

        return [
            'period' => $period,
            'settings' => self::settings(),
            'days' => $users->isEmpty() ? [] : Attendance::days($users, $wideFrom, $wideTo),
            'collected' => self::collected($period, $to),
            'unpaid' => LeaveRequest::with('type:id,is_paid,unit')->whereIn('user_id', $users->pluck('id'))->where('status', 'approved')
                ->whereHas('type', fn ($q) => $q->where('is_paid', false)->where(fn ($q) => $q->whereNull('unit')->orWhere('unit', 'day')))
                ->whereDate('starts_on', '<=', $wideTo)->whereDate('ends_on', '>=', $wideFrom)->get()->groupBy('user_id'),
            'adjustments' => PayrollAdjustment::whereIn('user_id', $users->pluck('id'))->whereDate('period', $period)->orderBy('id')->get()->groupBy('user_id'),
            'advances' => Advance::posted()->where('kind', 'salary_advance')->whereIn('user_id', $users->pluck('id'))->orderBy('date')->orderBy('id')->get()->groupBy('user_id'),
        ];
    }

    /** @param array<string, mixed> $ctx */
    private static function computeLine(PayrollLine $line, Employee $e, array $ctx): void
    {
        /** @var Carbon $period */
        $period = $ctx['period'];
        $s = $ctx['settings'];
        $user = $e->user;
        $from = $period->copy();
        $to = $period->copy()->endOfMonth();

        $currency = $e->pay_currency ?: config('payroll.currency');
        $fx = $currency === config('payroll.currency') ? 1.0 : Expenses::rate($currency, $to->copy()->min(today()));
        $baseUsd = round((float) $e->base_salary / $fx, 2);
        $allowUsd = round((float) $e->allowances / $fx, 2);

        $hire = $e->hire_date?->toDateString();
        $last = $e->end_date?->toDateString();
        $inService = fn (string $d) => (! $hire || $d >= $hire) && (! $last || $d <= $last);
        $workDates = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            if (Schedule::isWorkDay($user, $d)) {
                $workDates[] = $d->toDateString();
            }
        }
        $employed = array_values(array_filter($workDates, $inService));
        $work = count($workDates);
        // Salary for the days in service: the whole month is the whole salary; otherwise calendar days ÷ 30.
        $start = $hire && $hire > $from->toDateString() ? Carbon::parse($hire) : $from->copy();
        $end = $last && $last < $to->toDateString() ? Carbon::parse($last) : $to->copy();
        $whole = $start->isSameDay($from) && $end->isSameDay($to);
        $served = $whole ? self::MONTH_DAYS : min(self::MONTH_DAYS, max(0, (int) $start->diffInDays($end) + 1));
        $factor = $served / self::MONTH_DAYS;
        $dayRate = ($baseUsd + $allowUsd) / self::MONTH_DAYS;
        $dayMinutes = self::DAY_MINUTES;

        $new = ! $line->exists;
        $line->fill([
            'employee_id' => $e->id, 'department_id' => $e->department_id, 'job_title' => $e->job_title,
            'base_salary' => $e->base_salary, 'allowances' => $e->allowances ?? 0, 'pay_currency' => $currency, 'fx_rate' => $fx,
            'work_days' => $work, 'employed_days' => $served, 'day_rate' => round($dayRate, 4), 'day_minutes' => $dayMinutes,
            'payout' => $e->payout(),
        ]);
        if ($new) {
            $method = in_array($e->pay_method, array_keys(config('payroll.payment_methods')), true) ? $e->pay_method : 'transfer';
            $line->payment_method = $method;
            $line->account_id = $s[$method.'_account_id'] ?? null;
        }
        $line->save();

        // What the system proposes, keyed like PayrollItem::key().
        $want = [];
        $put = function (string $kind, float $amount, array $extra = []) use (&$want) {
            [$label, $direction] = config("payroll.kinds.$kind");
            $item = ['kind' => $kind, 'direction' => $direction, 'label' => $extra['label'] ?? $label, 'amount' => round(max(0, $amount), 2)] + $extra;
            $want[$kind.':'.($extra['advance_id'] ?? $extra['adjustment_id'] ?? '')] = $item;
        };
        $prorated = $whole ? [] : ['quantity' => $served, 'meta' => ['served_days' => $served]];
        $put('base', $baseUsd * $factor, ['quantity' => $served, 'meta' => ['salary' => (float) $e->base_salary, 'currency' => $currency, 'fx' => $fx, 'served_days' => $whole ? null : $served]]);
        if ($allowUsd > 0) {
            $put('allowances', $allowUsd * $factor, $prorated);
        }
        foreach ($ctx['adjustments'][$e->user_id] ?? [] as $adj) {
            $put($adj->kind === 'bonus' ? 'bonus' : 'deduction', (float) $adj->amount, [
                'adjustment_id' => $adj->id, 'label' => ($adj->kind === 'bonus' ? 'مكافأة: ' : 'خصم: ').$adj->reason,
            ]);
        }
        if ((float) $e->commission_rate > 0) {
            $collected = (float) ($ctx['collected'][$e->user_id] ?? 0);
            $put('commission', $collected * (float) $e->commission_rate / 100, [
                'quantity' => round($collected, 2), 'rate' => (float) $e->commission_rate,
                'label' => 'عمولة المبيعات '.rtrim(rtrim(number_format((float) $e->commission_rate, 2), '0'), '.').'%',
            ]);
        }

        $days = collect($ctx['days'][$e->user_id] ?? [])->keyBy('date');
        $inEmployment = fn (string $d) => in_array($d, $employed, true);
        foreach (self::unpaidDays($user, $days, $ctx['unpaid'][$e->user_id] ?? collect(), $s, $inService, $from, $to, $served) as $kind => $n) {
            if ($n['days'] > 0) {
                $what = $kind === 'absence' ? 'غياب بلا إذن' : 'إجازة بدون أجر';
                $put($kind, $n['days'] * $dayRate, [
                    'quantity' => $n['days'], 'rate' => $dayRate, 'meta' => ['bridged' => $n['bridged']],
                    'label' => "$what (".self::daysWord($n['days']).($n['bridged'] ? '، منها '.self::daysWord($n['bridged'], 'عطلة') : '').')',
                ]);
            }
        }
        if ($s['deduct_lateness']) {
            $in = $days->filter(fn ($d) => $d['date'] >= $from->toDateString() && $d['date'] <= $to->toDateString() && $inEmployment($d['date']));
            $arrive = (int) $in->sum('late_minutes');
            $leave = (int) $in->sum('early_minutes');
            $late = $arrive + $leave;
            $covered = $late ? min($late, self::lateCovered($user, $period)) : 0;
            $minutes = $late - $covered;
            if ($minutes > 0) {
                $put('lateness', $minutes * $dayRate / $dayMinutes, [
                    'quantity' => $minutes, 'rate' => $dayRate / $dayMinutes, 'meta' => ['late' => $arrive, 'early' => $leave, 'covered' => $covered],
                    'label' => "التأخير ({$minutes} دقيقة)",
                ]);
            }
        }
        foreach ($ctx['advances'][$e->user_id] ?? [] as $adv) {
            /** @var Advance $adv */
            if ($adv->repayStart()->gt($period) || ($take = $adv->nextDeduction()) <= 0) {
                continue;
            }
            $put('advance', $take / max((float) $adv->fx_rate, 0.000001), [
                'advance_id' => $adv->id, 'meta' => ['amount' => $take, 'currency' => $adv->currency, 'balance' => $adv->balance()],
                'label' => ($adv->repay_mode === 'instalments' && $adv->instalments > 1 ? 'قسط سلفة ' : 'سلفة ').$adv->number,
            ]);
        }

        $have = $line->items()->get()->keyBy(fn (PayrollItem $i) => $i->key());
        foreach ($want as $key => $attrs) {
            $item = $have->pull($key);
            if ($item && $item->edited) {
                $item->update(['suggested' => $attrs['amount'], 'label' => $attrs['label']]);

                continue;
            }
            $attrs += ['quantity' => null, 'rate' => null, 'meta' => null, 'advance_id' => null, 'adjustment_id' => null];
            $item ? $item->update($attrs + ['suggested' => null]) : $line->items()->create($attrs);
        }
        // What is no longer proposed goes, unless someone decided it by hand.
        $have->reject->edited->each->delete();
    }

    /**
     * Unpaid days in the month: working days of unexcused absence or unpaid (day) leave, plus the weekends and
     * holidays sitting between two such days (Thursday + Sunday off unpaid = 4 days). Each bridged day goes with
     * the unpaid day before it. Never more than 30 days or the days in service.
     *
     * @param  Collection<string, array<string, mixed>>  $days  Attendance::days keyed by date
     * @param  Collection<int, LeaveRequest>  $leaves  approved unpaid day leave
     * @param  array<string, mixed>  $s  settings
     * @return array{absence: array{days: int, bridged: int}, unpaid_leave: array{days: int, bridged: int}}
     */
    private static function unpaidDays(User $user, Collection $days, Collection $leaves, array $s, callable $inService, Carbon $from, Carbon $to, int $served): array
    {
        $out = ['absence' => ['days' => 0, 'bridged' => 0], 'unpaid_leave' => ['days' => 0, 'bridged' => 0]];
        // What a date is: 'absence' | 'unpaid_leave' | null (worked, paid leave, or not counted).
        $kindOf = function (string $d) use ($days, $leaves, $s, $inService) {
            if (! $inService($d)) {
                return null;
            }
            if ($s['deduct_unpaid_leave'] && $leaves->contains(fn ($l) => $l->starts_on->toDateString() <= $d && $l->ends_on->toDateString() >= $d)) {
                return 'unpaid_leave';
            }

            return $s['deduct_absence'] && ($days[$d]['absent'] ?? false) ? 'absence' : null;
        };
        $neighbour = function (Carbon $d, int $step) use ($user) {
            for ($i = 0, $x = $d->copy()->addDays($step); $i < self::BRIDGE_REACH; $i++, $x->addDays($step)) {
                if (Schedule::isWorkDay($user, $x)) {
                    return $x->toDateString();
                }
            }

            return null;
        };
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $date = $d->toDateString();
            if (Schedule::isWorkDay($user, $d)) {
                if ($k = $kindOf($date)) {
                    $out[$k]['days']++;
                }

                continue;
            }
            if (! $inService($date)) {
                continue;
            }
            $before = $neighbour($d, -1);
            $after = $neighbour($d, 1);
            if ($before && $after && ($k = $kindOf($before)) && $kindOf($after)) {
                $out[$k]['days']++;
                $out[$k]['bridged']++;
            }
        }
        // The cap: bridged days give way first, then absence.
        $over = $out['absence']['days'] + $out['unpaid_leave']['days'] - min(self::MONTH_DAYS, $served);
        foreach (['absence', 'unpaid_leave'] as $k) {
            $cut = min(max(0, $over), $out[$k]['bridged']);
            $out[$k]['days'] -= $cut;
            $out[$k]['bridged'] -= $cut;
            $over -= $cut;
        }
        foreach (['absence', 'unpaid_leave'] as $k) {
            $cut = min(max(0, $over), $out[$k]['days']);
            $out[$k]['days'] -= $cut;
            $over -= $cut;
        }

        return $out;
    }

    private static function daysWord(int $n, string $noun = 'يوم'): string
    {
        $plural = $noun === 'يوم' ? 'أيام' : 'أيام عطلة';

        return match (true) {
            $n === 1 => $noun === 'يوم' ? 'يوم' : 'يوم عطلة',
            $n === 2 => $noun === 'يوم' ? 'يومان' : 'يوما عطلة',
            $n <= 10 => "$n $plural",
            default => "$n ".($noun === 'يوم' ? 'يوماً' : 'يوم عطلة'),
        };
    }

    /** Late + early minutes the monthly permission balance still covers (HR policy «deduct lateness from the balance»). */
    private static function lateCovered(User $user, Carbon $period): int
    {
        if (! Schedule::policy()['deduct_lateness']) {
            return 0;
        }
        $minutes = 0;
        foreach (Leaves::balances($user, $period->copy()->endOfMonth()->min(today())) as $b) {
            if (! ($b['late'] ?? 0) || $b['allowance'] === null) {
                continue;
            }
            $room = max(0.0, $b['allowance'] - ($b['used'] - $b['late']));
            $covered = min($b['late'], $room);
            $minutes += (int) round($b['unit'] === 'hour' ? $covered * 60 : $covered * Schedule::forDate($period)->dayMinutes());
        }

        return $minutes;
    }

    /**
     * Money actually collected in a period per responsible person, in USD: receipts allocated to an invoice count for
     * the owner of its contract (else the client's owner); the unallocated part and refunds go to the client's owner.
     *
     * @return array<int, float> user_id => USD
     */
    public static function collected(CarbonInterface $from, CarbonInterface $to): array
    {
        $out = [];
        $add = function (?int $userId, float $usd) use (&$out) {
            if ($userId) {
                $out[$userId] = round(($out[$userId] ?? 0) + $usd, 2);
            }
        };
        Payment::posted()->with(['client:id,owner_id', 'allocations.invoice.contract:id,owner_id'])
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()
            ->each(function (Payment $p) use ($add) {
                $rate = max((float) $p->fx_rate, 0.000001);
                $owner = $p->client?->owner_id;
                if (! $p->isReceipt()) {
                    $add($owner, -(float) $p->amount / $rate);

                    return;
                }
                $used = 0.0;
                foreach ($p->allocations as $a) {
                    $add($a->invoice?->contract?->owner_id ?? $owner, (float) $a->payment_amount / $rate);
                    $used += (float) $a->payment_amount;
                }
                if ((float) $p->amount - $used > 0.004) {
                    $add($owner, ((float) $p->amount - $used) / $rate);
                }
            });

        return $out;
    }

    // ── Edits while a draft ──────────────────────────────────────────

    /** Change an amount by hand (kept by recalculations until reset). */
    public static function editItem(PayrollItem $item, float $amount, ?string $note, User $by): void
    {
        self::assertStatus($item->line->run, ['draft']);
        $amount = round(max(0, $amount), 2);
        if ($item->kind === 'advance' && $item->advance) {
            $max = round($item->advance->balance() / max((float) $item->advance->fx_rate, 0.000001), 2);
            if ($amount > $max + 0.009) {
                throw ValidationException::withMessages(['amount' => "المتبقي من السلفة يعادل {$max} USD."]);
            }
        }
        $item->update([
            'suggested' => $item->edited ? $item->suggested : $item->amount,
            'amount' => $amount, 'note' => $note, 'edited' => true, 'edited_by' => $by->id,
        ]);
        ActivityLogger::log('payroll.item_edited', $item->line->run, "تعديل «{$item->label}» لـ ".($item->line->user?->name ?? '—'), ['amount' => $amount]);
    }

    /** Back to what the system calculates. */
    public static function resetItem(PayrollItem $item): void
    {
        $line = $item->line;
        self::assertStatus($line->run, ['draft']);
        $item->update(['edited' => false, 'note' => null, 'edited_by' => null]);
        self::rebuildLine($line);
    }

    /** @param array<string, mixed> $data payment_method, account_id, note */
    public static function updateLine(PayrollLine $line, array $data): void
    {
        self::assertStatus($line->run, ['draft', 'review', 'approved']);
        if ($line->isDelivered()) {
            throw ValidationException::withMessages(['line' => 'سُلِّم هذا الراتب؛ تراجع عن التسليم أولاً.']);
        }
        if (! empty($data['account_id']) && ! Account::where('is_active', true)->whereKey($data['account_id'])->exists()) {
            throw ValidationException::withMessages(['account_id' => 'الحساب غير متاح.']);
        }
        // A new method brings its default account unless one is chosen at the same time.
        if (isset($data['payment_method']) && $data['payment_method'] !== $line->payment_method && ! array_key_exists('account_id', $data)) {
            $data['account_id'] = self::settings()[$data['payment_method'].'_account_id'] ?? $line->account_id;
        }
        $line->update(collect($data)->only('payment_method', 'account_id', 'note')->all());
    }

    // ── Bonuses and one-off deductions ───────────────────────────────

    /** Payroll preparers, or the person's manager (direct, team leader, department head) for a bonus. */
    public static function canAdjust(User $by, int $userId): bool
    {
        if ($by->id === $userId && ! $by->is_super_admin) {
            return false;
        }

        return $by->hasPermission('payroll.prepare') || Employee::managedUserIds($by)->contains($userId);
    }

    /** @param array{user_id: int, month: string, kind: string, amount: float, reason: string} $data */
    public static function addAdjustment(array $data, User $by): PayrollAdjustment
    {
        $period = self::period($data['month']);
        if (! self::canAdjust($by, (int) $data['user_id'])) {
            abort(403);
        }
        if ($data['kind'] !== 'bonus' && ! $by->hasPermission('payroll.prepare')) {
            abort(403, 'الخصم من صلاحية معدّ الكشف.');
        }
        self::assertOpenMonth($period);
        $adj = PayrollAdjustment::create([
            'user_id' => $data['user_id'], 'period' => $period->toDateString(), 'kind' => $data['kind'],
            'amount' => round((float) $data['amount'], 2), 'reason' => $data['reason'], 'created_by' => $by->id,
        ]);
        ActivityLogger::log('payroll.adjustment_added', $adj->user, ($adj->kind === 'bonus' ? 'مكافأة ' : 'خصم ')."{$adj->amount} USD لشهر {$period->format('Y-m')}: {$adj->reason}");
        self::refreshPerson($adj->user_id, $period);
        // A manager's bonus reaches whoever prepares payroll.
        if (! $by->hasPermission('payroll.prepare')) {
            self::notify(self::holders('payroll.prepare', $by), 'payroll.bonus_added', "مكافأة مقترحة لـ {$adj->user?->name}",
                "{$by->name}: {$adj->amount} USD لشهر {$period->format('Y-m')} — {$adj->reason}", self::runUrl($period));
        }

        return $adj;
    }

    public static function deleteAdjustment(PayrollAdjustment $adj, User $by): void
    {
        if (! ($by->hasPermission('payroll.prepare') || ((int) $adj->created_by === $by->id && self::canAdjust($by, $adj->user_id)))) {
            abort(403);
        }
        self::assertOpenMonth($adj->period);
        PayrollItem::where('adjustment_id', $adj->id)->delete();
        $adj->delete();
        ActivityLogger::log('payroll.adjustment_deleted', $adj->user, "حذف {$adj->reason} ({$adj->amount} USD)");
        self::refreshPerson($adj->user_id, $adj->period);
    }

    private static function assertOpenMonth(CarbonInterface $period): void
    {
        $run = PayrollRun::whereDate('period', $period->copy()->startOfMonth())->first();
        if ($run && ! $run->isDraft()) {
            throw ValidationException::withMessages(['month' => "كشف {$run->month()} ".config("payroll.statuses.{$run->status}").'؛ أعده إلى مسودة أولاً.']);
        }
    }

    private static function refreshPerson(int $userId, CarbonInterface $period): void
    {
        $line = PayrollLine::whereHas('run', fn ($q) => $q->whereDate('period', $period->copy()->startOfMonth())->where('status', 'draft'))
            ->where('user_id', $userId)->first();
        $line && self::rebuildLine($line);
    }

    // ── Workflow ──────────────────────────────────────────────────────

    // Each step re-reads the run under a row lock before checking its status (RowLock): a double click or two
    // people at once run the step once; the second gets «الكشف …» from assertStatus.

    public static function submit(PayrollRun $run, User $by): void
    {
        RowLock::run($run, function () use ($run, $by) {
            self::assertStatus($run, ['draft']);
            $run->load('lines.items', 'lines.user:id,name');
            if ($run->lines->isEmpty()) {
                throw ValidationException::withMessages(['run' => 'لا أحد في الكشف.']);
            }
            if ($neg = $run->lines->first(fn (PayrollLine $l) => $l->net() < 0)) {
                throw ValidationException::withMessages(['run' => "صافي {$neg->user?->name} سالب؛ عدّل الخصومات أو قسط السلفة."]);
            }
            $run->forceFill(['status' => 'review', 'submitted_by' => $by->id, 'submitted_at' => now(), 'return_note' => null])->save();
            ActivityLogger::log('payroll.submitted', $run, "إرسال {$run->label()} للاعتماد");
            self::notify(self::holders('payroll.approve', $by), 'payroll.submitted', "{$run->label()} بانتظار اعتمادك",
                'الصافي '.number_format(self::totals($run)['net'], 2).' USD لـ '.$run->lines->count().' موظفين', self::runUrl($run->period));
        });
    }

    public static function approve(PayrollRun $run, User $by): void
    {
        RowLock::run($run, function () use ($run, $by) {
            self::assertStatus($run, ['review']);
            $run->forceFill(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()])->save();
            ActivityLogger::log('payroll.approved', $run, "اعتماد {$run->label()}");
            self::notify(self::holders('payroll.pay', $by), 'payroll.approved', "{$run->label()} معتمد وجاهز للتسليم",
                'الصافي '.number_format(self::totals($run)['net'], 2).' USD', self::runUrl($run->period));
        });
    }

    /** Back to draft (from review or approved) with a reason, to fix something. */
    public static function reopen(PayrollRun $run, User $by, string $note): void
    {
        RowLock::run($run, function () use ($run, $by, $note) {
            self::assertStatus($run, ['review', 'approved']);
            if ($run->lines()->whereNotNull('delivered_at')->exists()) {
                throw ValidationException::withMessages(['run' => 'سُلِّمت رواتب من هذا الكشف؛ تراجع عن تسليمها أولاً.']);
            }
            $run->forceFill(['status' => 'draft', 'approved_by' => null, 'approved_at' => null, 'return_note' => $note])->save();
            ActivityLogger::log('payroll.reopened', $run, "إعادة {$run->label()} إلى مسودة: $note");
            $to = User::whereIn('id', array_filter([$run->submitted_by, $run->created_by]))->where('id', '!=', $by->id)->get();
            self::notify($to, 'payroll.returned', "أُعيد {$run->label()} إلى مسودة", $note, self::runUrl($run->period));
        });
    }

    /**
     * Hand one person's salary over (an approved run): cash against the payslip they sign, or a transfer. The proof
     * (photo of the signed payslip or of the transfer receipt) is required and is kept on the line's expense in
     * finance. This closes the line: its expense is booked (approved, «رواتب وأجور», on the company) and its
     * advance instalments are recorded on the advances. The run is paid once every line with pay is handed over.
     *
     * @param  array{date: string, payment_method: string, account_id: int, note?: ?string}  $data
     */
    public static function deliver(PayrollLine $line, User $by, array $data, UploadedFile $proof): void
    {
        $date = Carbon::parse($data['date'])->startOfDay();
        if ($date->isAfter(today())) {
            throw ValidationException::withMessages(['date' => 'لا يُسجَّل التسليم بتاريخ مستقبلي.']);
        }
        $acc = Account::where('is_active', true)->find($data['account_id']);
        if (! $acc) {
            throw ValidationException::withMessages(['account_id' => 'اختر الحساب الذي صُرف منه الراتب.']);
        }

        DB::transaction(function () use ($line, $by, $data, $date, $acc, $proof) {
            // Run first, then the line (always this order): one handover per line, and the run closes once.
            $run = $line->run;
            RowLock::refresh($run, $line);
            $line->setRelation('run', $run);
            self::assertStatus($run, ['approved']);
            $line->load('items.advance', 'user:id,name');
            if ($line->isDelivered()) {
                throw ValidationException::withMessages(['line' => "سُلِّم راتب {$line->user?->name} من قبل."]);
            }
            if ($line->net() <= 0) {
                throw ValidationException::withMessages(['line' => 'لا صافي يُسلَّم لهذا الموظف.']);
            }
            $line->forceFill(['payment_method' => $data['payment_method'], 'account_id' => $acc->id])->save();
            $rate = Expenses::rate($acc->currency, $date);
            $e = new Expense([
                'date' => $date->toDateString(), 'category_id' => self::expenseCategory()->id,
                'description' => "راتب {$line->user?->name} — {$run->label()}".(! empty($data['note']) ? " ({$data['note']})" : ''),
                'amount' => round($line->net() * $rate, 2), 'currency' => $acc->currency, 'fx_rate' => $rate, 'paid_by' => 'account', 'account_id' => $acc->id,
                'payroll_run_id' => $run->id, 'user_id' => $by->id, 'created_by' => $by->id,
            ]);
            $e->number = NumberSequencer::next('expense');
            $e->status = 'approved';
            $e->forceFill(['decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => 'تسليم راتب من كشف الرواتب'])->save();
            ActivityLogger::log('finance.expense_created', $e, "مصروف {$e->number} من {$run->label()}: {$e->amount} {$e->currency}");

            foreach ($line->items->where('kind', 'advance')->where('amount', '>', 0) as $item) {
                $adv = $item->advance;
                if (! $adv || ! $adv->isPosted()) {
                    continue;
                }
                $amount = min($adv->balance(), round((float) $item->amount * (float) $adv->fx_rate, 2));
                if ($amount > 0) {
                    AdvanceReturn::create([
                        'advance_id' => $adv->id, 'payroll_item_id' => $item->id, 'account_id' => null, 'date' => $date->toDateString(),
                        'amount' => $amount, 'notes' => "خصم من {$run->label()}", 'created_by' => $by->id,
                    ]);
                }
            }
            $line->forceFill(['delivered_on' => $date->toDateString(), 'delivered_at' => now(), 'delivered_by' => $by->id, 'expense_id' => $e->id])->save();
            // The proof lives with the expense in finance (on the connected cloud storage); no storage = nothing is saved.
            Attachments::store($e, $proof, $by);
            ActivityLogger::log('payroll.delivered', $run, "تسليم راتب {$line->user?->name} ({$line->net()} USD) ".config("payroll.payment_methods.{$line->payment_method}"));
            self::closeIfDone($run, $by);
        });
    }

    /** Undo a handover entered by mistake: its expense is cancelled (the proof stays on it) and the advance deductions removed. */
    public static function undeliver(PayrollLine $line, User $by, string $reason): void
    {
        DB::transaction(function () use ($line, $by, $reason) {
            $run = $line->run;
            RowLock::refresh($run, $line);
            $line->setRelation('run', $run);
            self::assertStatus($run, ['approved', 'paid']);
            if (! $line->isDelivered()) {
                throw ValidationException::withMessages(['line' => 'لم يُسلَّم هذا الراتب بعد.']);
            }
            if ($e = $line->expense()->where('status', 'approved')->first()) {
                $e->forceFill(['status' => 'cancelled', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $reason])->save();
                ActivityLogger::log('finance.expense_cancelled', $e, "إلغاء المصروف {$e->number} مع التراجع عن تسليم راتب");
            }
            AdvanceReturn::whereIn('payroll_item_id', $line->items()->select('id'))->delete();
            $line->forceFill(['delivered_on' => null, 'delivered_at' => null, 'delivered_by' => null, 'expense_id' => null])->save();
            if ($run->status === 'paid') {
                $run->forceFill(['status' => 'approved', 'paid_by' => null, 'paid_at' => null, 'paid_on' => null])->save();
            }
            ActivityLogger::log('payroll.undelivered', $run, "التراجع عن تسليم راتب {$line->user?->name}: $reason");
        });
    }

    /** Paid once nobody is left to hand over to. */
    private static function closeIfDone(PayrollRun $run, User $by): void
    {
        $lines = $run->lines()->with('items')->get();
        if ($lines->contains(fn (PayrollLine $l) => $l->awaitsDelivery())) {
            return;
        }
        $run->forceFill(['status' => 'paid', 'paid_by' => $by->id, 'paid_at' => now(), 'paid_on' => $lines->max('delivered_on') ?? today()])->save();
        ActivityLogger::log('payroll.paid', $run, "اكتمل تسليم {$run->label()}: ".number_format(self::totals($run)['net'], 2).' USD');
    }

    /** Handover progress of a run. @return array{done: int, total: int, delivered: float} */
    public static function delivery(PayrollRun $run): array
    {
        $run->loadMissing('lines.items');
        $due = $run->lines->filter(fn (PayrollLine $l) => $l->net() > 0);

        return [
            'done' => $due->filter->isDelivered()->count(),
            'total' => $due->count(),
            'delivered' => round($due->filter->isDelivered()->sum(fn ($l) => $l->net()), 2),
        ];
    }

    /** A month is closed once its payroll is approved: attendance and leave in it no longer change. */
    public static function monthClosed(CarbonInterface|string $date): bool
    {
        return PayrollRun::whereDate('period', Carbon::parse($date)->startOfMonth())->whereIn('status', ['approved', 'paid'])->exists();
    }

    public static function assertMonthOpen(CarbonInterface|string $date, string $field = 'date'): void
    {
        if (self::monthClosed($date)) {
            throw ValidationException::withMessages([$field => 'اعتُمد كشف رواتب '.Carbon::parse($date)->format('Y-m').' فأُقفل الشهر: لا تعديل على حضوره وإجازاته إلا بإعادة الكشف إلى مسودة.']);
        }
    }

    public static function delete(PayrollRun $run): void
    {
        self::assertStatus($run, ['draft']);
        $run->delete();
        ActivityLogger::log('payroll.deleted', null, "حذف مسودة {$run->label()}");
    }

    // ── Reading ───────────────────────────────────────────────────────

    /** @return array{earnings: float, deductions: float, net: float, people: int, by_kind: array<string, float>} */
    public static function totals(PayrollRun $run): array
    {
        $run->loadMissing('lines.items');
        $items = $run->lines->flatMap->items;

        return [
            'earnings' => round($run->lines->sum(fn ($l) => $l->earnings()), 2),
            'deductions' => round($run->lines->sum(fn ($l) => $l->deductions()), 2),
            'net' => round($run->lines->sum(fn ($l) => $l->net()), 2),
            'people' => $run->lines->count(),
            'by_kind' => $items->groupBy('kind')->map(fn ($g) => round((float) $g->sum('amount'), 2))->all(),
        ];
    }

    private static function runUrl(CarbonInterface $period): string
    {
        return '/hr/payroll/'.$period->format('Y-m');
    }

    /** @param list<string> $allowed */
    private static function assertStatus(PayrollRun $run, array $allowed): void
    {
        if (! in_array($run->status, $allowed, true)) {
            throw ValidationException::withMessages(['run' => "الكشف ".config("payroll.statuses.{$run->status}").'؛ لا يمكن هذا الإجراء الآن.']);
        }
    }

    /** Active people holding a permission, without $except. @return Collection<int, User> */
    public static function holders(string $permission, ?User $except = null): Collection
    {
        return User::where('is_active', true)->where('is_guest', false)->get()
            ->filter(fn (User $u) => $u->hasPermission($permission) && $u->id !== $except?->id)->values();
    }

    /** @param iterable<User> $users */
    public static function notify(iterable $users, string $kind, string $title, string $body, string $url): void
    {
        foreach ($users as $u) {
            $u->notify(new TaskNotification(['kind' => $kind, 'title' => $title, 'body' => $body, 'url' => $url]));
        }
    }
}
