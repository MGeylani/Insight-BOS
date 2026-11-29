<?php

namespace App\Services\Hr;

use App\Models\Employee;
use App\Models\PerformanceReview;
use App\Models\ReviewCycle;
use App\Models\ReviewGoal;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkLog;
use App\Notifications\TaskNotification;
use App\Services\ActivityLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Performance reviews: draft (the person self-assesses, the reviewer scores goals and writes feedback)
 * → shared with the person → acknowledged. Closed cycles and acknowledged reviews are read-only.
 */
class Reviews
{
    /** @param array{name: string, period_start: string, period_end: string, due_date?: ?string} $data */
    /**
     * @param  array{default?: ?int, departments?: array<int, int>, users?: array<int, int>}  $forms  review templates: one for everyone,
     *                                                                                                 or per department / person (id => template id)
     */
    public static function openCycle(array $data, bool $freelancers, User $by, array $forms = []): ReviewCycle
    {
        if (Carbon::parse($data['period_end'])->lt(Carbon::parse($data['period_start']))) {
            throw ValidationException::withMessages(['period_end' => 'نهاية الفترة قبل بدايتها.']);
        }
        Employees::syncMissing();

        return DB::transaction(function () use ($data, $freelancers, $by, $forms) {
            $cycle = ReviewCycle::create($data + ['status' => 'open', 'created_by' => $by->id]);
            $staff = Employee::with('user')->where('status', '!=', 'left')
                ->whereHas('user', fn ($q) => $q->where('is_guest', false)->where('is_active', true))
                ->when(! $freelancers, fn ($q) => $q->where('employment_type', '!=', 'freelancer'))->get();
            foreach ($staff as $e) {
                self::create($e->user, [
                    'title' => $cycle->name, 'period_start' => $data['period_start'], 'period_end' => $data['period_end'],
                    'reviewer_id' => $e->manager_id ?? ($e->user_id === $by->id ? null : $by->id),
                ], $by, $cycle, self::template($forms['users'][$e->user_id] ?? $forms['departments'][$e->department_id ?? 0] ?? $forms['default'] ?? null));
            }
            ActivityLogger::log('hr.review_cycle_opened', null, "فتح دورة التقييم «{$cycle->name}» ({$staff->count()} موظف)");

            return $cycle;
        });
    }

    /** @param array{title: string, period_start: string, period_end: string, reviewer_id?: ?int} $data */
    private static function template(mixed $id): ?\App\Models\ReviewTemplate
    {
        return $id ? \App\Models\ReviewTemplate::find((int) $id) : null;
    }

    /** Create or change a reusable review form. @param array{name: string, description?: ?string, items: list<array<string, mixed>>} $data */
    public static function saveTemplate(?\App\Models\ReviewTemplate $t, array $data, User $by): \App\Models\ReviewTemplate
    {
        $items = collect($data['items'] ?? [])->map(fn ($i) => [
            'title' => trim((string) ($i['title'] ?? '')), 'target' => ($i['target'] ?? '') !== '' ? (string) $i['target'] : null, 'weight' => max(1, min(10, (int) ($i['weight'] ?? 1))),
        ])->filter(fn ($i) => $i['title'] !== '')->values()->all();
        if (! $items) {
            throw ValidationException::withMessages(['items' => 'أضف عنصراً واحداً على الأقل.']);
        }
        $t ??= new \App\Models\ReviewTemplate(['created_by' => $by->id]);
        $t->fill(['name' => $data['name'], 'description' => $data['description'] ?? null, 'items' => $items])->save();
        ActivityLogger::log('hr.review_template_saved', null, "نموذج التقييم «{$t->name}» (".count($items).' عنصر)');

        return $t;
    }

