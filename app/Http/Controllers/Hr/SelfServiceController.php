<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AdvanceRequest;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\WorkLog;
use App\Services\Hr\AdvanceRequests;
use App\Services\Hr\Attendance;
use App\Services\Hr\Leaves;
use App\Services\Hr\Payroll;
use App\Services\Hr\WorkLogs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Every staff member's own attendance, leave and daily work log. */
class SelfServiceController extends Controller
{
    public function attendance(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        // Contractors keep no hours: no attendance, leave or lateness pages.
        if (! $user->keepsHours()) {
            return redirect('/my-work');
        }
        // Staff see the month still open: once its payroll is approved the month is closed and leaves this page.
        $months = self::openMonths();
        $month = self::month($request->query('month'));
        if (! in_array($month->format('Y-m'), $months, true)) {
            $month = Carbon::parse($months[0].'-01');
        }
        $days = Attendance::days(collect([$user]), $month->copy()->startOfMonth(), $month->copy()->endOfMonth()->min(today()))[$user->id] ?? [];
        $open = Attendance::open($user);

        return Inertia::render('self/Attendance', [
            'month' => $month->format('Y-m'),
            'months' => $months,
            'days' => array_values(array_reverse($days)),
            'totals' => Attendance::totals($days),
            'open' => $open?->check_in_at->toIso8601String(),
            'today_minutes' => Attendance::todayMinutes($user),
            'privacy_ack' => (bool) $user->privacy_ack_at,
            'settings' => Attendance::settings(),
        ]);
    }

    public function checkIn(Request $request): RedirectResponse|JsonResponse
    {
        Attendance::checkIn($request->user(), $request->ip(), $request->only('lat', 'lng', 'accuracy'));

        return $request->wantsJson() ? response()->json(['ok' => true]) : back()->with('success', 'سُجّل حضورك. يوماً موفقاً!');
    }

    public function checkOut(Request $request): RedirectResponse|JsonResponse
    {
        Attendance::checkOut($request->user(), $request->ip(), $request->only('lat', 'lng', 'accuracy'));

        return $request->wantsJson() ? response()->json(['ok' => true]) : back()->with('success', 'سُجّل انصرافك.');
    }

    public function leave(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user->keepsHours()) {
            return redirect('/my-work');
        }
        $on = self::month($request->query('month'));
        $on = $on->isSameMonth(today()) ? today() : $on->endOfMonth();

