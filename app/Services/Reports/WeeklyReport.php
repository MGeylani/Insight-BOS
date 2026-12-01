<?php

namespace App\Services\Reports;

use App\Models\OutboxMail;
use App\Models\Setting;
use App\Models\User;
use App\Services\Finance\FinanceReports;
use App\Services\Hr\Schedule;
use App\Services\Mail\MailSettings;
use App\Services\Mail\MailTexts;
use App\Services\Mail\Outbox;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The weekly management report: on the first day of the working week (08:15) each chosen person gets an email
 * with last week in numbers, one line per report they may open (the same reports, run as them), each linking to
 * the full report for that week. Who receives it is set in «البريد الصادر ← التقارير المجدولة» (default: the system admins).
 */
class WeeklyReport
{
    public const SETTING = 'reports.weekly';

    public const KIND = 'report.weekly';

    /** @return array{enabled: bool, recipients: list<int>} */
    public static function settings(): array
    {
        $s = (array) Setting::get(self::SETTING, []);

        return [
            'enabled' => (bool) ($s['enabled'] ?? true),
            'recipients' => array_values(array_map('intval', (array) ($s['recipients'] ?? []))),
        ];
    }

    /** @param array{enabled?: bool, recipients?: list<int>} $data */
    public static function save(array $data): void
    {
        $ids = User::whereIn('id', (array) ($data['recipients'] ?? []))->where('is_guest', false)->pluck('id')->all();
        Setting::put(self::SETTING, ['enabled' => (bool) ($data['enabled'] ?? true), 'recipients' => array_values($ids)]);
    }

    /** The people it goes to: those chosen, or the system admins when none is chosen. Active staff only. */
    public static function recipients(): Collection
    {
        $ids = self::settings()['recipients'];

        return User::where('is_active', true)->where('is_guest', false)->whereNotNull('email')
            ->when($ids, fn ($q) => $q->whereIn('id', $ids), fn ($q) => $q->where('is_super_admin', true))
            ->orderBy('name')->get();
    }

    /** The week before the one holding $today. @return array{0: Carbon, 1: Carbon} */
    public static function lastWeek(?Carbon $today = null): array
    {
        $start = Schedule::weekStart($today ?? today())->subWeek();

        return [$start, $start->copy()->addDays(6)];
    }

    /**
     * Daily at 08:15; sends only on the first day of the working week, once a week per person.
     *
     * @return int emails queued
     */
    public static function send(bool $force = false): int
    {
        $s = self::settings();
        if (! $force && (! $s['enabled'] || ! MailSettings::automation()['enabled'] || today()->dayOfWeek !== Schedule::weekStartDay())) {
            return 0;
        }
        $n = 0;
        foreach (self::recipients() as $u) {
            $already = OutboxMail::where('kind', self::KIND)->where('user_id', $u->id)->where('created_at', '>=', Schedule::weekStart())->exists();
            if ($already && ! $force) {
                continue;
            }
            $mail = self::mailFor($u);
            if ($mail && Outbox::toUser($u, $mail[0], $mail[1], self::KIND)) {
                $n++;
            }
        }

        return $n;
    }

    /** The email for one person, or null when no report is open to them. @return array{0: string, 1: array<string, mixed>}|null */
    public static function mailFor(User $u, ?Carbon $today = null): ?array
    {
        [$from, $to] = self::lastWeek($today);
        $items = self::items($u, $from->toDateString(), $to->toDateString());
        if (! $items) {
            return null;
        }

        return MailTexts::mail('report.weekly', [
            'الاسم' => $u->name,
            'من_تاريخ' => Outbox::ltr($from),
            'إلى_تاريخ' => Outbox::ltr($to),
        ], [
            'items' => $items,
            'button' => ['label' => 'كل التقارير', 'url' => url('/reports')],
            'footer' => 'يصلك هذا التقرير كل أسبوع حسب «البريد الصادر ← التقارير المجدولة».',
        ]);
    }

