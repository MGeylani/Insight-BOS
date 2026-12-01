<?php

namespace App\Http\Controllers\Comms;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Message;
use App\Models\TaskList;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Comms\Chat;
use App\Services\Storage\Attachments;
use App\Services\Tasks\TaskPresenter;
use App\Services\Tasks\Tasks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Internal chat. The page is an Inertia visit; messages are sent and polled as JSON (no WebSockets on the hosting). */
class ChatController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Chat::canUse($user), 403);
        Chat::syncAuto();
        $last = $request->session()->get('chat.last');
        $c = ($last ? Channel::find($last) : null);
        if (! $c || ! Chat::canRead($user, $c)) {
            $c = Channel::where('type', 'general')->first();
        }

        return redirect("/chat/{$c->id}");
    }

    public function show(Request $request, Channel $channel): Response
    {
        $user = $request->user();
        Chat::syncAuto();
        abort_unless(Chat::canRead($user, $channel), 403);
        $request->session()->put('chat.last', $channel->id);

        // Open at a given message (from a notification or search) when it is older than the last page.
        $focus = $request->integer('m') ?: null;
        $q = Chat::query($channel)->whereNull('parent_id');
        if ($focus && ($fm = Message::withTrashed()->where('channel_id', $channel->id)->find($focus))) {
            $rootId = $fm->parent_id ?? $fm->id;
            $older = (clone $q)->where('id', '<', $rootId)->latest('id')->limit(15)->get();
            $rest = (clone $q)->where('id', '>=', $rootId)->oldest('id')->limit(200)->get();
            $messages = $older->reverse()->concat($rest);
            $hasMore = $older->count() === 15;
        } else {
            $messages = (clone $q)->latest('id')->limit(Chat::PAGE + 1)->get();
            $hasMore = $messages->count() > Chat::PAGE;
            $messages = $messages->take(Chat::PAGE)->reverse();
        }
        $member = Chat::member($channel, $user);
        $lastRead = $member?->last_read_message_id ?? 0;
        if ($member) {
            Chat::markRead($channel, $user);
        }

        $members = $channel->members()->orderBy('name')->get(['users.id', 'users.name', 'users.last_seen_at']);

        return Inertia::render('comms/Chat', [
            'channel' => [
                'id' => $channel->id, 'type' => $channel->type, 'type_label' => Channel::TYPES[$channel->type], 'name' => $channel->label($user),
                'topic' => $channel->topic, 'archived' => $channel->archived_at !== null,
                'project' => $channel->project ? ['id' => $channel->project->id, 'name' => $channel->project->name] : null,
                'is_member' => $member !== null, 'muted' => (bool) $member?->muted,
                'can_post' => Chat::canPost($user, $channel), 'can_manage' => Chat::canManage($user, $channel),
                'can_leave' => $member !== null && in_array($channel->type, ['public', 'private'], true),
                'members' => $members->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'online' => $u->isOnline(), 'admin' => (bool) $u->pivot->is_admin])->values(),
            ],
            'messages' => Chat::payload($messages, $user),
            'hasMore' => $hasMore,
            'lastRead' => $lastRead,
            'focus' => $focus,
            'thread' => $request->integer('thread') ?: null,
            'sidebar' => Chat::sidebar($user),
            'browse' => Chat::browse($user),
            'people' => Chat::users()->orderBy('name')->get(['id', 'name', 'last_seen_at'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'online' => $u->isOnline()])->values(),
            'reactions' => Chat::REACTIONS,
            'upload' => Attachments::policy(),
            'canTask' => $user->hasPermission('tasks.create'),
            'now' => now()->toIso8601String(),
        ]);
    }

    /** Older messages (scrolling up). */
    public function older(Request $request, Channel $channel): JsonResponse
    {
        abort_unless(Chat::canRead($request->user(), $channel), 403);
        $before = $request->integer('before');
        $rows = Chat::query($channel)->whereNull('parent_id')->where('id', '<', $before)->latest('id')->limit(Chat::PAGE + 1)->get();

        return response()->json([
            'messages' => Chat::payload($rows->take(Chat::PAGE)->reverse(), $request->user()),
            'has_more' => $rows->count() > Chat::PAGE,
        ]);
    }

    /** Every few seconds while the chat is open: new and changed messages (with replies), unread counts per channel. */
    public function poll(Request $request, Channel $channel): JsonResponse
    {
        $user = $request->user();
        abort_unless(Chat::canRead($user, $channel), 403);
        $after = $request->integer('after');
        $since = $request->date('since') ?? now()->subMinute();
        $now = now();
        // Two index lookups instead of one OR over the channel (that scanned it on every poll, every 4 s, per person):
        // new messages by id, and edits / reactions / deletions by updated_at (deleting also sets updated_at).
        $base = fn () => \App\Models\Message::withTrashed()->where('channel_id', $channel->id);
        $ids = $base()->where('id', '>', $after)->orderBy('id')->limit(200)->pluck('id')
            ->merge($base()->where('updated_at', '>=', $since)->limit(200)->pluck('id'))->unique();
        $rows = $ids->isEmpty() ? collect() : Chat::query($channel)->whereIn('id', $ids)->oldest('id')->limit(200)->get();
        if ($request->boolean('read') && Chat::member($channel, $user)) {
            Chat::markRead($channel, $user);
        }

        $counts = Chat::unreadCounts($user); // once, for both the list and the total

        return response()->json([
            'messages' => Chat::payload($rows, $user),
            'unread' => (object) $counts,
            'total' => Chat::unreadTotal($user, $counts),
            'now' => $now->toIso8601String(),
        ]);
    }

    public function thread(Request $request, Message $message): JsonResponse
    {
        $user = $request->user();
        abort_unless(Chat::canRead($user, $message->channel), 403);
        $root = $message->parent_id ? Message::withTrashed()->findOrFail($message->parent_id) : $message;
        $replies = Chat::query($message->channel)->where('parent_id', $root->id)->oldest('id')->get();
        $user->unreadNotifications()->where('data->root_id', $root->id)->update(['read_at' => now()]);

        return response()->json([
            'root' => Chat::payload(Chat::query($message->channel)->whereKey($root->id)->get(), $user)[0],
            'replies' => Chat::payload($replies, $user),
        ]);
    }

    public function store(Request $request, Channel $channel): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'array'],
            'parent_id' => ['nullable', 'integer'],
            'attachment_ids' => ['nullable', 'array', 'max:10'],
            'attachment_ids.*' => ['integer'],
        ]);
        $m = Chat::post($channel, $request->user(), $data['body'] ?? null, $data['parent_id'] ?? null, $data['attachment_ids'] ?? []);

        return response()->json(['message' => Chat::payload(Chat::query($channel)->whereKey($m->id)->get(), $request->user())[0]]);
    }

    public function update(Request $request, Message $message): JsonResponse
    {
        abort_unless(Chat::canEdit($request->user(), $message), 403);
        $data = $request->validate(['body' => ['nullable', 'array']]);
        Chat::edit($message, $data['body'] ?? null, $request->user());

        return $this->one($request, $message);
    }

    public function destroy(Request $request, Message $message): JsonResponse
    {
        abort_unless(Chat::canDelete($request->user(), $message), 403);
        Chat::delete($message, $request->user());

        return $this->one($request, $message);
    }

    public function react(Request $request, Message $message): JsonResponse
    {
        abort_unless(! $message->trashed() && Chat::canPost($request->user(), $message->channel), 403);
        Chat::react($message, $request->user(), (string) $request->input('emoji'));

        return $this->one($request, $message);
    }

    private function one(Request $request, Message $message): JsonResponse
    {
        return response()->json(['message' => Chat::payload(Chat::query($message->channel)->whereKey($message->id)->get(), $request->user())[0]]);
    }

    /** Lists the user may add a task to, for «تحويل إلى مهمة» (the channel's project lists first). */
    public function taskLists(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('tasks.create'), 403);
        $out = [];
        foreach (TaskPresenter::tree($user) as $c) {
            foreach ($c['lists'] as $l) {
                $out[] = ['id' => $l['id'], 'label' => "{$c['name']} ← {$l['name']}", 'project_id' => null];
            }
            foreach ($c['projects'] as $p) {
                foreach ($p['lists'] as $l) {
                    $out[] = ['id' => $l['id'], 'label' => "{$c['name']} ← {$p['name']} ← {$l['name']}", 'project_id' => $p['id']];
                }
            }
        }

        return response()->json(['lists' => $out]);
    }

    /** Turn a message into a task: its text becomes the description, with a link back to the conversation. */
    public function toTask(Request $request, Message $message): RedirectResponse
    {
        $user = $request->user();
        $channel = $message->channel;
        abort_unless($user->hasPermission('tasks.create') && Chat::canRead($user, $channel) && ! $message->trashed(), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'task_list_id' => ['required', 'integer', 'exists:task_lists,id'],
        ]);
        $list = TaskList::findOrFail($data['task_list_id']);
        abort_unless($list->isVisibleTo($user, 'tasks.create'), 403);

        $link = url("/chat/{$channel->id}?m={$message->id}".($message->parent_id ? "&thread={$message->parent_id}" : ''));
        $content = array_values(array_filter((array) ($message->body['content'] ?? []), fn ($n) => ($n['type'] ?? '') !== 'image'));
        $content[] = ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'من الدردشة: '.($channel->type === 'dm' ? 'رسالة خاصة' : '#'.$channel->label($user)).' — '.($message->user?->name ?? '').' · '],
            ['type' => 'text', 'text' => 'فتح الرسالة', 'marks' => [['type' => 'link', 'attrs' => ['href' => $link]]]],
        ]];
        $task = Tasks::create($list, ['title' => $data['title'], 'description' => ['type' => 'doc', 'content' => $content]], $user);
        $message->forceFill(['task_id' => $task->id])->save();
        ActivityLogger::log('comms.message_to_task', $task, "تحويل رسالة من الدردشة إلى المهمة {$task->code()}");

        return redirect("/tasks/{$task->id}")->with('success', "تم إنشاء المهمة {$task->code()} من الرسالة.");
    }

    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q'));
        abort_unless(Chat::canUse($request->user()), 403);

        return response()->json(['results' => mb_strlen($q) < 2 ? [] : Chat::search($request->user(), $q)]);
    }

    // ---------------------------------------------------------------- channels

    public function storeChannel(Request $request): RedirectResponse
    {
        abort_unless(Chat::canUse($request->user()), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(['public', 'private'])],
            'topic' => ['nullable', 'string', 'max:500'],
            'members' => ['nullable', 'array'],
            'members.*' => ['integer'],
        ]);
        $c = Chat::create($data, $request->user());

        return redirect("/chat/{$c->id}")->with('success', 'أُنشئت القناة.');
    }

    public function updateChannel(Request $request, Channel $channel): RedirectResponse
    {
        abort_unless(Chat::canManage($request->user(), $channel), 403);
        Chat::update($channel, $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'topic' => ['nullable', 'string', 'max:500'],
        ]));

        return back()->with('success', 'حُفظت القناة.');
    }

    public function addMembers(Request $request, Channel $channel): RedirectResponse
    {
        abort_unless(Chat::canManage($request->user(), $channel), 403);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']]);
        $n = Chat::addMembers($channel, $data['ids']);

        return back()->with('success', $n ? "أُضيف $n." : 'لا أعضاء جدد.');
    }

    public function removeMember(Request $request, Channel $channel, User $user): RedirectResponse
    {
        abort_unless(Chat::canManage($request->user(), $channel), 403);
        Chat::removeMember($channel, $user->id);

        return back()->with('success', "أُزيل {$user->name} من القناة.");
    }

    public function admin(Request $request, Channel $channel, User $user): RedirectResponse
    {
        abort_unless(Chat::canManage($request->user(), $channel), 403);
        $m = ChannelMember::where('channel_id', $channel->id)->where('user_id', $user->id)->firstOrFail();
        $m->update(['is_admin' => ! $m->is_admin]);

        return back();
    }

    public function join(Request $request, Channel $channel): RedirectResponse
    {
        abort_unless(Chat::canRead($request->user(), $channel), 403);
        Chat::join($channel, $request->user());

        return redirect("/chat/{$channel->id}");
    }

    public function leave(Request $request, Channel $channel): RedirectResponse
    {
        abort_unless(Chat::member($channel, $request->user()), 403);
        Chat::leave($channel, $request->user());

        return redirect('/chat')->with('success', 'غادرت القناة.');
    }

    public function archive(Request $request, Channel $channel): RedirectResponse
    {
        abort_unless(Chat::canManage($request->user(), $channel), 403);
        Chat::archive($channel, $channel->archived_at === null);

        return back();
    }

    public function mute(Request $request, Channel $channel): RedirectResponse
    {
        abort_unless(Chat::member($channel, $request->user()), 403);
        Chat::setMuted($channel, $request->user(), $request->boolean('muted'));

        return back();
    }

    public function dm(Request $request, User $user): RedirectResponse
    {
        abort_unless(Chat::canUse($request->user()), 403);
        $c = Chat::dm($request->user(), $user);

        return redirect("/chat/{$c->id}");
    }
}
