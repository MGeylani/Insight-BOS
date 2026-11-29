<?php

namespace App\Services\Comms;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Message;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Support\RichText;

/**
 * Who hears about a chat message (in-app notifications; the sidebar badge covers the rest):
 * - chat.mention: people @mentioned who can read the channel (even when it is muted);
 * - chat.dm: the other person in a direct message, once per unread burst;
 * - chat.reply: the thread's author and earlier repliers, once per unread thread.
 * The author is never notified, and each person gets at most one notification per message.
 */
class ChatNotifier
{
    public static function posted(Message $m, Channel $c, User $author, ?Message $parent): void
    {
        $done = self::mentions($m, $c, $author);

        if ($c->type === 'dm') {
            foreach (ChannelMember::where('channel_id', $c->id)->where('user_id', '!=', $author->id)->where('muted', false)->pluck('user_id') as $id) {
                if (in_array($id, $done, true) || self::pending($id, 'chat.dm', 'channel_id', $c->id)) {
                    continue;
                }
                self::send($id, 'chat.dm', "رسالة من {$author->name}", $m, $c, $parent);
                $done[] = $id;
            }
        }

        if ($parent) {
            $people = Message::withTrashed()->where('parent_id', $parent->id)->pluck('user_id')->push($parent->user_id)->filter()->unique();
            foreach ($people as $id) {
                $id = (int) $id;
                if ($id === $author->id || in_array($id, $done, true) || self::pending($id, 'chat.reply', 'root_id', $parent->id)) {
                    continue;
                }
                $u = User::find($id);
                if ($u && Chat::canRead($u, $c)) {
                    self::send($id, 'chat.reply', "{$author->name} ردّ في نقاش في ".self::where($c, $u), $m, $c, $parent);
                    $done[] = $id;
                }
            }
        }
    }

    /**
     * Notify people newly mentioned in the message (those in $before were told already).
     *
     * @param  list<int>  $before
     * @return list<int> notified user ids
     */
    public static function mentions(Message $m, Channel $c, User $author, array $before = []): array
    {
        $ids = array_diff(RichText::mentions($m->body), $before, [$author->id]);
        $sent = [];
        foreach (User::whereIn('id', $ids)->get() as $u) {
            if (Chat::canRead($u, $c)) {
                self::send($u->id, 'chat.mention', "{$author->name} أشار إليك في ".self::where($c, $u), $m, $c, $m->parent_id ? $m->parent : null);
                $sent[] = $u->id;
            }
        }

        return $sent;
    }

    private static function where(Channel $c, User $viewer): string
    {
        return $c->type === 'dm' ? 'رسالة خاصة' : '#'.$c->label($viewer);
    }

    private static function pending(int $userId, string $kind, string $key, int $value): bool
    {
        return (bool) User::find($userId)?->unreadNotifications()->where('data->kind', $kind)->where("data->$key", $value)->exists();
    }

    private static function send(int $userId, string $kind, string $title, Message $m, Channel $c, ?Message $root): void
    {
        $url = "/chat/{$c->id}?m={$m->id}".($root ? "&thread={$root->id}" : '');
        User::find($userId)?->notify(new TaskNotification([
            'kind' => $kind, 'title' => $title, 'body' => mb_substr((string) $m->body_text, 0, 140) ?: 'ملف مرفق',
            'url' => $url, 'channel_id' => $c->id, 'message_id' => $m->id, 'root_id' => $root?->id, 'actor' => $m->user?->name,
        ]));
    }
}
