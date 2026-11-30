<?php

namespace App\Services\Comms;

use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Services\ActivityLogger;
use App\Support\RichText;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Announcements and circulars: the only place that publishes, edits and tracks them.
 *
 * Audience: everyone (active staff, never guests), departments (their employees and head), teams (leader and
 * members) or named people. It is resolved when read, so newcomers see standing announcements.
 * Publishing needs `comms.announce` (any scope, any audience). The author and people with `comms.announce`
 * at scope all manage an announcement (edit, delete, see who read it, remind).
 */
class Announcements
{
    /** How long an ordinary announcement counts as "new" for people who have not opened it. */
    public const FRESH_DAYS = 30;

    public static function canAnnounce(User $user): bool
    {
        return ! $user->is_guest && $user->hasPermission('comms.announce');
    }

    public static function canManage(User $user, Announcement $a): bool
    {
        return ! $user->is_guest && ($user->permissionScope('comms.announce') === 'all'
            || ((int) $a->created_by === $user->id && $user->hasPermission('comms.announce')));
    }

    /** @return array{departments: list<int>, teams: list<int>} */
    public static function groupsOf(User $user): array
    {
        return once(fn () => [
            'departments' => Employee::where('user_id', $user->id)->where('status', '!=', 'left')->whereNotNull('department_id')->pluck('department_id')
                ->merge(Department::where('head_id', $user->id)->pluck('id'))->map(fn ($id) => (int) $id)->unique()->values()->all(),
            'teams' => DB::table('team_members')->where('user_id', $user->id)->pluck('team_id')
                ->merge(Team::where('leader_id', $user->id)->pluck('id'))->map(fn ($id) => (int) $id)->unique()->values()->all(),
        ]);
    }

    public static function inAudience(User $user, Announcement $a): bool
    {
        // Drafts and scheduled announcements are for whoever manages them until they are published.
        if (! $user->is_active || $user->is_guest || ! $a->isPublished()) {
            return false;
        }
        $ids = array_map('intval', (array) $a->audience_ids);

        return match ($a->audience) {
            'all' => true,
            'users' => in_array($user->id, $ids, true),
            'departments' => (bool) array_intersect($ids, self::groupsOf($user)['departments']),
            'teams' => (bool) array_intersect($ids, self::groupsOf($user)['teams']),
            default => false,
        };
    }

    public static function canSee(User $user, Announcement $a): bool
    {
        return self::inAudience($user, $a) || self::canManage($user, $a);
    }

    /** Announcements the user can see, newest first. @return Collection<int, Announcement> */
    public static function visibleTo(User $user): Collection
    {
        if ($user->is_guest) {
            return collect();
        }

        return Announcement::with('author:id,name')->latest('id')->get()->filter(fn (Announcement $a) => self::canSee($user, $a))->values();
    }

    /** The people the announcement is for. @return Collection<int, User> */
    public static function recipients(Announcement $a): Collection
    {
        $ids = array_map('intval', (array) $a->audience_ids);
        $q = User::where('is_active', true)->where('is_guest', false);
        $q = match ($a->audience) {
            'all' => $q,
            'users' => $q->whereIn('id', $ids),
            'departments' => $q->whereIn('id', Employee::whereIn('department_id', $ids)->where('status', '!=', 'left')->pluck('user_id')
                ->merge(Department::whereIn('id', $ids)->pluck('head_id'))->filter()),
            'teams' => $q->whereIn('id', Team::whereIn('id', $ids)->get()->flatMap->memberIds()),
            default => $q->whereRaw('1 = 0'),
        };

        return $q->orderBy('name')->get(['id', 'name']);
    }

    /**
     * $data['mode']: publish (now, the default) | draft | schedule (with publish_at). People hear about it when it is
     * actually published.
     *
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $user): Announcement
    {
        [$mode, $at] = self::timing($data);
        $data = self::clean($data);
        $a = Announcement::create($data + ['created_by' => $user->id, 'publish_at' => $mode === 'schedule' ? $at : null]);
        if ($mode === 'publish') {
            self::publish($a, $user);
        } else {
            ActivityLogger::log('comms.announcement_saved', $a, $mode === 'schedule' ? "جدولة الإعلان «{$a->title}» للنشر {$at->format('Y-m-d H:i')}" : "مسودة إعلان «{$a->title}»");
        }

        return $a;
    }

    /** Put a draft or scheduled announcement in front of its audience now. */
    public static function publish(Announcement $a, ?User $by = null): Announcement
    {
        if ($a->isPublished()) {
            return $a;
        }
        $by ??= $a->author ?? User::where('is_super_admin', true)->orderBy('id')->first();
        $a->forceFill(['published_at' => now(), 'publish_at' => null])->save();
        ActivityLogger::log('comms.announcement_published', $a, "نشر الإعلان «{$a->title}»");
        self::notify($a, self::recipients($a)->where('id', '!=', $a->created_by), $by);
        // The author has read it, and does not have to confirm their own circular.
        if ($a->created_by) {
            AnnouncementRead::updateOrCreate(['announcement_id' => $a->id, 'user_id' => $a->created_by], ['read_at' => now(), 'acknowledged_at' => $a->requires_ack ? now() : null]);
        }

        return $a;
    }

