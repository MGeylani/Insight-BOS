<?php

namespace App\Services\Hr;

use App\Models\AttendanceSession;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\ActivityLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Check-in / check-out with the server's clock, the nightly close, and day/month summaries. */
class Attendance
{
    /** Today's schedule and the policy switches, for the pages. @return array<string, mixed> */
    public static function settings(): array
    {
        $s = Schedule::forDate(today());

        return [
            'work_start' => $s->start_time, 'work_end' => $s->end_time, 'late_grace' => $s->grace_minutes,
        ] + Schedule::policy();
    }

    public static function open(User $user): ?AttendanceSession
    {
        return AttendanceSession::where('user_id', $user->id)->whereNull('check_out_at')->latest('check_in_at')->first();
    }

    /** Office-network restriction: when IPs are set, check-in/out only from them. */
    private static function assertPlace(?string $ip): void
    {
        $ips = Schedule::policy()['office_ips'];
        if ($ips && ! in_array($ip, $ips, true)) {
            throw ValidationException::withMessages(['attendance' => 'تسجيل الحضور متاح من شبكة المكتب فقط.']);
        }
    }

    /**
     * The device location (if shared), matched with the person's work places.
     *
     * @param  array{lat?: mixed, lng?: mixed, accuracy?: mixed}|null  $geo
     * @return array<string, mixed> columns for the in_ or out_ prefix
     */
    public static function locate(User $user, ?array $geo, string $prefix): array
    {
        $lat = isset($geo['lat']) && is_numeric($geo['lat']) ? (float) $geo['lat'] : null;
        $lng = isset($geo['lng']) && is_numeric($geo['lng']) ? (float) $geo['lng'] : null;
        if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
            if (Schedule::policy()['require_location']) {
                throw ValidationException::withMessages(['attendance' => 'اسمح للمتصفح بمعرفة موقعك لتسجيل الحضور (راجع سياسة الخصوصية).']);
            }

            return [];
        }
        $match = self::nearest($user, $lat, $lng);

