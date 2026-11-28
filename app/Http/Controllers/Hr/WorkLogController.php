<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\WorkLog;
use App\Services\Hr\Employees;
use App\Services\Hr\WorkLogs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** The team's daily work logs for a date, and the manager's rating. */
class WorkLogController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $date = Carbon::parse($request->query('date') ?: today())->min(today())->toDateString();
        $people = Employees::visibleUsers($user)->reject(fn ($p) => $p->id === $user->id)->values();
        $logs = WorkLog::with('rater:id,name')->whereIn('user_id', $people->pluck('id'))->whereDate('date', $date)->get()->keyBy('user_id');

        return Inertia::render('hr/WorkLogs', [
            'date' => $date,
            'rows' => $people->map(function ($p) use ($logs, $date, $user) {
                $log = $logs[$p->id] ?? null;

                return [
                    'user_id' => $p->id, 'name' => $p->name,
                    'log' => $log ? SelfServiceController::log($log) + ['can_rate' => WorkLogs::canRate($user, $log)] : null,
                    'entries' => WorkLogs::entries($p->id, $date),
                ];
            })->values(),
        ]);
    }

    public function rate(Request $request, WorkLog $log): RedirectResponse
    {
        $data = $request->validate(['rating' => ['required', 'integer', 'min:1', 'max:5'], 'note' => ['nullable', 'string', 'max:1000']]);
        WorkLogs::rate($log, $request->user(), $data['rating'], $data['note'] ?? null);

        return back()->with('success', 'حُفظ التقييم.');
    }
}