    /** One line per report the person may open: the headline numbers of last week. @return list<array{title: string, meta: string, url: string}> */
    public static function items(User $u, string $from, string $to): array
    {
        $out = [];
        $week = ['from' => $from, 'to' => $to];
        $q = fn (string $key, array $extra = []) => url("/reports/$key?".http_build_query($week + $extra));
        $stat = fn (array $res, string $label) => collect($res['summary'])->firstWhere('label', $label)['value'] ?? null;
        $fmt = fn ($v, string $f) => Reports::text($v, $f);
        $run = function (string $key, array $input = []) use ($u, $week) {
            $r = Reports::find($key);

            return $r && $r->allowed($u) && Reports::canOpen($u) ? Reports::run($r, $week + $input, $u)['result'] : null;
        };

        // «label value» pairs joined with « · ».
        $line = fn (array $res, array $pairs) => implode(' · ', array_map(fn ($p) => $p[0].' '.$fmt($stat($res, $p[1]), $p[2] ?? 'int').($p[3] ?? ''), $pairs));

        if ($r = $run('projects')) {
            $names = collect(collect($r['sections'])->firstWhere('key', 'projects')['rows'] ?? [])->whereIn('tone', ['bad', 'warn'])->take(4)->pluck('label')->join('، ');
            $out[] = ['title' => 'صحة المشاريع', 'url' => $q('projects'), 'meta' => $line($r, [
                ['مفتوحة', 'المشاريع'], ['على المسار', 'على المسار'], ['بحاجة لانتباه', 'بحاجة لانتباه'], ['متأخرة', 'متأخرة'],
            ]).($names ? " — $names" : '')];
        }
        if ($r = $run('tasks')) {
            $out[] = ['title' => 'المهام', 'url' => $q('tasks'), 'meta' => $line($r, [
                ['أُنجزت', 'أُنجزت في الفترة'], ['في الموعد', 'الإنجاز في الموعد', 'percent'], ['أُنشئت', 'أُنشئت في الفترة'], ['متأخرة الآن', 'متأخرة الآن'],
            ])];
        }
        if ($r = $run('utilization')) {
            $out[] = ['title' => 'استغلال الفريق', 'url' => $q('utilization'), 'meta' => $line($r, [
                ['الاستغلال', 'نسبة الاستغلال', 'percent'], ['المسجَّل', 'الساعات المسجّلة', 'hours', ' ساعة'], ['على مشاريع العملاء', 'على مشاريع العملاء', 'percent'],
            ])];
        } elseif ($r = $run('time')) {
            $out[] = ['title' => 'الوقت المسجَّل', 'url' => $q('time'), 'meta' => $line($r, [
                ['المسجَّل', 'مجموع الساعات', 'hours', ' ساعة'], ['على مشاريع العملاء', 'على مشاريع العملاء', 'percent'],
            ])];
        }
        if ($r = $run('sales')) {
            $out[] = ['title' => 'المبيعات', 'url' => $q('sales'), 'meta' => $line($r, [
                ['محتملون جدد', 'محتملون جدد'], ['مكسوبة', 'صفقات مكسوبة', 'money', ' USD'], ['الصفقات المفتوحة', 'الصفقات المفتوحة', 'money', ' USD'],
            ])];
        }
        if ($r = $run('attendance')) {
            $out[] = ['title' => 'الحضور', 'url' => $q('attendance'), 'meta' => $line($r, [
                ['نسبة الحضور', 'نسبة الحضور', 'percent'], ['غياب', 'أيام غياب', 'int', ' يوم'], ['تأخير', 'مرات التأخير', 'int', ' مرة'], ['إجازات', 'أيام إجازة', 'int', ' يوم'],
            ])];
        }
        if ($u->permissionScope('finance.view') === 'all') {
            $cash = FinanceReports::cashflow($from, $to, null);
            $d = FinanceReports::dashboard($u);
            $out[] = ['title' => 'المالية', 'url' => url('/finance'),
                'meta' => 'المقبوض '.$fmt($cash['totals']['in']['total'], 'money').' USD · المدفوع '.$fmt($cash['totals']['out']['total'], 'money').' USD · الذمم المتأخرة الآن '.$fmt($d['overdue'], 'money').' USD'];
        }

        return $out;
    }
}
