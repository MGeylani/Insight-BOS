<?php

namespace App\Services\Ops;

use App\Models\Attachment;
use App\Models\Backup as BackupRecord;
use App\Models\StorageConnection;
use App\Services\ExchangeRates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the system admin needs to see at a glance: is the scheduler alive, did the backup run, are files stuck,
 * did anything throw. Every check is ok | warn | bad with a plain sentence.
 */
class SystemStatus
{
    private const HEARTBEAT = 'ops.scheduler_heartbeat';

    private const TASKS = 'ops.scheduler_tasks';

    /** Called by the scheduler every minute. */
    public static function beat(): void
    {
        Cache::forever(self::HEARTBEAT, now()->toIso8601String());
    }

    /** Remember how a scheduled command went (from the scheduler's own events). */
    public static function recordTask(string $command, ?int $exitCode, ?float $runtime, ?string $error = null): void
    {
        if (! preg_match('/artisan[\'"]?\s+[\'"]?([a-z0-9:_-]+)/i', $command, $m)) {
            return;
        }
        $tasks = (array) Cache::get(self::TASKS, []);
        $tasks[$m[1]] = ['at' => now()->toIso8601String(), 'ok' => $error === null && ($exitCode === null || $exitCode === 0),
            'runtime' => $runtime !== null ? round($runtime, 2) : null, 'error' => $error ? mb_substr($error, 0, 300) : null];
        Cache::forever(self::TASKS, $tasks);
    }

    /** @return array<string, mixed> */
    public static function report(): array
    {
        $beat = Cache::get(self::HEARTBEAT);
        $beatAt = $beat ? Carbon::parse($beat) : null;
        $lastBackup = BackupRecord::whereIn('status', ['ok', 'local'])->latest('id')->first();
        $lastTry = BackupRecord::latest('id')->first();
        $storage = StorageConnection::where('is_active', true)->first();
        $pending = Attachment::where('status', 'pending')->count();
        $failed = Attachment::where('status', 'failed')->count();
        $errors = self::recentErrors();
        $production = app()->environment('production');
        $missingRates = ExchangeRates::missingToday();
        $free = @disk_free_space(storage_path());

        $checks = [];
        $add = function (string $level, string $title, string $text) use (&$checks) {
            $checks[] = ['level' => $level, 'title' => $title, 'text' => $text];
        };
        $add(! $beatAt ? 'bad' : ($beatAt->lt(now()->subMinutes(5)) ? 'bad' : 'ok'), 'المهام المجدولة (Scheduler)',
            ! $beatAt ? 'لم يعمل الـ Scheduler بعد. فعّله من Laravel Toolkit (schedule:run كل دقيقة).'
                : ($beatAt->lt(now()->subMinutes(5)) ? 'آخر تشغيل '.$beatAt->diffForHumans().'. التذكيرات والأتمتة والنسخ الاحتياطي متوقفة.' : 'يعمل. آخر تشغيل '.$beatAt->diffForHumans().'.'));
        $maxAge = (int) config('ops.backup_max_age_hours');
        $add(! $lastBackup ? 'bad' : ($lastBackup->created_at->lt(now()->subHours($maxAge)) ? 'bad' : ($lastBackup->status === 'local' ? 'warn' : 'ok')), 'النسخ الاحتياطي',
            ! $lastBackup ? 'لا توجد نسخة احتياطية بعد.'
                : 'آخر نسخة '.$lastBackup->created_at->diffForHumans().($lastBackup->status === 'local' ? ' — على الخادم فقط (اربط خدمة تخزين لتخرج النسخ من الخادم).' : ' — في خدمة التخزين.')
                    .($lastTry && $lastTry->status === 'failed' ? ' آخر محاولة فشلت.' : ''));
        $add(! $storage || $storage->status !== 'connected' ? 'warn' : 'ok', 'التخزين السحابي',
            ! $storage ? 'لا مزود مختار.' : ($storage->status === 'connected' ? 'مربوط: '.$storage->provider.'.' : 'المزود '.$storage->provider.' غير مربوط حالياً.'));
        $add($failed > 0 ? 'warn' : 'ok', 'المرفقات', $failed || $pending ? "بانتظار الرفع {$pending}، وفشل رفع $failed (تُعاد المحاولة كل 10 دقائق)." : 'لا مرفقات معلّقة.');
        $add($errors['count_24h'] > 0 ? 'warn' : 'ok', 'الأخطاء', $errors['count_24h'] ? "{$errors['count_24h']} خطأ في آخر 24 ساعة." : 'لا أخطاء في آخر 24 ساعة.');
        if ($production && config('app.debug')) {
            $add('bad', 'وضع التصحيح', 'APP_DEBUG=true في الإنتاج يكشف تفاصيل الأخطاء للزوار. اجعله false ثم config:cache.');
        }
        $mail = \App\Services\Mail\Outbox::report();
        $stuck = $mail['oldest_pending'] && Carbon::parse($mail['oldest_pending'])->lt(now()->subMinutes(10));
        $add(! \App\Services\Mail\MailSettings::live() ? 'warn' : ($mail['failed_24h'] ? 'bad' : ($stuck || $mail['failed'] ? 'warn' : 'ok')), 'البريد الصادر',
            ! \App\Services\Mail\MailSettings::live() ? 'غير مفعّل: الرسائل تُسجَّل ولا تخرج. فعّله من «الإعدادات ← البريد الصادر». الروابط تُنسخ يدوياً حتى ذلك.'
                : "أُرسل {$mail['sent_24h']} في آخر 24 ساعة، بالانتظار {$mail['pending']}، فشل {$mail['failed']}."
                    .($stuck ? ' رسائل تنتظر أكثر من 10 دقائق: تحقق من الـ Scheduler أو إعداد SMTP.' : '')
                    .($mail['failed'] ? ' أعد إرسال الفاشل من القائمة أدناه بعد إصلاح السبب.' : ''));
        $slow = Performance::slowRequests();
        $add($slow['count_24h'] > 10 ? 'bad' : ($slow['count_24h'] ? 'warn' : 'ok'), 'الأداء',
            $slow['count_24h'] ? "{$slow['count_24h']} طلباً تجاوز ".round(config('ops.slow_request_ms') / 1000, 1).' ثانية في آخر 24 ساعة (القائمة أدناه، والتفاصيل في storage/logs/slow.log).'
                : 'لا طلبات بطيئة في آخر 24 ساعة.');
        $queue = Performance::queue();
        $add($queue['failed_24h'] ? 'bad' : (($queue['oldest_minutes'] ?? 0) > 10 ? 'warn' : 'ok'), 'الطابور (الأعمال في الخلفية)',
            ($queue['pending'] ? "بالانتظار {$queue['pending']}".(($queue['oldest_minutes'] ?? 0) > 10 ? "، أقدمها منذ {$queue['oldest_minutes']} دقيقة: تحقق من الـ Scheduler" : '').'. ' : 'لا أعمال بالانتظار. ')
                .($queue['failed'] ? "فشل {$queue['failed']} (آخرها: {$queue['last_failure']})." : ''));
        if ((string) env('ADMIN_PASSWORD', '') !== '') {
            $add('warn', 'كلمة مرور المدير في .env', 'احذف ADMIN_PASSWORD من ملف .env بعد أول دخول.');
        }
        if ($missingRates) {
            $add('warn', 'أسعار الصرف', 'لم يُدخل سعر اليوم لـ '.implode('، ', $missingRates).'.');
        }
        if ($free !== false && $free < 500 * 1024 * 1024) {
            $add('warn', 'مساحة الخادم', 'المتبقي أقل من 500 ميغابايت.');
        }

        $tasks = collect((array) Cache::get(self::TASKS, []))->map(fn ($t, $name) => ['name' => $name] + $t)->sortBy('name')->values()->all();

        return [
            'checks' => $checks,
            'worst' => collect($checks)->contains('level', 'bad') ? 'bad' : (collect($checks)->contains('level', 'warn') ? 'warn' : 'ok'),
            'environment' => [
                'env' => app()->environment(), 'debug' => (bool) config('app.debug'), 'url' => config('app.url'),
                'version' => is_file(base_path('.version')) ? trim((string) file_get_contents(base_path('.version'))) : null,
                'php' => PHP_VERSION, 'laravel' => app()->version(),
                'database' => DB::connection()->getDriverName().' '.self::dbVersion(),
                'timezone' => config('app.timezone'), 'now' => now()->toIso8601String(),
                'disk_free_mb' => $free !== false ? (int) round($free / 1048576) : null,
                'mailer' => \App\Services\Mail\MailSettings::smtp()['enabled'] ? 'smtp: '.\App\Services\Mail\MailSettings::smtp()['host'] : config('mail.default'),
            ],
            'scheduler' => ['heartbeat' => $beatAt?->toIso8601String(), 'tasks' => $tasks],
            'attachments' => ['pending' => $pending, 'failed' => $failed],
            'mail' => $mail,
            'backups' => BackupRecord::latest('id')->limit(15)->get()->map(fn (BackupRecord $b) => [
                ...$b->only('id', 'name', 'size', 'status', 'provider', 'url', 'tables', 'rows', 'encrypted', 'error'), 'created_at' => $b->created_at->toIso8601String(),
            ])->all(),
            'backup_settings' => ['keep_days' => (int) config('ops.backup_keep_days'), 'encrypted' => (string) config('ops.backup_password') !== '', 'with_env' => (bool) config('ops.backup_env')],
            'errors' => $errors,
            'performance' => ['slow' => $slow, 'queue' => $queue, 'threshold_ms' => (int) config('ops.slow_request_ms')],
        ];
    }

