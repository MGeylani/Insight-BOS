<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Hr\Attendance;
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
        $people = Employees::visibleUsers($user);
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
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $target = User::findOrFail($data['user_id']);
        abort_unless($this->canEdit($request->user(), $target), 403);
        Attendance::save(null, $target->id, $data, $request->user());

        return back()->with('success', 'أُضيفت الجلسة.');
    }

    public function update(Request $request, AttendanceSession $session): RedirectResponse
    {
        abort_unless($this->canEdit($request->user(), $session->user), 403);
        Attendance::save($session, $session->user_id, $this->validated($request, false), $request->user());

        return back()->with('success', 'حُفظت الجلسة.');
    }

    public function destroy(Request $request, AttendanceSession $session): RedirectResponse
    {
        abort_unless($this->canEdit($request->user(), $session->user), 403);
        $session->delete();
        ActivityLogger::log('hr.attendance_deleted', $session->user, "حذف جلسة حضور {$session->user?->name} يوم {$session->check_in_at->toDateString()}");

        return back()->with('success', 'حُذفت الجلسة.');
    }

    public function settings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->permissionScope('hr.edit') === 'all', 403);
        $data = $request->validate([
            'work_start' => ['required', 'date_format:H:i'],
            'late_grace' => ['required', 'integer', 'min:0', 'max:240'],
            'office_ips' => ['array', 'max:20'],
            'office_ips.*' => ['ip'],
        ]);
        Setting::put('hr.work_start', $data['work_start']);
        Setting::put('hr.late_grace', (int) $data['late_grace']);
        Setting::put('hr.office_ips', array_values(array_unique($data['office_ips'] ?? [])));
        ActivityLogger::log('hr.attendance_settings', null, 'تعديل إعدادات الحضور', $data);

        return back()->with('success', 'حُفظت إعدادات الحضور.');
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
