<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\WorkLog;
use App\Services\Hr\Attendance;
use App\Services\Hr\Leaves;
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
        $month = self::month($request->query('month'));
        $days = Attendance::days(collect([$user]), $month->copy()->startOfMonth(), $month->copy()->endOfMonth()->min(today()))[$user->id] ?? [];
        $open = Attendance::open($user);

        return Inertia::render('self/Attendance', [
            'month' => $month->format('Y-m'),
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

    public function storeLeave(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date'],
            'half_day' => ['boolean'],
            'half_part' => ['nullable', 'in:start,end,time'],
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

    public static function month(?string $m): Carbon
    {
        $d = $m && preg_match('/^\d{4}-\d{2}$/', $m) ? Carbon::createFromFormat('Y-m-d', "$m-01") : today()->startOfMonth();

        return $d->startOfMonth()->min(today()->startOfMonth());
    }
}