    /** Scheduler: publish what is due. */
    public static function publishDue(): int
    {
        $n = 0;
        foreach (Announcement::whereNull('published_at')->whereNotNull('publish_at')->where('publish_at', '<=', now())->get() as $a) {
            self::publish($a);
            $n++;
        }

        return $n;
    }

    /** @param array<string, mixed> $data @return array{0: string, 1: ?\Illuminate\Support\Carbon} */
    private static function timing(array &$data): array
    {
        $mode = in_array($data['mode'] ?? null, ['draft', 'schedule'], true) ? $data['mode'] : 'publish';
        $at = null;
        if ($mode === 'schedule') {
            $at = ! empty($data['publish_at']) ? \Illuminate\Support\Carbon::parse($data['publish_at']) : null;
            if (! $at || $at->isPast()) {
                throw ValidationException::withMessages(['publish_at' => 'اختر تاريخاً ووقتاً قادمين للنشر.']);
            }
        }
        unset($data['mode'], $data['publish_at']);

        return [$mode, $at];
    }

    /** @param array<string, mixed> $data */
    public static function update(Announcement $a, array $data, User $user): Announcement
    {
        // Not published yet: a plain save (and maybe a new timing); nobody is told until it goes out.
        if (! $a->isPublished()) {
            [$mode, $at] = self::timing($data);
            $a->fill(self::clean($data));
            $a->publish_at = $mode === 'schedule' ? $at : null;
            $a->save();
            if ($mode === 'publish') {
                self::publish($a, $user);
            }

            return $a;
        }
        unset($data['mode'], $data['publish_at']);
        $before = self::recipients($a)->pluck('id');
        $a->fill(self::clean($data));
        $important = $a->isDirty(['title', 'body', 'requires_ack']);
        if ($important) {
            $a->edited_at = now();
        }
        $a->save();
        if ($changes = ActivityLogger::diff($a)) {
            ActivityLogger::log('comms.announcement_updated', $a, "تعديل الإعلان «{$a->title}»", array_diff_key($changes, array_flip(['body', 'body_text'])) ?: null);
        }
        // People added to the audience hear about it; a circular whose text changed needs confirming again.
        $added = self::recipients($a)->whereNotIn('id', $before)->where('id', '!=', $user->id);
        self::notify($a, $added, $user);
        if ($a->requires_ack && $a->wasChanged(['title', 'body'])) {
            AnnouncementRead::where('announcement_id', $a->id)->whereNotIn('user_id', array_filter([$user->id, $a->created_by]))->update(['acknowledged_at' => null]);
            AnnouncementRead::updateOrCreate(['announcement_id' => $a->id, 'user_id' => $a->created_by], ['acknowledged_at' => now()]);
            self::notify($a, self::recipients($a)->where('id', '!=', $user->id)->whereNotIn('id', $added->pluck('id')), $user, 'announcement.updated');
        }

        return $a;
    }

    public static function delete(Announcement $a): void
    {
        $a->delete();
        ActivityLogger::log('comms.announcement_deleted', $a, "حذف الإعلان «{$a->title}»");
    }

    public static function markRead(Announcement $a, User $user): void
    {
        $r = AnnouncementRead::firstOrNew(['announcement_id' => $a->id, 'user_id' => $user->id]);
        $r->read_at ??= now();
        $r->save();
        $user->unreadNotifications()->where('data->announcement_id', $a->id)->update(['read_at' => now()]);
    }

    public static function acknowledge(Announcement $a, User $user): void
    {
        if (! $a->requires_ack || ! self::inAudience($user, $a)) {
            throw ValidationException::withMessages(['announcement' => 'هذا الإعلان لا يحتاج تأكيد اطلاع منك.']);
        }
        $r = AnnouncementRead::firstOrNew(['announcement_id' => $a->id, 'user_id' => $user->id]);
        $r->read_at ??= now();
        $r->acknowledged_at ??= now();
        $r->save();
    }