    /** @param array{title: string, period_start: string, period_end: string, reviewer_id?: ?int} $data */
    public static function create(User $user, array $data, User $by, ?ReviewCycle $cycle = null, ?\App\Models\ReviewTemplate $form = null): PerformanceReview
    {
        if (($data['reviewer_id'] ?? null) === $user->id) {
            throw ValidationException::withMessages(['reviewer_id' => 'لا يقيّم الموظف نفسه.']);
        }
        $r = PerformanceReview::create($data + ['user_id' => $user->id, 'review_cycle_id' => $cycle?->id, 'status' => 'draft', 'created_by' => $by->id]);
        if ($form) {
            // A copy of the form's items: editable in this review without touching the form.
            foreach ($form->items as $i => $item) {
                $r->goals()->create(['title' => $item['title'], 'target' => $item['target'] ?? null, 'weight' => $item['weight'] ?? 1, 'sort' => $i]);
            }
        } else {
            // Ongoing goals carry over from the person's previous review (without scores).
            $last = PerformanceReview::with('goals')->where('user_id', $user->id)->whereKeyNot($r->id)->latest('period_end')->first();
            foreach ($last?->goals ?? [] as $i => $g) {
                $r->goals()->create(['title' => $g->title, 'target' => $g->target, 'weight' => $g->weight, 'sort' => $i]);
            }
        }
        $user->notify(new TaskNotification(['kind' => 'hr.review', 'title' => "تقييم أداء جديد: {$r->title} — أضف تقييمك الذاتي", 'url' => "/hr/reviews/{$r->id}"]));
        if ($r->reviewer && $r->reviewer_id !== $by->id) {
            $r->reviewer->notify(new TaskNotification(['kind' => 'hr.review', 'title' => "مطلوب منك تقييم {$user->name}: {$r->title}", 'url' => "/hr/reviews/{$r->id}"]));
        }

        return $r;
    }

    public static function locked(PerformanceReview $r): bool
    {
        return $r->status === 'acknowledged' || $r->cycle?->status === 'closed';
    }

    public static function canView(User $u, PerformanceReview $r): bool
    {
        return $r->user_id === $u->id || $r->reviewer_id === $u->id
            || ($u->hasPermission('hr.view') && Employee::for($r->user)->isVisibleTo($u));
    }

    /** The reviewer or HR (edit, scope all) works on the review; never the person themself. */
    public static function canManage(User $u, PerformanceReview $r): bool
    {
        return $r->user_id !== $u->id && ! self::locked($r)
            && ($r->reviewer_id === $u->id || $u->permissionScope('hr.edit') === 'all');
    }

    /** @param array<string, mixed> $data */
    public static function saveFeedback(PerformanceReview $r, array $data, User $by): void
    {
        abort_unless(self::canManage($by, $r), 403);
        if (array_key_exists('reviewer_id', $data)) {
            if ($by->permissionScope('hr.edit') !== 'all') {
                unset($data['reviewer_id']);
            } elseif ((int) $data['reviewer_id'] === $r->user_id) {
                throw ValidationException::withMessages(['reviewer_id' => 'لا يقيّم الموظف نفسه.']);
            }
        }
        $r->update(array_intersect_key($data, array_flip(['strengths', 'improvements', 'summary', 'overall_rating', 'reviewer_id'])));
    }

    /** @param array{title: string, target?: ?string, weight?: int, manager_score?: ?int, comment?: ?string} $data */
    public static function saveGoal(PerformanceReview $r, ?ReviewGoal $g, array $data, User $by): ReviewGoal
    {
        abort_unless(self::canManage($by, $r), 403);
        $g ??= new ReviewGoal(['performance_review_id' => $r->id, 'sort' => (int) $r->goals()->max('sort') + 1]);
        $g->fill(array_intersect_key($data, array_flip(['title', 'target', 'weight', 'manager_score', 'comment'])))->save();

        return $g;
    }

