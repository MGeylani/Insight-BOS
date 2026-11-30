<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkLocation;
use App\Models\WorkSchedule;
use App\Services\ActivityLogger;
use App\Services\Hr\Schedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** HR settings: the dated work schedule, holidays, attendance/lateness switches, work places, privacy notice. hr.edit with scope all. */
class HrSettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $this->guard($request);
        $current = Schedule::forDate(today());

        return Inertia::render('hr/Settings', [
            'schedules' => Schedule::all()->map(fn (WorkSchedule $s) => [
                ...$s->only('id', 'work_days', 'start_time', 'end_time', 'grace_minutes'),
                'effective_from' => $s->effective_from->toDateString(), 'current' => $s->id === $current->id,
            ])->values(),
            'holidays' => Holiday::orderByDesc('starts_on')->limit(100)->get()->map(fn (Holiday $h) => ['id' => $h->id, 'name' => $h->name, 'starts_on' => $h->starts_on->toDateString(), 'ends_on' => $h->ends_on->toDateString()]),
            'policy' => Schedule::policy(),
            'locations' => WorkLocation::with('user:id,name')->orderByRaw('user_id is not null')->orderBy('name')->get()
                ->map(fn (WorkLocation $l) => [...$l->only('id', 'name', 'lat', 'lng', 'radius_m', 'user_id'), 'user' => $l->user?->name]),
            'people' => User::where('is_active', true)->where('is_guest', false)->orderBy('name')->get(['id', 'name']),
            'privacy' => self::privacyText(),
            'privacy_custom' => Setting::get('hr.privacy_policy') !== null,
        ]);
    }

    public function storeSchedule(Request $request): RedirectResponse
    {
        $this->guard($request);
        $d = $request->validate([
            'effective_from' => ['required', 'date'],
            'work_days' => ['required', 'array', 'min:1', 'max:7'],
            'work_days.*' => ['integer', 'between:0,6'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:240'],
        ]);
        $d['work_days'] = array_values(array_unique(array_map('intval', $d['work_days'])));
        sort($d['work_days']);
        $row = WorkSchedule::whereDate('effective_from', $d['effective_from'])->first() ?? new WorkSchedule;
        $row->fill($d + ['created_by' => $request->user()->id])->save();
        ActivityLogger::log('hr.schedule_saved', null, "جدول الدوام من {$d['effective_from']}: {$d['start_time']}–{$d['end_time']}", $d);

        return back()->with('success', 'حُفظ جدول الدوام ويسري من تاريخه.');
    }

    public function destroySchedule(Request $request, WorkSchedule $schedule): RedirectResponse
    {
        $this->guard($request);
        if (WorkSchedule::count() <= 1) {
            throw ValidationException::withMessages(['schedule' => 'يجب أن يبقى جدول واحد على الأقل.']);
        }
        $schedule->delete();
        ActivityLogger::log('hr.schedule_deleted', null, "حذف جدول الدوام من {$schedule->effective_from->toDateString()}");

        return back()->with('success', 'حُذف الجدول.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $this->guard($request);
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'starts_on' => ['required', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on']]);
        $h = Holiday::create($d + ['ends_on' => $d['ends_on'] ?? $d['starts_on']]);
        ActivityLogger::log('hr.holiday_added', null, "عطلة {$h->name} ({$h->starts_on->toDateString()})");

        return back()->with('success', 'أُضيفت العطلة.');
    }

    public function destroyHoliday(Request $request, Holiday $holiday): RedirectResponse
    {
        $this->guard($request);
        $holiday->delete();

        return back()->with('success', 'حُذفت العطلة.');
    }

    public function updatePolicy(Request $request): RedirectResponse
    {
        $this->guard($request);
        $d = $request->validate([
            'late_compensation' => ['boolean'],
            'deduct_lateness' => ['boolean'],
            'require_location' => ['boolean'],
            'week_start' => ['nullable', 'integer', 'between:0,6'],
            'office_ips' => ['array', 'max:20'],
            'office_ips.*' => ['ip'],
        ]);
        foreach (['late_compensation', 'deduct_lateness', 'require_location'] as $k) {
            Setting::put("hr.$k", (bool) ($d[$k] ?? false));
        }
        if (isset($d['week_start'])) {
            Setting::put('hr.week_start', (int) $d['week_start']);
        }
        Setting::put('hr.office_ips', array_values(array_unique($d['office_ips'] ?? [])));
        ActivityLogger::log('hr.policy_updated', null, 'تعديل سياسات الحضور', $d);

        return back()->with('success', 'حُفظت السياسات.');
    }

    public function storeLocation(Request $request): RedirectResponse
    {
        $this->guard($request);
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'user_id' => ['nullable', Rule::exists('users', 'id')->where('is_guest', false)],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'min:50', 'max:20000'],
        ]);
        WorkLocation::create($d);
        ActivityLogger::log('hr.work_location_added', null, "مكان عمل «{$d['name']}»", $d);

        return back()->with('success', 'أُضيف مكان العمل.');
    }

    public function destroyLocation(Request $request, WorkLocation $location): RedirectResponse
    {
        $this->guard($request);
        $location->delete();

        return back()->with('success', 'حُذف مكان العمل.');
    }

    public function updatePrivacy(Request $request): RedirectResponse
    {
        $this->guard($request);
        $d = $request->validate(['text' => ['nullable', 'string', 'max:20000'], 'reset_acks' => ['boolean']]);
        Setting::put('hr.privacy_policy', ($d['text'] ?? '') === '' ? null : $d['text']);
        if ($d['reset_acks'] ?? false) {
            User::query()->update(['privacy_ack_at' => null]);
        }
        ActivityLogger::log('hr.privacy_updated', null, 'تعديل سياسة الخصوصية'.(($d['reset_acks'] ?? false) ? ' وطلب اطلاع جديد' : ''));

        return back()->with('success', 'حُفظت سياسة الخصوصية.');
    }

    public static function privacyText(): string
    {
        return (string) (Setting::get('hr.privacy_policy') ?? config('hr.privacy_policy'));
    }

    private function guard(Request $request): void
    {
        abort_unless($request->user()->permissionScope('hr.edit') === 'all', 403);
    }
}
