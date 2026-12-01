<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\HrChecklist;
use App\Models\Team;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Hr\Employees;
use App\Services\Storage\Attachments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The staff directory and HR records. */
class EmployeeController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        Employees::syncMissing();
        $f = $request->only('search', 'department', 'type', 'status');
        $status = $f['status'] ?? 'current';

        $rows = Employee::query()->visibleTo($user)
            ->with(['user:id,name,email,phone,is_active,last_login_at,last_seen_at', 'department:id,name', 'manager:id,name'])
            ->whereHas('user', fn ($q) => $q->where('is_guest', false))
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%"))
                ->orWhere('job_title', 'like', "%$s%")->orWhere('employee_no', 'like', "%$s%")))
            ->when($f['department'] ?? null, fn ($q, $d) => $q->where('department_id', $d))
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('employment_type', $t))
            ->when($status === 'current', fn ($q) => $q->where('status', '!=', 'left'))
            ->when(! in_array($status, ['current', 'all'], true), fn ($q) => $q->where('status', $status))
            ->get()
            ->sortBy(fn (Employee $e) => $e->user?->name)->values();

        $teams = Team::with('members:id')->get();

        return Inertia::render('hr/employees/Index', [
            'employees' => $rows->map(fn (Employee $e) => [
                ...$e->only('id', 'employee_no', 'job_title', 'employment_type', 'status', 'work_location'),
                'hire_date' => $e->hire_date?->toDateString(),
                'name' => $e->user?->name, 'email' => $e->user?->email, 'phone' => $e->user?->phone, 'online' => (bool) $e->user?->isOnline(),
                'department' => $e->department?->name, 'manager' => $e->manager?->name,
                'teams' => $teams->filter(fn (Team $t) => $t->leader_id === $e->user_id || $t->members->contains('id', $e->user_id))->pluck('name')->values(),
            ]),
            'counts' => [
                'current' => $rows->where('status', '!=', 'left')->count(),
                'onboarding' => $rows->where('status', 'onboarding')->count(),
                'freelancers' => $rows->where('employment_type', 'freelancer')->where('status', '!=', 'left')->count(),
            ],
            'departments' => Department::orderBy('sort')->orderBy('name')->get(['id', 'name']),
            'filters' => $f + ['status' => $status],
            'vocab' => self::vocab(),
            'can' => ['create' => $user->hasPermission('hr.create')],
        ]);
    }

    /** Everyone's shortcut to their own HR record. */
    public function me(Request $request): RedirectResponse
    {
        abort_if($request->user()->is_guest, 403);
        $e = Employee::for($request->user());
        if (! $e->employee_no) {
            $e->update(['employee_no' => \App\Services\NumberSequencer::next('employee')]);
        }

        return redirect("/hr/employees/{$e->id}");
    }

    public function create(Request $request): Response
    {
        return Inertia::render('hr/employees/Form', $this->formProps($request->user()) + ['employee' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $e = Employees::create($data['account'], $data['profile'], $data['can_login'], $data['onboarding'], $request->user(), $request->user()->hasPermission('hr.view_salaries'));

        return redirect("/hr/employees/{$e->id}")->with('success', 'أُضيف الموظف.'.($data['can_login'] ? ' امنحه الصلاحيات من «المستخدمون».' : ''));
    }

    public function show(Request $request, Employee $employee): Response
    {
        $user = $request->user();
        $this->authorizeView($employee, $user);
        $employee->load(['user', 'department:id,name', 'manager:id,name', 'checklists.items.doneBy:id,name']);
        $salary = $user->hasPermission('hr.view_salaries');
        $canEdit = $user->hasPermission('hr.edit') && $employee->isVisibleTo($user, 'hr.edit');
        $u = $employee->user;
        $month = TimeEntry::where('user_id', $u->id)->whereNotNull('ended_at')->where('started_at', '>=', now()->startOfMonth());

        return Inertia::render('hr/employees/Show', [
            'employee' => [
                ...$employee->only('id', 'employee_no', 'job_title', 'employment_type', 'status', 'end_reason', 'work_location', 'personal_email', 'address',
                    'emergency_name', 'emergency_phone', 'notes', 'department_id', 'manager_id'),
                'skills' => $employee->skills ?? [],
                'hire_date' => $employee->hire_date?->toDateString(),
                'end_date' => $employee->end_date?->toDateString(),
                'department' => $employee->department?->name,
                'manager' => $employee->manager?->name,
                'user' => [
                    ...$u->only('id', 'name', 'email', 'phone', 'is_active', 'is_super_admin'),
                    'last_login_at' => $u->last_login_at?->toIso8601String(),
                    'capacity_hours' => $u->capacity_hours, 'work_days' => $u->workDays(), 'own_days' => (bool) $u->work_days,
                    // The dated history of the person's own days (empty days = the company's from that date).
                    'day_schedules' => \App\Services\Hr\Schedule::userRows($u)->map(fn ($s) => ['from' => $s->effective_from->toDateString(), 'days' => $s->work_days])->values(),
                    'vendor' => $employee->vendor?->only('id', 'name'), 'contractor' => $employee->employment_type === 'freelancer',
                ],
                'teams' => Team::where('leader_id', $u->id)->orWhereHas('members', fn ($q) => $q->where('users.id', $u->id))->get(['id', 'name', 'leader_id'])
                    ->map(fn (Team $t) => ['id' => $t->id, 'name' => $t->name, 'leader' => $t->leader_id === $u->id]),
                'reports' => Employee::with('user:id,name')->where('manager_id', $u->id)->where('status', '!=', 'left')->get()
                    ->map(fn (Employee $r) => ['id' => $r->id, 'name' => $r->user?->name, 'job_title' => $r->job_title]),
                'pay' => $salary ? [
                    'pay_type' => $employee->pay_type, 'base_salary' => $employee->base_salary !== null ? (float) $employee->base_salary : null,
                    'allowances' => $employee->allowances !== null ? (float) $employee->allowances : null, 'pay_currency' => $employee->pay_currency,
                    'hourly_cost' => $employee->hourly_cost !== null ? (float) $employee->hourly_cost : null,
                    'hourly_cost_auto' => $employee->hourly_cost === null ? $employee->autoHourlyCost() : null,
                    'commission_rate' => $employee->commission_rate !== null ? (float) $employee->commission_rate : null,
                    'pay_method' => $employee->pay_method, 'payout' => $employee->payout(),
                ] : null,
                'month_minutes' => (int) (clone $month)->sum('minutes'),
                'assets' => \App\Services\Assets\Assets::heldBy($u->id),
                'locations' => \App\Models\WorkLocation::where('user_id', $u->id)->orderBy('name')->get(['id', 'name', 'lat', 'lng', 'radius_m']),
                'open_tasks' => \App\Models\Task::whereNull('completed_at')->whereHas('assignees', fn ($q) => $q->where('users.id', $u->id))->count(),
            ],
            'checklists' => $employee->checklists->sortByDesc('id')->values()->map(fn (HrChecklist $c) => [
                ...$c->only('id', 'kind', 'title'), 'completed_at' => $c->completed_at?->toIso8601String(),
                'items' => $c->items->map(fn ($i) => [
                    ...$i->only('id', 'title', 'owner'), 'due_date' => $i->due_date?->toDateString(),
                    'done_at' => $i->done_at?->toIso8601String(), 'done_by' => $i->doneBy?->name,
                    'can_tick' => $canEdit || ($i->owner === 'employee' && $u->id === $user->id) || ($i->owner === 'manager' && $employee->isManagedBy($user)),
                ]),
            ]),
            'files' => $employee->isVisibleTo($user) && $user->hasPermission('hr.view') ? Attachments::payload($employee, $user) : null,
            // Bonuses: the person's manager or payroll (never for oneself); what they added in the last months.
            'bonuses' => ($bonus = $employee->employment_type !== 'freelancer' && \App\Services\Hr\Payroll::canAdjust($user, $u->id))
                ? \App\Models\PayrollAdjustment::with('creator:id,name')->where('user_id', $u->id)->whereDate('period', '>=', today()->startOfMonth()->subMonthsNoOverflow(2))
                    ->when(! $user->hasPermission('payroll.prepare'), fn ($q) => $q->where('created_by', $user->id))->latest('period')->latest('id')->get()
                    ->map(fn ($a) => [...$a->only('id', 'kind', 'reason'), 'amount' => (float) $a->amount, 'month' => $a->period->format('Y-m'), 'by' => $a->creator?->name])
                : null,
            'vocab' => self::vocab(),
            'can' => [
                'edit' => $canEdit,
                'salary' => $salary,
                'users' => $user->hasPermission('users.manage'),
                'checklists' => $canEdit,
                'terminate' => $canEdit && $user->permissionScope('hr.edit') === 'all' && $u->id !== $user->id,
                'bonus' => $bonus,
            ],
        ]);
    }

    public function edit(Request $request, Employee $employee): Response
    {
        $user = $request->user();
        $this->authorizeRecord($employee, 'hr.edit');
        $employee->load('user');
        $salary = $user->hasPermission('hr.view_salaries');

        return Inertia::render('hr/employees/Form', $this->formProps($user) + [
            'employee' => [
                ...$employee->only('id', 'user_id', 'employee_no', 'job_title', 'department_id', 'manager_id', 'employment_type', 'work_location', 'personal_email',
                    'address', 'emergency_name', 'emergency_phone', 'notes'),
                'skills' => $employee->skills ?? [],
                'hire_date' => $employee->hire_date?->toDateString(),
                'name' => $employee->user->name, 'email' => $employee->user->email, 'phone' => $employee->user->phone,
                'own_days' => (bool) $employee->user->work_days, 'work_days' => $employee->user->workDays(), 'capacity_hours' => $employee->user->capacity_hours,
                'work_days_from' => today()->toDateString(), 'vendor_id' => $employee->vendor_id,
                ...($salary ? [
                    'pay_type' => $employee->pay_type, 'base_salary' => $employee->base_salary, 'allowances' => $employee->allowances,
                    'pay_currency' => $employee->pay_currency, 'hourly_cost' => $employee->hourly_cost,
                    'commission_rate' => $employee->commission_rate, 'pay_method' => $employee->pay_method,
                    'bank_name' => $employee->bank_name, 'bank_account' => $employee->bank_account, 'ewallet' => $employee->ewallet,
                ] : []),
            ],
        ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeRecord($employee, 'hr.edit');
        $data = $this->validated($request, $employee);
        Employees::update($employee, $data['account'], $data['profile'], $request->user(), $request->user()->hasPermission('hr.view_salaries'));

        return redirect("/hr/employees/{$employee->id}")->with('success', 'حُفظ الملف.');
    }

    public function terminate(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless($request->user()->permissionScope('hr.edit') === 'all', 403);
        $data = $request->validate(['end_date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:255']]);
        Employees::terminate($employee, $data['end_date'], $data['reason'], $request->user());

        return back()->with('success', \Illuminate\Support\Carbon::parse($data['end_date'])->lt(today())
            ? 'سُجّل انتهاء الخدمة وأُوقف دخوله إلى النظام.'
            : 'سُجّل آخر يوم عمل. يبقى دخوله حتى نهاية ذلك اليوم ويتوقف تلقائياً صباح اليوم التالي.');
    }

    public function reinstate(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless($request->user()->permissionScope('hr.edit') === 'all', 403);
        Employees::reinstate($employee);

        return back()->with('success', 'أُعيد الموظف إلى العمل وفُعّل حسابه.');
    }

    /** Own record: always. Others: hr.view within scope. */
    private function authorizeView(Employee $e, User $user): void
    {
        abort_unless($e->user_id === $user->id || ($user->hasPermission('hr.view') && $e->isVisibleTo($user)), 403);
    }

    /** @return array<string, mixed> */
    public static function vocab(): array
    {
        return [
            'types' => config('hr.employment_types'),
            'statuses' => config('hr.statuses'),
            'pay_types' => config('hr.pay_types'),
            'payment_methods' => config('payroll.payment_methods'),
            'owners' => config('hr.checklist_owners'),
        ];
    }

    /** @return array<string, mixed> */
    private function formProps(User $user): array
    {
        return [
            'departments' => Department::orderBy('sort')->orderBy('name')->get(['id', 'name']),
            'people' => User::where('is_active', true)->where('is_guest', false)->orderBy('name')->get(['id', 'name']),
            'currencies' => \App\Models\Currency::where('is_active', true)->orderByDesc('is_base')->pluck('code'),
            'vocab' => self::vocab(),
            'can' => ['salary' => $user->hasPermission('hr.view_salaries')],
            'vendors' => \App\Models\Vendor::orderBy('name')->get(['id', 'name']),
        ];
    }

    /** @return array{account: array<string, mixed>, profile: array<string, mixed>, can_login: bool, onboarding: bool} */
    private function validated(Request $request, ?Employee $e = null): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($e?->user_id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'can_login' => ['boolean'],
            'onboarding' => ['boolean'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'manager_id' => ['nullable', Rule::exists('users', 'id')->where('is_guest', false)],
            'employment_type' => ['required', Rule::in(array_keys(config('hr.employment_types')))],
            'hire_date' => ['nullable', 'date'],
            'work_location' => ['nullable', 'string', 'max:120'],
            'personal_email' => ['nullable', 'email', 'max:160'],
            'address' => ['nullable', 'string', 'max:255'],
            'emergency_name' => ['nullable', 'string', 'max:120'],
            'emergency_phone' => ['nullable', 'string', 'max:40'],
            'skills' => ['array', 'max:30'],
            'skills.*' => ['string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'pay_type' => ['nullable', Rule::in(array_keys(config('hr.pay_types')))],
            'base_salary' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'allowances' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'pay_currency' => ['nullable', 'exists:currencies,code'],
            'hourly_cost' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pay_method' => ['nullable', Rule::in(array_keys(config('payroll.payment_methods')))],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account' => ['nullable', 'string', 'max:120'],
            'ewallet' => ['nullable', 'string', 'max:160'],
            'own_days' => ['boolean'],
            'work_days_from' => ['nullable', 'date'],
            'vendor_id' => ['nullable', 'exists:vendors,id'],
            'work_days' => ['array', 'max:7'],
            'work_days.*' => ['integer', 'between:0,6'],
            'capacity_hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
        ]);
        // Staff are on a monthly salary; whoever is paid by the hour or by the task is a contractor (a vendor, paid by vouchers).
        if (($d['employment_type'] ?? null) !== 'freelancer' && ! empty($d['pay_type']) && $d['pay_type'] !== 'monthly') {
            throw ValidationException::withMessages(['pay_type' => 'الأجر بالساعة أو بالمهمة للمتعاقدين فقط: اختر نوع التوظيف «مستقل» واربطه بمورد.']);
        }
        $profile = array_intersect_key($d, array_flip(['job_title', 'department_id', 'manager_id', 'employment_type', 'hire_date', 'work_location',
            'personal_email', 'address', 'emergency_name', 'emergency_phone', 'notes', 'base_salary', 'allowances', 'hourly_cost',
            'commission_rate', 'pay_method', 'bank_name', 'bank_account', 'ewallet']));
        // A contractor is paid through a vendor; other people have none.
        if ($request->has('vendor_id') || ($d['employment_type'] ?? null) !== 'freelancer') {
            $profile['vendor_id'] = ($d['employment_type'] ?? null) === 'freelancer' ? ($d['vendor_id'] ?? null) : null;
        }
        $profile['skills'] = array_values(array_unique(array_filter(array_map('trim', $d['skills'] ?? []))));
        foreach (['pay_type', 'pay_currency'] as $k) {
            if (! empty($d[$k])) {
                $profile[$k] = $d[$k];
            }
        }
        if (! $request->has('hourly_cost')) {
            unset($profile['hourly_cost']);
        }

        return [
            'account' => ['name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone'] ?? null]
                // Own working days only when ticked; otherwise the company schedule applies.
                + ($request->has('own_days') ? ['work_days' => ($d['own_days'] ?? false) && ! empty($d['work_days']) ? array_values(array_unique(array_map('intval', $d['work_days']))) : null] : [])
                + ($request->has('own_days') ? ['work_days_from' => $d['work_days_from'] ?? null] : [])
                + (isset($d['capacity_hours']) ? ['capacity_hours' => (float) $d['capacity_hours']] : []),
            'profile' => $profile,
            'can_login' => (bool) ($d['can_login'] ?? true),
            'onboarding' => (bool) ($d['onboarding'] ?? false),
        ];
    }
}