    /** The person's self-assessment and self scores, while the review is a draft. @param array<int, ?int> $scores goal_id => score */
    public static function selfAssess(PerformanceReview $r, User $by, ?string $text, array $scores, bool $submit): void
    {
        abort_unless($r->user_id === $by->id, 403);
        if ($r->status !== 'draft' || self::locked($r)) {
            throw ValidationException::withMessages(['self_assessment' => 'شارك المقيّم التقييم ولا يمكن تعديل التقييم الذاتي.']);
        }
        DB::transaction(function () use ($r, $text, $scores, $submit) {
            $r->update(['self_assessment' => $text] + ($submit ? ['self_submitted_at' => now()] : []));
            foreach ($r->goals as $g) {
                if (array_key_exists($g->id, $scores)) {
                    $g->update(['self_score' => $scores[$g->id]]);
                }
            }
        });
        if ($submit && $r->reviewer) {
            $r->reviewer->notify(new TaskNotification(['kind' => 'hr.review', 'title' => "أرسل {$r->user->name} تقييمه الذاتي: {$r->title}", 'url' => "/hr/reviews/{$r->id}"]));
        }
    }

    public static function share(PerformanceReview $r, User $by): void
    {
        abort_unless(self::canManage($by, $r), 403);
        if ($r->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'شوركت هذه المراجعة من قبل.']);
        }
        if (! $r->overall_rating) {
            throw ValidationException::withMessages(['overall_rating' => 'حدّد التقييم العام قبل المشاركة.']);
        }
        $r->update(['status' => 'shared', 'shared_at' => now()]);
        ActivityLogger::log('hr.review_shared', $r->user, "مشاركة تقييم {$r->user->name}: {$r->title}");
        $r->user->notify(new TaskNotification(['kind' => 'hr.review', 'title' => "تقييم أدائك جاهز: {$r->title}", 'url' => "/hr/reviews/{$r->id}"]));
    }

    public static function acknowledge(PerformanceReview $r, User $by, ?string $comment): void
    {
        abort_unless($r->user_id === $by->id, 403);
        if ($r->status !== 'shared') {
            throw ValidationException::withMessages(['status' => 'التقييم لم يُشارك معك بعد.']);
        }
        $r->update(['status' => 'acknowledged', 'acknowledged_at' => now(), 'employee_comment' => $comment]);
        ActivityLogger::log('hr.review_acknowledged', $r->user, "اطّلع {$r->user->name} على تقييمه: {$r->title}");
        $r->reviewer?->notify(new TaskNotification(['kind' => 'hr.review', 'title' => "اطّلع {$r->user->name} على التقييم", 'url' => "/hr/reviews/{$r->id}"]));
    }

    /** What the system already knows about the period, beside the goals. @return array<string, mixed> */
    public static function metrics(User $u, Carbon $from, Carbon $to): array
    {
        $range = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $time = TimeEntry::where('user_id', $u->id)->whereNotNull('ended_at')->whereBetween('started_at', $range);
        $minutes = (int) (clone $time)->sum('minutes');
        $billable = (int) (clone $time)->where('billable', true)->sum('minutes');
        $done = Task::whereNotNull('completed_at')->whereBetween('completed_at', $range)
            ->whereIn('tasks.id', fn ($q) => $q->select('task_id')->from('task_assignees')->where('user_id', $u->id))->get(['id', 'due_at', 'due_has_time', 'completed_at']);
        $withDue = $done->whereNotNull('due_at');
        $onTime = $withDue->filter(fn ($t) => $t->completed_at->lte($t->due_has_time ? $t->due_at : $t->due_at->copy()->endOfDay()))->count();
        // Contractors keep no hours: no lateness or absence for them.
        $att = ['late' => null, 'absent' => null];
        if ($u->keepsHours()) {
            $days = Attendance::days(collect([$u]), $from, $to->copy()->min(today()));
            $att = Attendance::totals($days[$u->id] ?? []);
        }
        $logs = fn () => WorkLog::where('user_id', $u->id)->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString());
        $ratings = $logs()->whereNotNull('rating');

        return [
            'hours' => round($minutes / 60, 1),
            'billable_pct' => $minutes ? (int) round($billable / $minutes * 100) : null,
            'tasks_done' => $done->count(),
            'on_time_pct' => $withDue->count() ? (int) round($onTime / $withDue->count() * 100) : null,
            'late_days' => $att['late'],
            'absent_days' => $att['absent'],
            'work_log_rating' => ($avg = (clone $ratings)->avg('rating')) !== null ? round((float) $avg, 1) : null,
            'work_logs' => $logs()->count(),
        ];
    }
}
