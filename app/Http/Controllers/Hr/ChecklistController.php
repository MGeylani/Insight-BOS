<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\HrChecklist;
use App\Models\HrChecklistItem;
use App\Services\ActivityLogger;
use App\Services\Hr\Employees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Onboarding / offboarding checklists on an employee record. */
class ChecklistController extends Controller
{
    public function store(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeRecord($employee, 'hr.edit');
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(config('hr.checklists')))], 'date' => ['nullable', 'date']]);
        Employees::startChecklist($employee, $data['kind'], $request->user(), isset($data['date']) ? \Illuminate\Support\Carbon::parse($data['date']) : null);

        return back()->with('success', 'أُنشئت القائمة من القالب.');
    }

    public function addItem(Request $request, HrChecklist $checklist): RedirectResponse
    {
        $this->authorizeRecord($checklist->employee, 'hr.edit');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'owner' => ['required', Rule::in(array_keys(config('hr.checklist_owners')))],
            'due_date' => ['nullable', 'date'],
        ]);
        Employees::addItem($checklist, $data['title'], $data['owner'], $data['due_date'] ?? null);

        return back();
    }

    /** HR editors tick anything; the employee ticks their own items; the manager ticks manager items. */
    public function toggle(Request $request, HrChecklistItem $item): RedirectResponse
    {
        $user = $request->user();
        $e = $item->checklist->employee;
        $allowed = ($user->hasPermission('hr.edit') && $e->isVisibleTo($user, 'hr.edit'))
            || ($item->owner === 'employee' && $e->user_id === $user->id)
            || ($item->owner === 'manager' && $e->isManagedBy($user));
        abort_unless($allowed, 403);
        Employees::toggle($item, $request->boolean('done'), $user);

        return back();
    }

    public function destroyItem(Request $request, HrChecklistItem $item): RedirectResponse
    {
        $this->authorizeRecord($item->checklist->employee, 'hr.edit');
        $c = $item->checklist;
        $item->delete();
        if (! $c->items()->exists()) {
            $c->delete();
        }

        return back();
    }

    public function destroy(Request $request, HrChecklist $checklist): RedirectResponse
    {
        $e = $checklist->employee;
        $this->authorizeRecord($e, 'hr.edit');
        $checklist->delete();
        if (in_array($e->status, ['onboarding', 'offboarding'], true) && ! $e->checklists()->where('kind', $e->status)->whereNull('completed_at')->exists()) {
            $e->update(['status' => 'active']);
        }
        ActivityLogger::log('hr.checklist_deleted', $e, "حذف قائمة «{$checklist->title}»");

        return back()->with('success', 'حُذفت القائمة.');
    }
}
