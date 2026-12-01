<?php

namespace App\Services\Comms;

use App\Models\Attachment;
use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\Project;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that creates channels, posts and changes messages, and keeps read state.
 *
 * Access: chat users are active staff (not guests) with `comms.view`. General and public channels are
 * readable by every chat user; every other channel by its members only — no one, the super admin included,
 * reads a private channel or a direct message they are not part of.
 * Department and project channels are created and their members kept in step by syncAuto().
 */
class Chat
{
    public const REACTIONS = ['👍', '❤️', '😂', '🎉', '👀', '✅', '🙏', '🔥'];

    public const PAGE = 50;

    /** People who may use the chat. */
    public static function users(): Builder
    {
        return User::where('is_active', true)->where('is_guest', false)
            ->where(fn ($q) => $q->where('is_super_admin', true)->orWhereHas('grants', fn ($g) => $g->where('permission', 'comms.view')));
    }

    public static function canUse(User $user): bool
    {
        return $user->is_active && ! $user->is_guest && $user->hasPermission('comms.view');
    }

    public static function member(Channel $channel, User $user): ?ChannelMember
    {
        return ChannelMember::where('channel_id', $channel->id)->where('user_id', $user->id)->first();
    }

    public static function canRead(User $user, Channel $channel): bool
    {
        if (! self::canUse($user)) {
            return false;
        }

        return $channel->isOpen() || self::member($channel, $user) !== null;
    }

    public static function canPost(User $user, Channel $channel): bool
    {
        return $channel->archived_at === null && self::canRead($user, $channel);
    }

    /** Rename, change the topic, add / remove members, archive: public and private channels only. */
    public static function canManage(User $user, Channel $channel): bool
    {
        if (! in_array($channel->type, ['public', 'private'], true) || ! self::canRead($user, $channel)) {
            return false;
        }

        return $user->is_super_admin || (int) $channel->created_by === $user->id || (bool) self::member($channel, $user)?->is_admin;
    }

    // ---------------------------------------------------------------- automatic channels

    /** Create / update the general, department and project channels and their members. Cheap enough to run on every chat visit; throttled to once a minute. */
    public static function syncAuto(bool $force = false): void
    {
        if (! $force && ! Cache::add('chat:synced', 1, 60)) {
            return;
        }
        $chatUsers = self::users()->pluck('id')->all();

        $general = Channel::firstOrCreate(['type' => 'general'], ['name' => 'عام', 'topic' => 'قناة كل فريق Insight Media']);
        self::syncMembers($general, $chatUsers);

        foreach (Department::all() as $d) {
            $c = Channel::firstOrCreate(['type' => 'department', 'department_id' => $d->id], ['name' => $d->name]);
            if ($c->name !== $d->name) {
                $c->update(['name' => $d->name]);
            }
            $ids = Employee::where('department_id', $d->id)->where('status', '!=', 'left')->pluck('user_id')->push($d->head_id)->filter()->all();
            self::syncMembers($c, array_intersect($ids, $chatUsers));
        }
        Channel::where('type', 'department')->whereNull('department_id')->whereNull('archived_at')->update(['archived_at' => now()]);

        $projects = Project::withTrashed()->with('members:id')->get();
        foreach ($projects as $p) {
            $closed = $p->trashed() || in_array($p->status, ['completed', 'cancelled'], true);
            $c = Channel::where('type', 'project')->where('project_id', $p->id)->first();
            if (! $c && $closed) {
                continue; // no channel for projects that ended before chat existed
            }
            $c ??= Channel::create(['type' => 'project', 'project_id' => $p->id, 'name' => $p->name]);
            $c->fill(['name' => $p->name, 'archived_at' => $closed ? ($c->archived_at ?? now()) : null])->save();
            $ids = $p->members->pluck('id')->push($p->manager_id)->filter()->all();
            self::syncMembers($c, array_intersect($ids, $chatUsers));
        }
    }

    /** @param array<int, int> $ids */
    private static function syncMembers(Channel $channel, array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $current = ChannelMember::where('channel_id', $channel->id)->pluck('user_id')->all();
        foreach (array_diff($ids, $current) as $id) {
            // New members start with the channel read, so history does not show as unread.
            ChannelMember::create(['channel_id' => $channel->id, 'user_id' => $id, 'last_read_message_id' => (int) $channel->messages()->max('id')]);
        }
        if ($gone = array_diff($current, $ids)) {
            ChannelMember::where('channel_id', $channel->id)->whereIn('user_id', $gone)->delete();
        }
    }