    private static function dbVersion(): string
    {
        try {
            return (string) DB::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Errors from the end of the application log (the last ~400 KB of it).
     *
     * @return array{count_24h: int, recent: list<array{at: string, level: string, message: string}>}
     */
    public static function recentErrors(?string $file = null): array
    {
        $file ??= collect(glob(storage_path('logs/*.log')) ?: [])->sortByDesc(fn ($f) => filemtime($f))->first();
        if (! $file || ! is_file($file)) {
            return ['count_24h' => 0, 'recent' => []];
        }
        $size = filesize($file);
        $h = fopen($file, 'r');
        fseek($h, max(0, $size - 400 * 1024));
        $text = (string) stream_get_contents($h);
        fclose($h);
        preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\]\s+\w+\.(ERROR|CRITICAL|ALERT|EMERGENCY):\s+(.*)$/m', $text, $m, PREG_SET_ORDER);
        $since = now()->subDay();
        $recent = [];
        $count = 0;
        foreach ($m as $e) {
            try {
                $at = Carbon::parse($e[1]);
            } catch (\Throwable) {
                continue;
            }
            if ($at->gte($since)) {
                $count++;
            }
            $recent[] = ['at' => $at->toIso8601String(), 'level' => $e[2], 'message' => mb_substr(preg_replace('/\s*\{"exception".*$/', '', $e[3]), 0, 300)];
        }

        return ['count_24h' => $count, 'recent' => array_slice(array_reverse($recent), 0, 12)];
    }
}
