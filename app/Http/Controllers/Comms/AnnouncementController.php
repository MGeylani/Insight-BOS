<?php

namespace App\Http\Controllers\Comms;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\Department;
use App\Models\Team;
use App\Models\User;
use App\Services\Comms\Announcements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Announcements and circulars: every staff member reads the ones meant for them; `comms.announce` publishes. */
class AnnouncementController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user->is_guest, 403);
        $filter = $request->input('filter');
        $reads = AnnouncementRead::where('user_id', $user->id)->get()->keyBy('announcement_id');
        $list = Announcements::visibleTo($user)
            ->map(fn (Announcement $a) => $this->row($a, $user, $reads[$a->id] ?? null))
            ->filter(fn ($r) => match ($filter) {
                'unread' => ! $r['read'],
                'ack' => $r['requires_ack'] && ! $r['acknowledged'] && $r['for_me'],
                'mine' => $r['mine'],
                default => true,
            })
            ->sortByDesc(fn ($r) => [$r['pinned'] ? 1 : 0, $r['id']])->values();

        return Inertia::render('comms/Announcements', [
            'announcements' => $list,
            'filter' => $filter,
            'canAnnounce' => Announcements::canAnnounce($user),
            'options' => $this->options($user),
        ]);
    }

    public function show(Request $request, Announcement $announcement): Response
    {
        $user = $request->user();
        abort_unless(Announcements::canSee($user, $announcement), 403);
        Announcements::markRead($announcement, $user);
        $read = AnnouncementRead::where('announcement_id', $announcement->id)->where('user_id', $user->id)->first();
        $manage = Announcements::canManage($user, $announcement);

        return Inertia::render('comms/AnnouncementShow', [
            'announcement' => $this->row($announcement, $user, $read) + [
                'body' => $announcement->body,
                'audience_value' => $announcement->audience,
                'audience_ids' => $announcement->audience_ids ?? [],
                'pinned_until' => $announcement->pinned_until?->toDateString(),
                'edited_at' => $announcement->edited_at?->toIso8601String(),
            ],
            'tracking' => $manage ? Announcements::tracking($announcement) : null,
            'files' => \App\Services\Storage\Attachments::payload($announcement, $user),
            'canManage' => $manage,
            'options' => $manage ? $this->options($user) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Announcements::canAnnounce($request->user()), 403);
        $a = Announcements::create($this->validated($request), $request->user());

        return redirect("/announcements/{$a->id}")->with('success', match ($a->state()) {
            'draft' => 'حُفظت المسودة. لن يراها أحد حتى تنشرها.',
            'scheduled' => 'جُدول الإعلان للنشر '.$a->publish_at->format('Y-m-d H:i').'.',
            default => 'نُشر الإعلان وأُبلغ المعنيون.',
        });
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless(Announcements::canManage($request->user(), $announcement), 403);
        Announcements::update($announcement, $this->validated($request), $request->user());

        return back()->with('success', 'حُفظ الإعلان.');
    }

    /** Publish a draft or a scheduled announcement now. */
    public function publish(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless(Announcements::canManage($request->user(), $announcement), 403);
        Announcements::publish($announcement, $request->user());

        return back()->with('success', 'نُشر الإعلان وأُبلغ المعنيون.');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless(Announcements::canManage($request->user(), $announcement), 403);
        Announcements::delete($announcement);

        return redirect('/announcements')->with('success', 'حُذف الإعلان.');
    }

    public function acknowledge(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless(Announcements::canSee($request->user(), $announcement), 403);
        Announcements::acknowledge($announcement, $request->user());

        return back()->with('success', 'شكراً، سُجّل اطلاعك.');
    }

    public function remind(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless(Announcements::canManage($request->user(), $announcement), 403);
        $n = Announcements::remind($announcement, $request->user());

        return back()->with('success', $n ? "أُرسل تذكير إلى $n." : 'لا أحد ينتظر التذكير (أو ذُكِّروا خلال آخر 24 ساعة).');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'array'],
            'kind' => ['required', Rule::in(array_keys(Announcement::KINDS))],
            'audience' => ['required', Rule::in(array_keys(Announcement::AUDIENCES))],
            'audience_ids' => ['nullable', 'array'],
            'audience_ids.*' => ['integer'],
            'pinned' => ['boolean'],
            'pinned_until' => ['nullable', 'date'],
            'requires_ack' => ['boolean'],
            'ack_due' => ['nullable', 'date'],
            'mode' => ['nullable', Rule::in(['publish', 'draft', 'schedule'])],
            'publish_at' => ['nullable', 'date'],
        ]);
    }

    /** @return array<string, mixed> */
    private function row(Announcement $a, User $user, ?AnnouncementRead $r): array
    {
        $mine = (int) $a->created_by === $user->id;
        $forMe = Announcements::inAudience($user, $a);
        $stats = null;
        if (Announcements::canManage($user, $a)) {
            $people = Announcements::recipients($a)->pluck('id');
            $reads = AnnouncementRead::where('announcement_id', $a->id)->whereIn('user_id', $people)->get();
            $stats = ['total' => $people->count(), 'read' => $reads->whereNotNull('read_at')->count(), 'acknowledged' => $reads->whereNotNull('acknowledged_at')->count()];
        }

        return [
            'id' => $a->id,
            'title' => $a->title,
            'excerpt' => \App\Support\RichText::excerpt($a->body, 220),
            'kind' => $a->kind,
            'kind_label' => Announcement::KINDS[$a->kind] ?? $a->kind,
            'audience' => Announcements::audienceLabel($a),
            'pinned' => $a->isPinned(),
            'requires_ack' => $a->requires_ack,
            'ack_due' => $a->ack_due?->toDateString(),
            'author' => $a->author?->name,
            'created_at' => ($a->published_at ?? $a->created_at)->toIso8601String(),
            'state' => $a->state(),
            'publish_at' => $a->publish_at?->format('Y-m-d\TH:i'),
            'read' => (bool) $r?->read_at || $mine,
            'acknowledged' => (bool) $r?->acknowledged_at,
            'for_me' => $forMe,
            'mine' => $mine,
            'stats' => $stats,
        ];
    }

    /** @return array<string, mixed> */
    private function options(User $user): array
    {
        return [
            'kinds' => Announcement::KINDS,
            'audiences' => Announcement::AUDIENCES,
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'teams' => Team::orderBy('name')->get(['id', 'name']),
            'people' => User::where('is_active', true)->where('is_guest', false)->orderBy('name')->get(['id', 'name']),
        ];
    }
}