    // ---------------------------------------------------------------- channels

    /**
     * Channels shown in the user's sidebar (the ones they belong to) with unread counts.
     *
     * @return list<array<string, mixed>>
     */
    public static function sidebar(User $user): array
    {
        $memberships = ChannelMember::where('user_id', $user->id)->get()->keyBy('channel_id');
        $channels = Channel::whereIn('id', $memberships->keys())->with('members:id,name,last_seen_at')->get();
        $unread = self::unreadCounts($user, $memberships);
        $mentions = self::unreadMentionChannels($user);

        return $channels->map(function (Channel $c) use ($user, $memberships, $unread, $mentions) {
            $other = $c->type === 'dm' ? ($c->members->firstWhere('id', '!=', $user->id) ?? $c->members->first()) : null;

            return [
                'id' => $c->id,
                'type' => $c->type,
                'name' => $c->label($user),
                'archived' => $c->archived_at !== null,
                'muted' => (bool) $memberships[$c->id]->muted,
                'unread' => $unread[$c->id] ?? 0,
                'mention' => in_array($c->id, $mentions, true),
                'online' => $other?->isOnline() ?? false,
                'user_id' => $other?->id,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ];
        })->sortBy(fn ($c) => [$c['archived'] ? 1 : 0, $c['type'] === 'dm' ? 1 : 0, $c['type'] === 'general' ? 0 : 1, $c['type'] === 'dm' ? -strtotime((string) $c['last_message_at']) : 0, $c['name']])
            ->values()->all();
    }

    /** @return array<int, int> channel id => unread top-level messages from others */
    public static function unreadCounts(User $user, ?Collection $memberships = null): array
    {
        return Message::query()
            ->join('channel_members as cm', fn ($j) => $j->on('cm.channel_id', '=', 'messages.channel_id')->where('cm.user_id', $user->id))
            ->whereColumn('messages.id', '>', 'cm.last_read_message_id')
            ->whereNull('messages.parent_id')
            ->where(fn ($q) => $q->whereNull('messages.user_id')->orWhere('messages.user_id', '!=', $user->id))
            ->groupBy('messages.channel_id')
            ->selectRaw('messages.channel_id, count(*) as n')
            ->pluck('n', 'messages.channel_id')->map(fn ($n) => (int) $n)->all();
    }

    /** Channels holding an unread chat notification for the user (mentions, direct messages, replies). @return list<int> */
    private static function unreadMentionChannels(User $user): array
    {
        return $user->unreadNotifications()->where('data->kind', 'chat.mention')->get()
            ->map(fn ($n) => (int) ($n->data['channel_id'] ?? 0))->unique()->values()->all();
    }

    /** Sidebar badge: unread messages in channels that are not muted. */
    public static function unreadTotal(User $user, ?array $counts = null): int
    {
        if (! self::canUse($user)) {
            return 0;
        }
        $muted = ChannelMember::where('user_id', $user->id)->where('muted', true)->pluck('channel_id')->all();

        return array_sum(array_diff_key($counts ?? self::unreadCounts($user), array_flip($muted)));
    }

    /** Public channels the user can join. @return list<array<string, mixed>> */
    public static function browse(User $user): array
    {
        $mine = ChannelMember::where('user_id', $user->id)->pluck('channel_id');

        return Channel::where('type', 'public')->whereNull('archived_at')->whereNotIn('id', $mine)->withCount('memberships')->orderBy('name')->get()
            ->map(fn (Channel $c) => ['id' => $c->id, 'name' => $c->name, 'topic' => $c->topic, 'members' => $c->memberships_count])->all();
    }

    /** @param array{name: string, type: string, topic?: ?string, members?: array<int, int>} $data */
    public static function create(array $data, User $user): Channel
    {
        $name = trim($data['name']);
        if (Channel::whereIn('type', ['public', 'private', 'general'])->where('name', $name)->whereNull('archived_at')->exists()) {
            throw ValidationException::withMessages(['name' => 'توجد قناة بهذا الاسم.']);
        }

        return DB::transaction(function () use ($data, $user, $name) {
            $c = Channel::create(['type' => $data['type'], 'name' => $name, 'topic' => $data['topic'] ?? null, 'created_by' => $user->id]);
            ChannelMember::create(['channel_id' => $c->id, 'user_id' => $user->id, 'is_admin' => true]);
            self::addMembers($c, $data['members'] ?? []);
            ActivityLogger::log('comms.channel_created', $c, "إنشاء القناة «{$c->name}»");

            return $c;
        });
    }