        return [
            "{$prefix}_lat" => $lat, "{$prefix}_lng" => $lng,
            "{$prefix}_accuracy" => isset($geo['accuracy']) && is_numeric($geo['accuracy']) ? (int) round((float) $geo['accuracy']) : null,
            "{$prefix}_place" => $match['place'], "{$prefix}_distance_m" => $match['distance'], "{$prefix}_place_ok" => $match['ok'],
        ];
    }

    /** Nearest of the person's places (shared + their own). @return array{place: ?string, distance: ?int, ok: ?bool} */
    public static function nearest(User $user, float $lat, float $lng): array
    {
        $best = null;
        foreach (WorkLocation::whereNull('user_id')->orWhere('user_id', $user->id)->get() as $p) {
            $d = self::distance($lat, $lng, $p->lat, $p->lng);
            if (! $best || $d < $best[1]) {
                $best = [$p, $d];
            }
        }

        return $best ? ['place' => $best[0]->name, 'distance' => (int) round($best[1]), 'ok' => $best[1] <= $best[0]->radius_m] : ['place' => null, 'distance' => null, 'ok' => null];
    }

    /** Great-circle distance in metres. */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /** @param array<string, mixed>|null $geo */
    public static function checkIn(User $user, ?string $ip, ?array $geo = null): AttendanceSession
    {
        if (! $user->keepsHours()) {
            throw ValidationException::withMessages(['attendance' => 'المتعاقدون لا يسجّلون حضوراً.']);
        }
        self::closeStale($user);
        if (self::open($user)) {
            throw ValidationException::withMessages(['attendance' => 'أنت مسجّل حضور بالفعل.']);
        }
        self::assertPlace($ip);

        return AttendanceSession::create(['user_id' => $user->id, 'check_in_at' => now(), 'in_ip' => $ip] + self::locate($user, $geo, 'in'));
    }

    /** @param array<string, mixed>|null $geo */
    public static function checkOut(User $user, ?string $ip, ?array $geo = null): AttendanceSession
    {
        $s = self::open($user) ?? throw ValidationException::withMessages(['attendance' => 'لم تسجّل حضوراً بعد.']);
        self::assertPlace($ip);
        $s->update(['check_out_at' => now(), 'out_ip' => $ip] + self::locate($user, $geo, 'out'));
        \App\Services\Tasks\TimeTracking::stopForCheckout($user);

        return $s;
    }

    /**
     * Sessions left open from earlier days close at check-in + the person's daily hours (not past midnight).
     * Runs nightly (hr:attendance-close) and before a new check-in.
     */
    public static function closeStale(?User $only = null): int
    {
        $n = 0;
        AttendanceSession::with('user:id,capacity_hours')->whereNull('check_out_at')->where('check_in_at', '<', today())
            ->when($only, fn ($q) => $q->where('user_id', $only->id))
            ->each(function (AttendanceSession $s) use (&$n) {
                $end = $s->check_in_at->copy()->addMinutes((int) round(($s->user?->capacity_hours ?: 8) * 60));
                $s->update(['check_out_at' => $end->min($s->check_in_at->copy()->endOfDay()), 'auto_closed' => true]);
                $n++;
            });

        return $n;
    }

    public static function todayMinutes(User $user): int
    {
        return (int) AttendanceSession::where('user_id', $user->id)->where('check_in_at', '>=', today())->get()->sum(fn ($s) => $s->minutes());
    }

    /**
     * One row per person per day in the range, judged by the schedule in force that day.
     * late_minutes: from the scheduled start (only once past the grace). early_minutes: before the scheduled end
     * (closed days). With "late compensation" on, a late day whose worked time reaches the scheduled hours is not late.
     *
     * @param  Collection<int, User>  $people
     * @return array<int, array<string, array<string, mixed>>> user_id => date => day
     */
    public static function days(Collection $people, CarbonInterface $from, CarbonInterface $to): array
    {
        $ids = $people->pluck('id');
        $sessions = AttendanceSession::whereIn('user_id', $ids)->whereBetween('check_in_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy('check_in_at')->get()->groupBy('user_id');
        $leaves = LeaveRequest::with('type:id,name,color,unit')->whereIn('user_id', $ids)->where('status', 'approved')
            ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->get()->groupBy('user_id');
        $compensate = Schedule::policy()['late_compensation'];
        $out = [];
        foreach ($people as $p) {
            $mine = $sessions[$p->id] ?? collect();
            for ($d = Carbon::parse($from)->startOfDay(); $d->lte($to); $d->addDay()) {
                $date = $d->toDateString();
                $sch = Schedule::forDate($d);
                $holiday = Schedule::holiday($d);
                $day = $mine->filter(fn ($s) => $s->check_in_at->toDateString() === $date)->values();
                $myLeaves = ($leaves[$p->id] ?? collect())->filter(fn ($l) => $l->starts_on->lte($d) && $l->ends_on->gte($d));
                $leave = $myLeaves->first(fn ($l) => $l->type?->unit !== 'hour');
                $permissions = $myLeaves->filter(fn ($l) => $l->type?->unit === 'hour' && $l->start_time && $l->end_time)->sortBy('start_time')->values();
                $permission = $permissions->first();
                $first = $day->first()?->check_in_at;
                $lastOut = $day->last()?->check_out_at;
                $open = $day->contains(fn ($s) => $s->check_out_at === null);
                $workDay = in_array($d->dayOfWeek, Schedule::workDays($p, $d), true) && $holiday === null;
                $minutes = (int) $day->sum(fn ($s) => $s->minutes());
                $start = Carbon::parse("$date {$sch->start_time}");
                $end = Carbon::parse("$date {$sch->end_time}");
                // Approved hourly leave excuses the time it covers: only the minutes outside it count as late or early.
                // (Half days recorded before leave went hourly keep their meaning: start excuses lateness, end early leave.)
                $halfAt = $leave?->half_day ? ($leave->half_part ?: 'start') : null;
                $windows = $permissions->map(fn ($l) => [Carbon::parse("$date {$l->start_time}"), Carbon::parse("$date {$l->end_time}")])->all();
                $uncovered = function (Carbon $a, Carbon $b) use ($windows): int {
                    $seconds = max(0, $a->diffInSeconds($b, false));
                    $cursor = $a->copy();
                    foreach ($windows as [$ws, $we]) {
                        $s = $ws->max($cursor);
                        $e = $we->min($b);
                        if ($e->gt($s)) {
                            $seconds -= $s->diffInSeconds($e);
                            $cursor = $e->copy();
                        }
                    }

                    return (int) floor(max(0, $seconds) / 60);
                };
                $lateMin = $first && $workDay && $halfAt !== 'start' && $first->gt($start) ? $uncovered($start, $first) : 0;
                $lateMin = $lateMin > $sch->grace_minutes ? $lateMin : 0;
                $earlyMin = $lastOut && ! $open && $workDay && $halfAt !== 'end' && $lastOut->lt($end) ? $uncovered($lastOut, $end) : 0;
                $compensated = $compensate && $lateMin > 0 && $minutes >= $sch->dayMinutes();
                $out[$p->id][$date] = [
                    'date' => $date,
                    'work_day' => $workDay,
                    'holiday' => $holiday,
                    'first_in' => $first?->format('H:i'),
                    'last_out' => $lastOut?->format('H:i'),
                    'open' => $open,
                    'auto_closed' => $day->contains('auto_closed', true),
                    'minutes' => $minutes,
                    'scheduled_minutes' => $workDay ? $sch->dayMinutes() : 0,
                    'late' => $lateMin > 0 && ! $compensated,
                    'late_minutes' => $compensated ? 0 : $lateMin,
                    'compensated' => $compensated,
                    'early_minutes' => $compensated ? 0 : $earlyMin,
                    'leave' => $leave ? ['name' => $leave->type?->name, 'color' => $leave->type?->color, 'half' => $leave->half_day, 'half_part' => $halfAt,
                        'from' => $halfAt === 'time' ? $leave->start_time : null, 'to' => $halfAt === 'time' ? $leave->end_time : null] : null,
                    'permission' => $permission ? ['name' => $permission->type?->name, 'from' => $permission->start_time, 'to' => $permissions->last()->end_time] : null,
                    'absent' => $workDay && ! $first && ! $leave && $d->lt(today()),
                    'sessions' => $day->map(fn ($s) => [
                        'id' => $s->id, 'in' => $s->check_in_at->format('Y-m-d\TH:i'), 'out' => $s->check_out_at?->format('Y-m-d\TH:i'),
                        'minutes' => $s->minutes(), 'auto_closed' => $s->auto_closed, 'note' => $s->note,
                        'in_ip' => $s->in_ip, 'out_ip' => $s->out_ip,
                        'in_geo' => self::geo($s, 'in'), 'out_geo' => self::geo($s, 'out'),
                    ])->all(),
                ];
            }
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    private static function geo(AttendanceSession $s, string $p): ?array
    {
        return $s->{"{$p}_lat"} === null ? null : [
            'lat' => (float) $s->{"{$p}_lat"}, 'lng' => (float) $s->{"{$p}_lng"}, 'accuracy' => $s->{"{$p}_accuracy"},
            'place' => $s->{"{$p}_place"}, 'distance' => $s->{"{$p}_distance_m"}, 'ok' => $s->{"{$p}_place_ok"},
        ];
    }

    /** Month totals per person from days(). @param array<string, array<string, mixed>> $days */
    public static function totals(array $days): array
    {
        $c = collect($days);

        return [
            'present' => $c->filter(fn ($d) => $d['minutes'] > 0)->count(),
            'minutes' => (int) $c->sum('minutes'),
            'late' => $c->where('late', true)->count(),
            'late_minutes' => (int) $c->sum('late_minutes'),
            'early_minutes' => (int) $c->sum('early_minutes'),
            'compensated' => $c->where('compensated', true)->count(),
            'leave' => $c->filter(fn ($d) => $d['leave'] && $d['work_day'])->count(),
            'absent' => $c->where('absent', true)->count(),
            'off_place' => $c->sum(fn ($d) => collect($d['sessions'])->filter(fn ($s) => ($s['in_geo']['ok'] ?? null) === false || ($s['out_geo']['ok'] ?? null) === false)->count()),
        ];
    }

    /** HR correction: add or change a session by hand. @param array{check_in_at: string, check_out_at?: ?string, note?: ?string} $data */
    public static function save(?AttendanceSession $s, int $userId, array $data, User $by): AttendanceSession
    {
        $in = Carbon::parse($data['check_in_at']);
        $out = ! empty($data['check_out_at']) ? Carbon::parse($data['check_out_at']) : null;
        if ($out && $out->lte($in)) {
            throw ValidationException::withMessages(['check_out_at' => 'وقت الانصراف بعد وقت الحضور.']);
        }
        if ($in->isFuture() || $out?->isFuture()) {
            throw ValidationException::withMessages(['check_in_at' => 'لا يمكن تسجيل وقت في المستقبل.']);
        }
        if (! $out && AttendanceSession::where('user_id', $userId)->whereNull('check_out_at')->when($s, fn ($q) => $q->whereKeyNot($s->id))->exists()) {
            throw ValidationException::withMessages(['check_out_at' => 'لديه جلسة مفتوحة أخرى؛ حدّد وقت الانصراف.']);
        }
        $attrs = ['check_in_at' => $in, 'check_out_at' => $out, 'note' => $data['note'] ?? null, 'edited_by' => $by->id, 'auto_closed' => false];
        $s ? $s->update($attrs) : $s = AttendanceSession::create($attrs + ['user_id' => $userId]);
        ActivityLogger::log('hr.attendance_edited', $s->user, "تعديل حضور {$s->user?->name} يوم {$in->toDateString()}");

        return $s;
    }
}
