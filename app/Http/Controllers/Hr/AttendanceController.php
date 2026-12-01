<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Hr\Attendance;
use App\Services\Hr\Payroll;
use App\Services\Hr\Employees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** The team's attendance: today's board, the month report, one person's days, and corrections. */
class AttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $people = Employees::visibleUsers($user, ['hr.view'], true);
        $date = Carbon::parse($request->query('date') ?: today())->min(today());
        $month = SelfServiceController::month($request->query('month'));
        $monthEnd = $month->copy()->endOfMonth()->min(today());
        $today = Attendance::days($people, $date, $date);
        $monthDays = Attendance::days($people, $month->copy()->startOfMonth(), $monthEnd);
        $focus = $request->integer('user') ?: null;
        $focusUser = $focus ? $people->firstWhere('id', $focus) : null;

        return Inertia::render('hr/Attendance', [
            'date' => $date->toDateString(),
            'month' => $month->format('Y-m'),
            'board' => $people->map(fn (User $p) => ['id' => $p->id, 'name' => $p->name, 'online' => $p->isOnline()] + $today[$p->id][$date->toDateString()])->values(),
            'report' => $people->map(fn (User $p) => ['id' => $p->id, 'name' => $p->name] + Attendance::totals($monthDays[$p->id] ?? []))->values(),
            'focus' => $focusUser ? [
                'id' => $focusUser->id, 'name' => $focusUser->name,
                'days' => array_values(array_reverse($monthDays[$focusUser->id] ?? [])),
                'can_edit' => $this->canEdit($user, $focusUser),
            ] : null,
            'settings' => Attendance::settings(),
            'can' => ['settings' => $user->permissionScope('hr.edit') === 'all'],
            'policy' => \App\Services\Hr\Schedule::policy(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $target = User::findOrFail($data['user_id']);
        abort_unless($this->canEdit($request->user(), $target), 403);
        Payroll::assertMonthOpen($data['check_in_at'], 'check_in_at');
        Attendance::save(null, $target->id, $data, $request->user());

        return back()->with('success', 'أُضيفت الجلسة.');
    }

    public function update(Request $request, AttendanceSession $session): RedirectResponse
    {
        abort_unless($this->canEdit($request->user(), $session->user), 403);
        $data = $this->validated($request, false);
        Payroll::assertMonthOpen($session->check_in_at, 'check_in_at');
        Payroll::assertMonthOpen($data['check_in_at'], 'check_in_at');
        Attendance::save($session, $session->user_id, $data, $request->user());

        return back()->with('success', 'حُفظت الجلسة.');
    }

    public function destroy(Request $request, AttendanceSession $session): RedirectResponse
    {
        abort_unless($this->canEdit($request->user(), $session->user), 403);
        Payroll::assertMonthOpen($session->check_in_at, 'check_in_at');
        $session->delete();
        ActivityLogger::log('hr.attendance_deleted', $session->user, "حذف جلسة حضور {$session->user?->name} يوم {$session->check_in_at->toDateString()}");

        return back()->with('success', 'حُذفت الجلسة.');
    }

    /** Save where a session was recorded as one of the person's work places (their home, a client's office…). */
    public function savePlace(Request $request, AttendanceSession $session): RedirectResponse
    {
        abort_unless($this->canEdit($request->user(), $session->user), 403);
        $data = $request->validate(['which' => ['required', 'in:in,out'], 'name' => ['required', 'string', 'max:120'], 'radius_m' => ['nullable', 'integer', 'min:50', 'max:20000']]);
        $p = $data['which'];
        abort_if($session->{"{$p}_lat"} === null, 422, 'لا يوجد موقع لهذا التسجيل.');
        \App\Models\WorkLocation::create(['name' => $data['name'], 'user_id' => $session->user_id, 'lat' => $session->{"{$p}_lat"}, 'lng' => $session->{"{$p}_lng"}, 'radius_m' => $data['radius_m'] ?? 300]);
        ActivityLogger::log('hr.work_location_added', $session->user, "مكان عمل «{$data['name']}» لـ {$session->user?->name}");

        return back()->with('success', 'حُفظ مكان العمل؛ التسجيلات القادمة تُقارن به.');
    }

    private function canEdit(User $by, User $target): bool
    {
        return $by->hasPermission('hr.edit') && Employee::for($target)->isVisibleTo($by, 'hr.edit') && $target->id !== $by->id;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $withUser = true): array
    {
        return $request->validate(($withUser ? ['user_id' => ['required', 'exists:users,id']] : []) + [
            'check_in_at' => ['required', 'date'],
            'check_out_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
