<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PerformanceReview;
use App\Models\ReviewCycle;
use App\Models\ReviewGoal;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Hr\Employees;
use App\Services\Hr\Reviews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Performance reviews: my reviews, the ones I write, and (for HR) cycles and the team's progress. */
class ReviewController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user->is_guest, 403);
        $hrAll = $user->permissionScope('hr.edit') === 'all';
        $visible = $user->hasPermission('hr.view') ? Employees::visibleUsers($user)->pluck('id') : collect();
        $cycle = $request->integer('cycle') ?: null;
        $team = PerformanceReview::with(['user:id,name', 'reviewer:id,name', 'goals', 'cycle:id,status'])
            ->where(fn ($q) => $q->where('reviewer_id', $user->id)->orWhereIn('user_id', $visible))
            ->where('user_id', '!=', $user->id)
            ->when($cycle, fn ($q) => $q->where('review_cycle_id', $cycle))
            ->latest('period_end')->limit(300)->get();

        return Inertia::render('hr/Reviews', [
            'mine' => PerformanceReview::with(['reviewer:id,name', 'goals'])->where('user_id', $user->id)->latest('period_end')->get()->map(fn ($r) => $this->row($r, true)),
            'team' => $team->map(fn ($r) => $this->row($r)),
            'cycles' => ReviewCycle::withCount(['reviews', 'reviews as done_count' => fn ($q) => $q->where('status', '!=', 'draft')])->latest('period_end')->get()
                ->map(fn ($c) => [...$c->only('id', 'name', 'status', 'reviews_count', 'done_count'), 'period_start' => $c->period_start->toDateString(),
                    'period_end' => $c->period_end->toDateString(), 'due_date' => $c->due_date?->toDateString()]),
            'cycle' => $cycle,
            // Reusable review forms (items and weights), picked when a cycle opens or for a one-off review.
            'templates' => \App\Models\ReviewTemplate::orderBy('name')->get(['id', 'name', 'description', 'items']),
            'departments' => $hrAll ? \App\Models\Department::orderBy('name')->get(['id', 'name']) : [],
            'people' => $hrAll ? User::where('is_active', true)->where('is_guest', false)->orderBy('name')->get(['id', 'name'])
                : User::whereIn('id', Employee::managedUserIds($user))->orderBy('name')->get(['id', 'name']),
            'can' => ['cycles' => $hrAll, 'create' => $hrAll || Employee::managedUserIds($user)->isNotEmpty()],
        ]);
    }

    public function storeCycle(Request $request): RedirectResponse
    {
        abort_unless($request->user()->permissionScope('hr.edit') === 'all', 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'freelancers' => ['boolean'],
            'template_id' => ['nullable', 'exists:review_templates,id'],
            'department_templates' => ['nullable', 'array'],
            'department_templates.*' => ['nullable', 'exists:review_templates,id'],
            'user_templates' => ['nullable', 'array'],
            'user_templates.*' => ['nullable', 'exists:review_templates,id'],
        ]);
        $forms = ['default' => $data['template_id'] ?? null, 'departments' => array_filter($data['department_templates'] ?? []), 'users' => array_filter($data['user_templates'] ?? [])];
        $c = Reviews::openCycle(array_diff_key($data, array_flip(['freelancers', 'template_id', 'department_templates', 'user_templates'])), (bool) ($data['freelancers'] ?? false), $request->user(), $forms);

        return redirect("/hr/reviews?cycle={$c->id}")->with('success', "فُتحت الدورة وأُنشئت {$c->reviews()->count()} مراجعة.");
    }

    public function saveTemplate(Request $request, ?\App\Models\ReviewTemplate $template = null): RedirectResponse
    {
        abort_unless($request->user()->permissionScope('hr.edit') === 'all', 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.title' => ['nullable', 'string', 'max:255'],
            'items.*.target' => ['nullable', 'string', 'max:255'],
            'items.*.weight' => ['nullable', 'integer', 'between:1,10'],
        ]);
        Reviews::saveTemplate($template, $data, $request->user());

        return back()->with('success', 'حُفظ نموذج التقييم.');
    }

    public function destroyTemplate(Request $request, \App\Models\ReviewTemplate $template): RedirectResponse
    {
        abort_unless($request->user()->permissionScope('hr.edit') === 'all', 403);
        $template->delete();

        return back()->with('success', 'حُذف النموذج. المراجعات التي نُسخت منه لا تتأثر.');
    }

    public function closeCycle(Request $request, ReviewCycle $cycle): RedirectResponse
    {
        abort_unless($request->user()->permissionScope('hr.edit') === 'all', 403);
        $cycle->update(['status' => $cycle->status === 'closed' ? 'open' : 'closed']);
        ActivityLogger::log('hr.review_cycle_'.$cycle->status, null, "دورة التقييم «{$cycle->name}»");

        return back()->with('success', $cycle->status === 'closed' ? 'أُغلقت الدورة؛ المراجعات للقراءة فقط.' : 'أُعيد فتح الدورة.');
    }

    /** A one-off review (probation, promotion…) by HR or the person's manager. */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where('is_guest', false)],
            'title' => ['required', 'string', 'max:160'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'template_id' => ['nullable', 'exists:review_templates,id'],
        ]);
        $form = ! empty($data['template_id']) ? \App\Models\ReviewTemplate::find($data['template_id']) : null;
        unset($data['template_id']);
        $hrAll = $user->permissionScope('hr.edit') === 'all';
        abort_unless($hrAll || Employee::managedUserIds($user)->contains((int) $data['user_id']), 403);
        $target = User::findOrFail($data['user_id']);
        $r = Reviews::create($target, $data + ['reviewer_id' => $target->id === $user->id ? null : $user->id], $user, null, $form);

        return redirect("/hr/reviews/{$r->id}");
    }

    public function show(Request $request, PerformanceReview $review): Response
    {
        $user = $request->user();
        abort_unless(Reviews::canView($user, $review), 403);
        $review->load(['user:id,name', 'reviewer:id,name', 'goals', 'cycle:id,name,status,due_date']);
        $isSelf = $review->user_id === $user->id;
        // The person sees the reviewer's scores and feedback only once shared.
        $hidden = $isSelf && $review->status === 'draft';

        return Inertia::render('hr/ReviewShow', [
            'review' => [
                ...$review->only('id', 'title', 'status', 'self_assessment', 'employee_comment', 'user_id', 'reviewer_id'),
                ...($hidden ? [] : $review->only('strengths', 'improvements', 'summary', 'overall_rating')),
                'period_start' => $review->period_start->toDateString(), 'period_end' => $review->period_end->toDateString(),
                'self_submitted_at' => $review->self_submitted_at?->toIso8601String(), 'shared_at' => $review->shared_at?->toIso8601String(),
                'acknowledged_at' => $review->acknowledged_at?->toIso8601String(),
                'name' => $review->user?->name, 'reviewer' => $review->reviewer?->name,
                'cycle' => $review->cycle ? ['name' => $review->cycle->name, 'closed' => $review->cycle->status === 'closed', 'due_date' => $review->cycle->due_date?->toDateString()] : null,
                'self_score' => $review->goalScore('self_score'),
                'goal_score' => $hidden ? null : $review->goalScore(),
                'goals' => $review->goals->map(fn (ReviewGoal $g) => [
                    ...$g->only('id', 'title', 'target', 'weight', 'self_score'), ...($hidden ? [] : $g->only('manager_score', 'comment')),
                ]),
            ],
            'metrics' => Reviews::metrics($review->user, Carbon::parse($review->period_start), Carbon::parse($review->period_end)),
            'people' => $user->permissionScope('hr.edit') === 'all' ? User::where('is_active', true)->where('is_guest', false)->whereKeyNot($review->user_id)->orderBy('name')->get(['id', 'name']) : [],
            'can' => [
                'manage' => Reviews::canManage($user, $review),
                'self' => $isSelf && $review->status === 'draft' && ! Reviews::locked($review),
                'acknowledge' => $isSelf && $review->status === 'shared',
                'reassign' => $user->permissionScope('hr.edit') === 'all' && ! Reviews::locked($review),
            ],
        ]);
    }

    public function update(Request $request, PerformanceReview $review): RedirectResponse
    {
        $data = $request->validate([
            'strengths' => ['nullable', 'string', 'max:5000'],
            'improvements' => ['nullable', 'string', 'max:5000'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'overall_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'reviewer_id' => ['sometimes', 'nullable', Rule::exists('users', 'id')->where('is_guest', false)],
        ]);
        Reviews::saveFeedback($review, $data, $request->user());

        return back()->with('success', 'حُفظ التقييم.');
    }

    public function storeGoal(Request $request, PerformanceReview $review): RedirectResponse
    {
        Reviews::saveGoal($review, null, $this->goal($request), $request->user());

        return back();
    }

    public function updateGoal(Request $request, ReviewGoal $goal): RedirectResponse
    {
        Reviews::saveGoal($goal->review, $goal, $this->goal($request), $request->user());

        return back();
    }

    public function destroyGoal(Request $request, ReviewGoal $goal): RedirectResponse
    {
        abort_unless(Reviews::canManage($request->user(), $goal->review), 403);
        $goal->delete();

        return back();
    }

    public function self(Request $request, PerformanceReview $review): RedirectResponse
    {
        $data = $request->validate([
            'self_assessment' => ['nullable', 'string', 'max:5000'],
            'scores' => ['array'],
            'scores.*' => ['nullable', 'integer', 'min:1', 'max:5'],
            'submit' => ['boolean'],
        ]);
        Reviews::selfAssess($review, $request->user(), $data['self_assessment'] ?? null, $data['scores'] ?? [], (bool) ($data['submit'] ?? false));

        return back()->with('success', ($data['submit'] ?? false) ? 'أُرسل تقييمك الذاتي.' : 'حُفظت المسودة.');
    }

    public function share(Request $request, PerformanceReview $review): RedirectResponse
    {
        Reviews::share($review, $request->user());

        return back()->with('success', 'شوركت المراجعة مع الموظف.');
    }

    public function acknowledge(Request $request, PerformanceReview $review): RedirectResponse
    {
        $request->validate(['comment' => ['nullable', 'string', 'max:2000']]);
        Reviews::acknowledge($review, $request->user(), $request->input('comment'));

        return back()->with('success', 'سُجّل اطّلاعك على التقييم.');
    }

    /** @return array<string, mixed> */
    private function goal(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'target' => ['nullable', 'string', 'max:255'],
            'weight' => ['nullable', 'integer', 'min:1', 'max:100'],
            'manager_score' => ['nullable', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]) + ['weight' => 1];
    }

    /** @return array<string, mixed> */
    private function row(PerformanceReview $r, bool $mine = false): array
    {
        $hidden = $mine && $r->status === 'draft';

        return [
            ...$r->only('id', 'title', 'status', 'review_cycle_id'),
            'name' => $r->user?->name, 'reviewer' => $r->reviewer?->name,
            'period_end' => $r->period_end->toDateString(),
            'self_done' => (bool) $r->self_submitted_at,
            'goals' => $r->goals->count(),
            'overall_rating' => $hidden ? null : $r->overall_rating,
            'score' => $hidden ? null : $r->goalScore(),
        ];
    }
}