    /** @param array{name?: string, topic?: ?string} $data */
    public static function update(Channel $c, array $data): Channel
    {
        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
            if (Channel::whereIn('type', ['public', 'private', 'general'])->where('name', $data['name'])->whereKeyNot($c->id)->whereNull('archived_at')->exists()) {
                throw ValidationException::withMessages(['name' => 'توجد قناة بهذا الاسم.']);
            }
        }
        $c->fill($data)->save();
        if ($changes = ActivityLogger::diff($c)) {
            ActivityLogger::log('comms.channel_updated', $c, "تعديل القناة «{$c->name}»", $changes);
        }

        return $c;
    }

    /** @param array<int, int> $ids */
    public static function addMembers(Channel $c, array $ids): int
    {
        $allowed = self::users()->whereIn('id', $ids)->pluck('id');
        $last = (int) $c->messages()->max('id');
        $added = 0;
        foreach ($allowed as $id) {
            $m = ChannelMember::firstOrCreate(['channel_id' => $c->id, 'user_id' => $id], ['last_read_message_id' => $last]);
            $added += (int) $m->wasRecentlyCreated;
        }

        return $added;
    }

    public static function removeMember(Channel $c, int $userId): void
    {
        $left = ChannelMember::where('channel_id', $c->id)->where('user_id', '!=', $userId);
        if ($c->type === 'private' && ! (clone $left)->exists()) {
            throw ValidationException::withMessages(['member' => 'لا يمكن أن تبقى القناة الخاصة بلا أعضاء؛ أرشفها بدلاً من ذلك.']);
        }
        ChannelMember::where('channel_id', $c->id)->where('user_id', $userId)->delete();
        // Someone must still be able to manage a private channel.
        if ($c->type === 'private' && ! ChannelMember::where('channel_id', $c->id)->where('is_admin', true)->exists()) {
            ChannelMember::where('channel_id', $c->id)->oldest('id')->first()?->update(['is_admin' => true]);
        }
    }

    public static function join(Channel $c, User $user): void
    {
        if ($c->type !== 'public' || $c->archived_at) {
            throw ValidationException::withMessages(['channel' => 'لا يمكن الانضمام إلى هذه القناة.']);
        }
        self::addMembers($c, [$user->id]);
    }

    public static function leave(Channel $c, User $user): void
    {
        if (! in_array($c->type, ['public', 'private'], true)) {
            throw ValidationException::withMessages(['channel' => 'أعضاء هذه القناة يتبعون القسم أو المشروع ولا يمكن مغادرتها.']);
        }
        self::removeMember($c, $user->id);
    }

    public static function archive(Channel $c, bool $archive = true): void
    {
        $c->update(['archived_at' => $archive ? now() : null]);
        ActivityLogger::log($archive ? 'comms.channel_archived' : 'comms.channel_restored', $c, ($archive ? 'أرشفة' : 'استعادة').' القناة «'.$c->name.'»');
    }

    /** The direct-message channel between two people (created on first use). */
    public static function dm(User $user, User $other): Channel
    {
        if (! self::canUse($other) && $other->id !== $user->id) {
            throw ValidationException::withMessages(['user' => 'هذا الشخص لا يستخدم التواصل الداخلي.']);
        }

        return DB::transaction(function () use ($user, $other) {
            $c = Channel::firstOrCreate(['dm_key' => Channel::dmKey($user->id, $other->id)], ['type' => 'dm', 'created_by' => $user->id]);
            foreach (array_unique([$user->id, $other->id]) as $id) {
                ChannelMember::firstOrCreate(['channel_id' => $c->id, 'user_id' => $id]);
            }

            return $c;
        });
    }

    public static function setMuted(Channel $c, User $user, bool $muted): void
    {
        ChannelMember::where('channel_id', $c->id)->where('user_id', $user->id)->update(['muted' => $muted]);
    }

    /** Mark everything up to the message as read (never moves the pointer back). Clears the channel's chat notifications. */
    public static function markRead(Channel $c, User $user, ?int $upTo = null): void
    {
        $upTo ??= (int) $c->messages()->withTrashed()->max('id');
        ChannelMember::where('channel_id', $c->id)->where('user_id', $user->id)->where('last_read_message_id', '<', $upTo)->update(['last_read_message_id' => $upTo]);
        $user->unreadNotifications()->where('data->channel_id', $c->id)->whereIn('data->kind', ['chat.mention', 'chat.dm'])->update(['read_at' => now()]);
    }

    // ---------------------------------------------------------------- messages

    /**
     * Post a message or a thread reply.
     *
     * @param  array<int, int>  $attachmentIds  files already uploaded to the channel by the author
     */
    public static function post(Channel $c, User $user, mixed $body, ?int $parentId = null, array $attachmentIds = []): Message
    {
        if (! self::canPost($user, $c)) {
            throw ValidationException::withMessages(['body' => $c->archived_at ? 'القناة مؤرشفة.' : 'لا يمكنك الكتابة في هذه القناة.']);
        }
        $doc = RichText::normalize($body);
        $files = self::ownFiles($c, $user, $attachmentIds);
        if (! $doc && ! $files) {
            throw ValidationException::withMessages(['body' => 'اكتب رسالة أو أرفق ملفاً.']);
        }
        $parent = null;
        if ($parentId) {
            $parent = Message::withTrashed()->where('channel_id', $c->id)->findOrFail($parentId);
            $parent = $parent->parent_id ? Message::withTrashed()->findOrFail($parent->parent_id) : $parent;
        }

        $m = DB::transaction(function () use ($c, $user, $doc, $files, $parent) {
            if ($c->isOpen()) {
                self::addMembers($c, [$user->id]); // writing in a public channel joins it
            }
            $m = Message::create([
                'channel_id' => $c->id, 'user_id' => $user->id, 'parent_id' => $parent?->id,
                'body' => $doc, 'body_text' => $doc ? RichText::toPlain($doc) : null, 'attachment_ids' => $files ?: null,
            ]);
            if ($parent) {
                $parent->forceFill(['last_reply_at' => $m->created_at])->save(); // also bumps updated_at for pollers
            } else {
                $c->forceFill(['last_message_at' => $m->created_at])->save();
                ChannelMember::where('channel_id', $c->id)->where('user_id', $user->id)->update(['last_read_message_id' => $m->id]);
            }

            return $m;
        });
        ChatNotifier::posted($m, $c, $user, $parent);

        return $m;
    }

    public static function canEdit(User $user, Message $m): bool
    {
        return ! $m->trashed() && (int) $m->user_id === $user->id && $m->channel->archived_at === null;
    }

    public static function canDelete(User $user, Message $m): bool
    {
        return ! $m->trashed() && ((int) $m->user_id === $user->id || self::canManage($user, $m->channel));
    }

    public static function edit(Message $m, mixed $body, User $user): Message
    {
        $doc = RichText::normalize($body);
        if (! $doc && ! $m->attachment_ids) {
            throw ValidationException::withMessages(['body' => 'الرسالة فارغة؛ احذفها بدلاً من ذلك.']);
        }
        $before = $m->body;
        $m->update(['body' => $doc, 'body_text' => $doc ? RichText::toPlain($doc) : null, 'edited_at' => now()]);
        ChatNotifier::mentions($m, $m->channel, $user, RichText::mentions($before));

        return $m;
    }

    public static function delete(Message $m, User $user): void
    {
        $m->delete();
        if ((int) $m->user_id !== $user->id) {
            ActivityLogger::log('comms.message_deleted', $m->channel, "حذف رسالة {$m->user?->name} من «{$m->channel->label($user)}»");
        }
    }

    public static function react(Message $m, User $user, string $emoji): void
    {
        if (! in_array($emoji, self::REACTIONS, true)) {
            throw ValidationException::withMessages(['emoji' => 'تفاعل غير معروف.']);
        }
        $existing = MessageReaction::where(['message_id' => $m->id, 'user_id' => $user->id, 'emoji' => $emoji])->first();
        $existing ? $existing->delete() : MessageReaction::create(['message_id' => $m->id, 'user_id' => $user->id, 'emoji' => $emoji]);
        $m->touch();
    }

    /** Only files the author uploaded to this channel (and not already used by another message). @return list<int> */
    private static function ownFiles(Channel $c, User $user, array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $found = Attachment::where('attachable_type', 'channel')->where('attachable_id', $c->id)->where('uploaded_by', $user->id)
            ->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($found) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['attachment_ids' => 'بعض الملفات غير موجودة في هذه القناة.']);
        }

        return $found;
    }

    // ---------------------------------------------------------------- reading

    /** @return Builder<Message> */
    public static function query(Channel $c): Builder
    {
        return Message::withTrashed()->where('channel_id', $c->id)
            ->with(['user:id,name', 'reactions.user:id,name', 'task:id,client_id,seq,title', 'task.client:id,task_prefix'])
            ->withCount('replies');
    }

    /**
     * @param  iterable<Message>  $messages
     * @return list<array<string, mixed>>
     */
    public static function payload(iterable $messages, User $user): array
    {
        $messages = collect($messages);
        $fileIds = $messages->flatMap(fn (Message $m) => $m->trashed() ? [] : (array) $m->attachment_ids)->unique()->all();
        $files = $fileIds ? Attachment::whereIn('id', $fileIds)->get()->keyBy('id') : collect();
        $manage = [];

        return $messages->map(function (Message $m) use ($user, $files, &$manage) {
            $manage[$m->channel_id] ??= $m->relationLoaded('channel') ? self::canManage($user, $m->channel) : self::canManage($user, Channel::find($m->channel_id));
            $deleted = $m->trashed();

            return [
                'id' => $m->id,
                'parent_id' => $m->parent_id,
                'user' => $m->user ? ['id' => $m->user->id, 'name' => $m->user->name] : null,
                'body' => $deleted ? null : $m->body,
                'deleted' => $deleted,
                'edited' => $m->edited_at !== null,
                'created_at' => $m->created_at->toIso8601String(),
                'reply_count' => (int) ($m->replies_count ?? 0),
                'last_reply_at' => $m->last_reply_at?->toIso8601String(),
                'files' => $deleted ? [] : collect((array) $m->attachment_ids)->map(fn ($id) => $files->get($id))->filter()->map(fn (Attachment $a) => [
                    'id' => $a->id, 'name' => $a->name, 'mime' => $a->mime, 'size' => $a->size, 'status' => $a->status,
                    'image' => str_starts_with((string) $a->mime, 'image/'), 'src' => "/attachments/{$a->id}/inline", 'open' => "/attachments/{$a->id}/open",
                ])->values()->all(),
                'reactions' => $deleted ? [] : $m->reactions->groupBy('emoji')->map(fn ($rs, $emoji) => [
                    'emoji' => $emoji, 'count' => $rs->count(), 'mine' => $rs->contains('user_id', $user->id), 'names' => $rs->map(fn ($r) => $r->user?->name)->filter()->values()->all(),
                ])->values()->all(),
                'task' => $m->task ? ['id' => $m->task->id, 'code' => $m->task->code(), 'title' => $m->task->title] : null,
                'can_edit' => ! $deleted && (int) $m->user_id === $user->id,
                'can_delete' => ! $deleted && ((int) $m->user_id === $user->id || $manage[$m->channel_id]),
            ];
        })->values()->all();
    }

    /** Search messages in every channel the user can read. @return list<array<string, mixed>> */
    public static function search(User $user, string $q, int $limit = 30): array
    {
        $mine = ChannelMember::where('user_id', $user->id)->pluck('channel_id');
        $open = Channel::whereIn('type', ['general', 'public'])->pluck('id');
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        return Message::whereIn('channel_id', $mine->merge($open)->unique())->where('body_text', 'like', $like)
            ->with(['user:id,name', 'channel.members:id,name'])->latest('id')->limit($limit)->get()
            ->map(fn (Message $m) => [
                'id' => $m->id, 'channel_id' => $m->channel_id, 'channel' => $m->channel->label($user), 'channel_type' => $m->channel->type,
                'parent_id' => $m->parent_id, 'user' => $m->user?->name, 'text' => mb_substr((string) $m->body_text, 0, 200), 'created_at' => $m->created_at->toIso8601String(),
            ])->all();
    }
}
