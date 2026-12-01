<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Models\Team;
use App\Services\Comms\Announcements;
use App\Services\Comms\Chat;
use App\Services\ExchangeRates;
use App\Services\Hr\Attendance;
use App\Services\Tasks\TimeTracking;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'company' => fn () => [
                'name' => Setting::get('company.name', 'Insight Media'),
            ],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_super_admin' => $user->is_super_admin,
                    'is_guest' => (bool) $user->is_guest,
                    'is_portal' => $user->isPortal(),
                    'is_contractor' => ! $user->is_guest && $user->isContractor(),
                    'sidebar_collapsed' => (bool) $user->sidebar_collapsed,
                ] : null,
                'permissions' => $user ? ($user->is_super_admin ? ['*' => 'all'] : $user->permissionMap()) : [],
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'link' => fn () => $request->session()->get('link'),
                // Two-step sign-in recovery codes, shown once right after they are made.
                'recovery_codes' => fn () => $request->session()->get('recovery_codes'),
            ],
            'advance_requests' => fn () => $user && \App\Services\Hr\AdvanceRequests::enabled(),
            // «التحقق من وثيقة» in the menu: finance management always; everyone once public verification is on.
            'can_verify' => fn () => $user && \App\Services\Signatures\DocumentSigner::canVerify($user),
            'notifications_unread' => fn () => $user ? $user->unreadNotifications()->count() : 0,
            'chat_unread' => fn () => $user ? Chat::unreadTotal($user) : 0,
            'announcements_unread' => fn () => $user ? Announcements::unreadCount($user) : 0,
            // Circulars waiting for "I have read it", shown as a banner on every page.
            'pending_ack' => fn () => $user ? Announcements::pendingAck($user)->take(3)
                ->map(fn ($a) => ['id' => $a->id, 'title' => $a->title, 'ack_due' => $a->ack_due?->toDateString()])->values() : [],
            // The running timer, shown in the header on every page.
            'timer' => function () use ($user) {
                if (! $user || ! $user->hasPermission('tasks.track_time')) {
                    return null;
                }
                $e = TimeTracking::running($user);
                $task = $e?->task;

                return $e ? [
                    'id' => $e->id, 'started_at' => $e->started_at->toIso8601String(),
                    // Seconds run so far by the server's clock: the page counts on from here, whatever the computer's clock says.
                    'elapsed' => max(0, (int) $e->started_at->diffInSeconds(now(), false)),
                    'task' => $task ? ['id' => $task->id, 'code' => $task->code(), 'title' => $task->title] : null,
                ] : null;
            },
            // Today's attendance for the header button (staff only).
            'attendance' => function () use ($user) {
                if (! $user || ! $user->keepsHours()) {
                    return null;
                }
                $open = Attendance::open($user);

                return ['open' => $open?->check_in_at->toIso8601String(), 'today_minutes' => Attendance::todayMinutes($user)];
            },
            // Teams, so people pickers can add a whole team at once.
            'teams' => fn () => $user && ! $user->is_guest
                ? Team::with('members:id')->orderBy('name')->get(['id', 'name', 'leader_id'])
                    ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'members' => array_values(array_unique(array_filter([$t->leader_id, ...$t->members->pluck('id')->all()])))])
                : [],
            'alerts' => fn () => [
                'missing_rates' => $user && $user->hasPermission('settings.exchange_rates')
                    ? ExchangeRates::missingToday() : [],
            ],
        ];
    }
}
