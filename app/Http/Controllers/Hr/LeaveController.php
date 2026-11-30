<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\LeaveAllowance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Hr\Employees;
use App\Services\Hr\Leaves;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Team leave: requests to decide, the absence calendar, balances, leave types. */
class LeaveController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermission('hr.view') || $user->hasPermission('hr.approve_leave'), 403);
        $people = Employees::visibleUsers($user, ['hr.view', 'hr.approve_leave'], true);
        $ids = $people->pluck('id');
        // The calendar may look ahead (planning), unlike the attendance pages.
        $m = (string) $request->query('month');
        $month = preg_match('/^\d{4}-\d{2}$/', $m) ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', "$m-01")->startOfDay() : today()->startOfMonth();
        $status = $request->query('status', 'pending');
        $year = (int) ($request->query('year') ?: today()->year);
        $focus = $request->integer('user') ? $people->firstWhere('id', $request->integer('user')) : null;

        $requests = LeaveRequest::with(['type:id,name,color', 'decider:id,name', 'user:id,name'])->whereIn('user_id', $ids)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($focus, fn ($q) => $q->where('user_id', $focus->id))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('starts_on')->limit(200)->get();
        $calendar = LeaveRequest::with(['type:id,name,color', 'user:id,name'])->whereIn('user_id', $ids)->whereIn('status', ['approved', 'pending'])
            ->whereDate('starts_on', '<=', $month->copy()->endOfMonth())->whereDate('ends_on', '>=', $month)->get();

        return Inertia::render('hr/Leaves', [
            'status' => $status,
            'month' => $month->format('Y-m'),
            'year' => $year,
            'people' => $people->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values(),
            'requests' => $requests->map(fn (LeaveRequest $r) => SelfServiceController::row($r) + [
                'name' => $r->user?->name, 'can_decide' => $r->status === 'pending' && Leaves::canDecide($user, $r),
                'can_cancel' => $r->status === 'approved' && Leaves::canDecide($user, $r),
            ]),
            'calendar' => $calendar->map(fn (LeaveRequest $r) => [
                'id' => $r->id, 'user_id' => $r->user_id, 'name' => $r->user?->name, 'type' => $r->type?->name, 'color' => $r->type?->color, 'pending' => $r->status === 'pending',
                'start' => $r->starts_on->toDateString(), 'end' => $r->ends_on->toDateString(), 'half_day' => $r->half_day,
            ]),
            'focus' => $focus ? ['id' => $focus->id, 'name' => $focus->name,
                'balances' => Leaves::balances($focus, $year === today()->year ? today() : \Illuminate\Support\Carbon::create($year, 12, 31)),
                'allowances' => LeaveAllowance::where('user_id', $focus->id)->where('year', $year)->pluck('days', 'leave_type_id')] : null,
            'pending_count' => LeaveRequest::whereIn('user_id', $ids)->where('status', 'pending')->get()->filter(fn ($r) => Leaves::canDecide($user, $r))->count(),
            'types' => LeaveType::orderBy('sort')->get(),
            'kinds' => ['vacation' => 'إجازة', 'sick' => 'مرضية', 'other' => 'أخرى'],
            'periods' => ['yearly' => 'سنوي', 'monthly' => 'شهري (لا يُرحَّل)'],
            'units' => ['day' => 'أيام', 'hour' => 'ساعات'],
            'statuses' => SelfServiceController::statuses(),
            'can' => ['manage' => $user->permissionScope('hr.edit') === 'all'],
        ]);
    }

    public function approve(Request $request, LeaveRequest $leave): RedirectResponse
    {
        Leaves::approve($leave, $request->user(), $request->input('note'));

        return back()->with('success', 'اعتُمدت الإجازة.');
    }

    public function reject(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $request->validate(['note' => ['required', 'string', 'max:1000']]);
        Leaves::reject($leave, $request->user(), $request->input('note'));

        return back()->with('success', 'رُفض الطلب.');
    }

    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        Leaves::cancel($leave, $request->user());

        return back()->with('success', 'أُلغيت الإجازة.');
    }

    public function storeType(Request $request): RedirectResponse
    {
        $this->guard($request);
        $t = LeaveType::create($this->type($request) + ['sort' => LeaveType::max('sort') + 1]);
        ActivityLogger::log('hr.leave_type_created', null, "إضافة نوع الإجازة {$t->name}");

        return back()->with('success', 'أُضيف نوع الإجازة.');
    }

    public function updateType(Request $request, LeaveType $type): RedirectResponse
    {
        $this->guard($request);
        $type->update($this->type($request));
        ActivityLogger::log('hr.leave_type_updated', null, "تعديل نوع الإجازة {$type->name}");

        return back()->with('success', 'حُفظ نوع الإجازة.');
    }

    /** Per-person yearly allowance; empty days = back to the type's default. */
    public function allowance(Request $request, User $user): RedirectResponse
    {
        $this->guard($request);
        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'days' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $key = ['user_id' => $user->id, 'leave_type_id' => $data['leave_type_id'], 'year' => $data['year']];
        ($data['days'] ?? null) === null
            ? LeaveAllowance::where($key)->delete()
            : LeaveAllowance::updateOrCreate($key, ['days' => $data['days'], 'note' => $data['note'] ?? null]);
        ActivityLogger::log('hr.leave_allowance', $user, "رصيد إجازة {$user->name} لسنة {$data['year']}", $data);

        return back()->with('success', 'حُفظ الرصيد.');
    }

    private function guard(Request $request): void
    {
        abort_unless($request->user()->permissionScope('hr.edit') === 'all', 403);
    }

    /** @return array<string, mixed> */
    private function type(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::in(['vacation', 'sick', 'other'])],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'days_per_year' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'period' => ['required', Rule::in(['yearly', 'monthly'])],
            'unit' => ['required', Rule::in(['day', 'hour'])],
            'counts_lateness' => ['boolean'],
            'is_paid' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
    }
}
