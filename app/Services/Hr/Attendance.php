<?php

namespace App\Services\Hr;

use App\Models\AttendanceSession;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Check-in / check-out with the server's clock, the nightly close, and day/month summaries. */
class Attendance
{
    /** @return array{work_start: string, late_grace: int, office_ips: list<string>} */
    public static function settings(): array
    {
        return [
            'work_start' => (string) Setting::get('hr.work_start', '09:00'),
            'late_grace' => (int) Setting::get('hr.late_grace', 15),
            'office_ips' => array_values(array_filter((array) Setting::get('hr.office_ips', []))),
        ];
    }

    public static function open(User $user): ?AttendanceSession
    {
        return AttendanceSession::where('user_id', $user->id)->whereNull('check_out_at')->latest('check_in_at')->first();
    }

    /** Office-network restriction: when IPs are set, check-in/out only from them. */
    private static function assertPlace(?string $ip): void
    {
        $ips = self::settings()['office_ips'];
        if ($ips && ! in_array($ip, $ips, true)) {
            throw ValidationException::withMessages(['attendance' => 'تسجيل الحضور متاح من شبكة المكتب فقط.']);
        }
    }

    public static function checkIn(User $user, ?string $ip): AttendanceSession
    {
        self::closeStale($user);
        if (self::open($user)) {
            throw ValidationException::withMessages(['attendance' => 'أنت مسجّل حضور بالفعل.']);
        }
        self::assertPlace($ip);

        return AttendanceSession::create(['user_id' => $user->id, 'check_in_at' => now(), 'in_ip' => $ip]);
    }

    public static function checkOut(User $user, ?string $ip): AttendanceSession
    {
        $s = self::open($user) ?? throw ValidationException::withMessages(['attendance' => 'لم تسجّل حضوراً بعد.']);
        self::assertPlace($ip);
        $s->update(['check_out_at' => now(), 'out_ip' => $ip]);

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
     * One row per person per day in the range.
     *
     * @param  Collection<int, User>  $people
     * @return array<int, array<string, array<string, mixed>>> user_id => date => day
     */
    public static function days(Collection $people, CarbonInterface $from, CarbonInterface $to): array
    {
        $ids = $people->pluck('id');
        $sessions = AttendanceSession::whereIn('user_id', $ids)->whereBetween('check_in_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy('check_in_at')->get()->groupBy('user_id');
        $leaves = LeaveRequest::with('type:id,name,color')->whereIn('user_id', $ids)->where('status', 'approved')
            ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->get()->groupBy('user_id');
        $cfg = self::settings();
        $out = [];
        foreach ($people as $p) {
            $mine = $sessions[$p->id] ?? collect();
            $workDays = $p->workDays();
            for ($d = Carbon::parse($from)->startOfDay(); $d->lte($to); $d->addDay()) {
                $date = $d->toDateString();
                $day = $mine->filter(fn ($s) => $s->check_in_at->toDateString() === $date)->values();
                $leave = ($leaves[$p->id] ?? collect())->first(fn ($l) => $l->starts_on->lte($d) && $l->ends_on->gte($d));
                $first = $day->first()?->check_in_at;
                $workDay = in_array($d->dayOfWeek, $workDays, true);
                $late = $first && $workDay && $first->gt(Carbon::parse("$date {$cfg['work_start']}")->addMinutes($cfg['late_grace']));
                $out[$p->id][$date] = [
                    'date' => $date,
                    'work_day' => $workDay,
                    'first_in' => $first?->format('H:i'),
                    'last_out' => $day->last()?->check_out_at?->format('H:i'),
                    'open' => $day->contains(fn ($s) => $s->check_out_at === null),
                    'auto_closed' => $day->contains('auto_closed', true),
                    'minutes' => (int) $day->sum(fn ($s) => $s->minutes()),
                    'late' => (bool) $late,
                    'leave' => $leave ? ['name' => $leave->type?->name, 'color' => $leave->type?->color, 'half' => $leave->half_day] : null,
                    'absent' => $workDay && ! $first && ! $leave && $d->lt(today()),
                    'sessions' => $day->map(fn ($s) => [
                        'id' => $s->id, 'in' => $s->check_in_at->format('Y-m-d\TH:i'), 'out' => $s->check_out_at?->format('Y-m-d\TH:i'),
                        'minutes' => $s->minutes(), 'auto_closed' => $s->auto_closed, 'note' => $s->note,
                    ])->all(),
                ];
            }
        }

        return $out;
    }

    /** Month totals per person from days(). @param array<string, array<string, mixed>> $days */
    public static function totals(array $days): array
    {
        $c = collect($days);

        return [
            'present' => $c->filter(fn ($d) => $d['minutes'] > 0)->count(),
            'minutes' => (int) $c->sum('minutes'),
            'late' => $c->where('late', true)->count(),
            'leave' => $c->filter(fn ($d) => $d['leave'] && $d['work_day'])->count(),
            'absent' => $c->where('absent', true)->count(),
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