    /** Who opened it and who confirmed it. @return list<array<string, mixed>> */
    public static function tracking(Announcement $a): array
    {
        $reads = AnnouncementRead::where('announcement_id', $a->id)->get()->keyBy('user_id');

        return self::recipients($a)->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name,
            'read_at' => $reads->get($u->id)?->read_at?->toIso8601String(),
            'acknowledged_at' => $reads->get($u->id)?->acknowledged_at?->toIso8601String(),
        ])->values()->all();
    }

    /** Remind people who have not confirmed (or not opened) it; each person at most once a day. */
    public static function remind(Announcement $a, User $by): int
    {
        $reads = AnnouncementRead::where('announcement_id', $a->id)->get()->keyBy('user_id');
        $pending = self::recipients($a)->filter(function (User $u) use ($a, $reads, $by) {
            $r = $reads->get($u->id);
            $done = $a->requires_ack ? $r?->acknowledged_at : $r?->read_at;

            return $u->id !== $by->id && ! $done && ! ($r?->reminded_at && $r->reminded_at->gt(now()->subDay()));
        });
        foreach ($pending as $u) {
            AnnouncementRead::updateOrCreate(['announcement_id' => $a->id, 'user_id' => $u->id], ['reminded_at' => now()]);
        }
        self::notify($a, $pending, $by, 'announcement.reminder');

        return $pending->count();
    }

    /** Sidebar badge: announcements for the user that they have not opened (recent ones, pinned ones and circulars to confirm). */
    public static function unreadCount(User $user): int
    {
        if ($user->is_guest) {
            return 0;
        }
        $read = AnnouncementRead::where('user_id', $user->id)->whereNotNull('read_at')->pluck('announcement_id')->flip();

        return self::visibleTo($user)->filter(fn (Announcement $a) => ! isset($read[$a->id]) && self::inAudience($user, $a)
            && (($a->published_at ?? $a->created_at)->gt(now()->subDays(self::FRESH_DAYS)) || $a->isPinned() || $a->requires_ack))->count();
    }

    /** Circulars the user still has to confirm. @return Collection<int, Announcement> */
    public static function pendingAck(User $user): Collection
    {
        if ($user->is_guest) {
            return collect();
        }
        $acked = AnnouncementRead::where('user_id', $user->id)->whereNotNull('acknowledged_at')->pluck('announcement_id')->flip();

        return self::visibleTo($user)->filter(fn (Announcement $a) => $a->requires_ack && ! isset($acked[$a->id]) && self::inAudience($user, $a))->values();
    }

    /** Label of the audience for lists. */
    public static function audienceLabel(Announcement $a): string
    {
        $ids = (array) $a->audience_ids;

        return match ($a->audience) {
            'all' => 'الجميع',
            'departments' => 'قسم: '.Department::whereIn('id', $ids)->pluck('name')->join('، '),
            'teams' => 'فريق: '.Team::whereIn('id', $ids)->pluck('name')->join('، '),
            'users' => count($ids) === 1 ? (string) User::whereKey($ids[0])->value('name') : count($ids).' أشخاص',
            default => '',
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function clean(array $data): array
    {
        if (array_key_exists('body', $data)) {
            $data['body'] = RichText::normalize($data['body']);
            $data['body_text'] = $data['body'] ? RichText::toPlain($data['body']) : null;
        }
        if (isset($data['audience'])) {
            $data['audience_ids'] = $data['audience'] === 'all' ? null : array_values(array_unique(array_map('intval', (array) ($data['audience_ids'] ?? []))));
            if ($data['audience'] !== 'all' && ! $data['audience_ids']) {
                throw ValidationException::withMessages(['audience_ids' => 'اختر من يصله الإعلان.']);
            }
        }
        if (array_key_exists('requires_ack', $data) && ! $data['requires_ack']) {
            $data['ack_due'] = null;
        }

        return $data;
    }

    /** @param iterable<User> $people */
    private static function notify(Announcement $a, iterable $people, User $by, string $kind = 'announcement.new'): void
    {
        $title = match ($kind) {
            'announcement.reminder' => ($a->requires_ack ? 'تذكير بتأكيد الاطلاع: ' : 'تذكير: ').$a->title,
            'announcement.updated' => 'تعديل على تعميم يحتاج اطلاعك: '.$a->title,
            default => (Announcement::KINDS[$a->kind] ?? 'إعلان').': '.$a->title,
        };
        foreach ($people as $u) {
            $u->notify(new TaskNotification([
                'kind' => $kind, 'title' => $title, 'body' => RichText::excerpt($a->body, 140),
                'url' => "/announcements/{$a->id}", 'announcement_id' => $a->id, 'actor' => $by->name,
            ]));
        }
    }
}
