<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->notifications()->latest()->limit(20)->get()
            ->map(fn ($n) => ['id' => $n->id, 'data' => $n->data, 'read' => $n->read_at !== null, 'created_at' => $n->created_at->toIso8601String()]));
    }

    /**
     * The bell polls this every minute: it also sends due reminders (fallback when the server cron is not running)
     * and returns the unread count plus notifications newer than `after`, to pop them up.
     */
    public function poll(Request $request): JsonResponse
    {
        \App\Services\DueReminders::sweepIfIdle();
        $user = $request->user();
        $after = $request->date('after');

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'fresh' => $after ? $user->unreadNotifications()->where('created_at', '>', $after)->latest()->limit(5)->get()
                ->map(fn ($n) => ['id' => $n->id, 'data' => $n->data, 'created_at' => $n->created_at->toIso8601String()]) : [],
            'chat_unread' => \App\Services\Comms\Chat::unreadTotal($user),
            'now' => now()->toIso8601String(),
        ]);
    }

    public function read(Request $request): RedirectResponse
    {
        $ids = (array) $request->input('ids', []);
        $request->user()->unreadNotifications()->when($ids, fn ($q) => $q->whereIn('id', $ids))->update(['read_at' => now()]);

        return back();
    }
}
