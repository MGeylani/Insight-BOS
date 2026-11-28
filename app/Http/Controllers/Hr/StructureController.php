<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Departments and cross-department teams. Viewing needs hr.view; changes need hr.edit with scope all. */
class StructureController extends Controller
{
    public function index(Request $request): Response
    {
        $counts = Employee::where('status', '!=', 'left')->whereNotNull('department_id')->selectRaw('department_id, count(*) as c')->groupBy('department_id')->pluck('c', 'department_id');

        return Inertia::render('hr/Structure', [
            'departments' => Department::with('head:id,name')->orderBy('sort')->orderBy('name')->get()
                ->map(fn (Department $d) => [...$d->only('id', 'name', 'head_id', 'sort'), 'head' => $d->head?->name, 'count' => (int) ($counts[$d->id] ?? 0)]),
            'teams' => Team::with(['leader:id,name', 'members:id,name'])->orderBy('name')->get()
                ->map(fn (Team $t) => [...$t->only('id', 'name', 'description', 'leader_id'), 'leader' => $t->leader?->name,
                    'members' => $t->members->map(fn ($m) => ['id' => $m->id, 'name' => $m->name])->values()]),
            'people' => User::where('is_active', true)->where('is_guest', false)->orderBy('name')->get(['id', 'name']),
            'can' => ['manage' => self::canManage($request->user())],
        ]);
    }

    public static function canManage(User $u): bool
    {
        return $u->permissionScope('hr.edit') === 'all';
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        $this->guard($request);
        $d = Department::create($this->department($request));
        ActivityLogger::log('hr.department_created', $d, "إضافة القسم {$d->name}");

        return back()->with('success', 'أُضيف القسم.');
    }

    public function updateDepartment(Request $request, Department $department): RedirectResponse
    {
        $this->guard($request);
        $department->update($this->department($request));
        ActivityLogger::log('hr.department_updated', $department, "تعديل القسم {$department->name}");

        return back()->with('success', 'حُفظ القسم.');
    }

    public function destroyDepartment(Request $request, Department $department): RedirectResponse
    {
        $this->guard($request);
        if ($department->employees()->where('status', '!=', 'left')->exists()) {
            return back()->with('error', 'في القسم موظفون حاليون. انقلهم إلى قسم آخر أولاً.');
        }
        $department->employees()->update(['department_id' => null]);
        $department->delete();
        ActivityLogger::log('hr.department_deleted', null, "حذف القسم {$department->name}");

        return back()->with('success', 'حُذف القسم.');
    }

    public function storeTeam(Request $request): RedirectResponse
    {
        $this->guard($request);
        [$data, $members] = $this->team($request);
        $t = Team::create($data);
        $t->members()->sync($members);
        ActivityLogger::log('hr.team_created', $t, "إنشاء الفريق {$t->name}");

        return back()->with('success', 'أُنشئ الفريق.');
    }

    public function updateTeam(Request $request, Team $team): RedirectResponse
    {
        $this->guard($request);
        [$data, $members] = $this->team($request);
        $team->update($data);
        $team->members()->sync($members);
        ActivityLogger::log('hr.team_updated', $team, "تعديل الفريق {$team->name}");

        return back()->with('success', 'حُفظ الفريق.');
    }

    public function destroyTeam(Request $request, Team $team): RedirectResponse
    {
        $this->guard($request);
        $team->delete();
        ActivityLogger::log('hr.team_deleted', null, "حذف الفريق {$team->name}");

        return back()->with('success', 'حُذف الفريق.');
    }

    private function guard(Request $request): void
    {
        abort_unless(self::canManage($request->user()), 403);
    }

    /** @return array<string, mixed> */
    private function department(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'head_id' => ['nullable', Rule::exists('users', 'id')->where('is_guest', false)],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]) + ['sort' => 0];
    }

    /** @return array{0: array<string, mixed>, 1: list<int>} */
    private function team(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'leader_id' => ['nullable', Rule::exists('users', 'id')->where('is_guest', false)],
            'members' => ['array', 'max:200'],
            'members.*' => [Rule::exists('users', 'id')->where('is_guest', false)],
        ]);
        $members = array_values(array_diff(array_map('intval', $d['members'] ?? []), [(int) ($d['leader_id'] ?? 0)]));
        unset($d['members']);

        return [$d, $members];
    }
}