        return Inertia::render('self/Leave', [
            'month' => $on->format('Y-m'),
            'balances' => Leaves::balances($user, $on),
            'requests' => LeaveRequest::with(['type:id,name,color', 'decider:id,name'])->where('user_id', $user->id)->latest('starts_on')->limit(100)->get()
                ->map(fn (LeaveRequest $r) => self::row($r) + ['can_cancel' => $r->status === 'pending' || ($r->status === 'approved' && $r->starts_on->gt(today()))]),
            'types' => LeaveType::where('is_active', true)->orderBy('sort')->get(['id', 'name', 'color', 'days_per_year', 'period', 'unit']),
            'privacy_ack' => (bool) $user->privacy_ack_at,
            'statuses' => self::statuses(),
        ]);
    }

    /** How many payroll days an unpaid leave will cost (weekends between unpaid days count). */
    public function leavePreview(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate(['leave_type_id' => ['required', 'exists:leave_types,id'], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on']]);
        if (Carbon::parse($data['starts_on'])->diffInDays(Carbon::parse($data['ends_on'])) > 120) {
            return response()->json(null);
        }

        return response()->json(Leaves::unpaidCharge($request->user(), LeaveType::findOrFail($data['leave_type_id']), $data['starts_on'], $data['ends_on']));
    }

    public function storeLeave(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        Leaves::request($request->user(), $data, $request->user());

        return back()->with('success', 'أُرسل طلب الإجازة للاعتماد.');
    }

    public function cancelLeave(Request $request, LeaveRequest $leave): RedirectResponse
    {
        Leaves::cancel($leave, $request->user());

        return back()->with('success', 'أُلغي الطلب.');
    }

    /** My salary advances (and requests, when payroll allows them). */
    public function advances(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        // Staff see no financial records; the page exists only to request an advance when that is switched on.
        if (! $user->keepsHours() || ! AdvanceRequests::enabled()) {
            return redirect('/self/attendance');
        }

        return Inertia::render('self/Advances', [
            'requests' => AdvanceRequest::with('decider:id,name')->where('user_id', $user->id)->latest()->limit(50)->get()->map(fn (AdvanceRequest $r) => [
                ...$r->only('id', 'reason', 'repay_mode', 'instalments', 'status', 'decision_note'), 'amount' => (float) $r->amount,
                'created_at' => $r->created_at->toIso8601String(), 'decider' => $r->decider?->name,
            ]),
            'enabled' => AdvanceRequests::enabled(),
            'repay_modes' => config('payroll.repay_modes'),
        ]);
    }

    public function storeAdvanceRequest(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'reason' => ['nullable', 'string', 'max:500'],
            'repay_mode' => ['required', 'in:once,instalments'],
            'instalments' => ['nullable', 'integer', 'between:2,24'],
        ]);
        AdvanceRequests::request($request->user(), $data);

        return back()->with('success', 'أُرسل طلب السلفة.');
    }

    public function cancelAdvanceRequest(Request $request, AdvanceRequest $advanceRequest): RedirectResponse
    {
        AdvanceRequests::cancel($advanceRequest, $request->user());

        return back()->with('success', 'سُحب الطلب.');
    }

    public function workLog(Request $request): Response
    {
        $user = $request->user();
        $date = Carbon::parse($request->query('date') ?: today())->min(today())->toDateString();
        $log = WorkLog::with('rater:id,name')->where('user_id', $user->id)->whereDate('date', $date)->first();

        return Inertia::render('self/WorkLog', [
            'date' => $date,
            'log' => $log ? self::log($log) : null,
            'entries' => WorkLogs::entries($user->id, $date),
            'draft' => $log ? '' : WorkLogs::draft($user->id, $date),
            'recent' => WorkLog::with('rater:id,name')->where('user_id', $user->id)->latest('date')->limit(14)->get()->map(fn ($l) => self::log($l)),
        ]);
    }

    public function saveWorkLog(Request $request): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date'], 'summary' => ['required', 'string', 'max:5000'], 'blockers' => ['nullable', 'string', 'max:2000']]);
        WorkLogs::save($request->user(), $data['date'], $data['summary'], $data['blockers'] ?? null);

        return back()->with('success', 'حُفظ سجل اليوم.');
    }

    /** @return array<string, mixed> */
    public static function row(LeaveRequest $r): array
    {
        return [
            ...$r->only('id', 'user_id', 'half_day', 'half_part', 'days', 'minutes', 'start_time', 'end_time', 'reason', 'status', 'decision_note'),
            'starts_on' => $r->starts_on->toDateString(), 'ends_on' => $r->ends_on->toDateString(),
            'type' => $r->type?->name, 'color' => $r->type?->color, 'decider' => $r->decider?->name,
            'decided_at' => $r->decided_at?->toIso8601String(), 'created_at' => $r->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function log(WorkLog $l): array
    {
        return [
            ...$l->only('id', 'user_id', 'summary', 'blockers', 'rating', 'rating_note'),
            'date' => $l->date->toDateString(), 'rater' => $l->rater?->name, 'rated_at' => $l->rated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, string> */
    public static function statuses(): array
    {
        return ['pending' => 'بانتظار الاعتماد', 'approved' => 'معتمدة', 'rejected' => 'مرفوضة', 'cancelled' => 'ملغاة'];
    }

    /** Months a person may still look at: this month, and last month until its payroll is approved. @return list<string> newest first */
    public static function openMonths(): array
    {
        $now = today()->startOfMonth();
        $last = $now->copy()->subMonthNoOverflow();

        return array_values(array_filter([$now->format('Y-m'), Payroll::monthClosed($last) ? null : $last->format('Y-m')]));
    }

    public static function month(?string $m): Carbon
    {
        $d = $m && preg_match('/^\d{4}-\d{2}$/', $m) ? Carbon::createFromFormat('Y-m-d', "$m-01") : today()->startOfMonth();

        return $d->startOfMonth()->min(today()->startOfMonth());
    }
}
