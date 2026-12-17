<?php

namespace App\Services\Ops;

use App\Models\Backup as BackupRecord;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Storage\Providers;
use App\Services\Storage\StorageException;
use App\Services\Storage\StorageManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Database backups without shell tools (shared hosting): a SQL dump written by PHP, in a zip that is always
 * encrypted with BACKUP_PASSWORD (no password, no backup), sent to the connected storage provider into a folder
 * of its own next to the BOS root, not inside it (StorageManager::backupFolder). The archive holds the database
 * only: the .env file is not in it, and a copy of it is kept by hand outside the server (docs/DEPLOY.md).
 * With no provider connected the archive stays on the server and is flagged as such.
 *
 * Dump format: one statement, then a line "-- ;;". restore() runs it back, statement by statement; the same
 * file also imports through phpMyAdmin.
 */
class Backup
{
    private const SEPARATOR = '-- ;;';

    private const DIR = 'backups';

    public static function run(?User $by = null): BackupRecord
    {
        @set_time_limit(600);
        $name = 'bos-'.now()->format('Y-m-d-His').'.zip';
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIR);
        $sql = $disk->path(self::DIR.'/'.uniqid('dump-', true).'.sql');
        $zipPath = $disk->path(self::DIR.'/'.$name);
        $record = new BackupRecord(['name' => $name, 'created_by' => $by?->id, 'status' => 'failed']);

        if ($why = self::blocked()) {
            $record->fill(['error' => $why])->save();
            ActivityLogger::log('ops.backup', null, 'فشلت النسخة الاحتياطية', ['status' => 'failed', 'size' => null]);

            return $record;
        }

        $c = null;
        try {
            [$tables, $rows] = self::dump($sql);
            self::package($zipPath, $sql);
            @unlink($sql);
            $record->fill(['tables' => $tables, 'rows' => $rows, 'size' => (int) filesize($zipPath), 'encrypted' => true]);

            $c = StorageManager::connected();
            if ($c) {
                $folder = StorageManager::backupFolder($c);
                $up = Providers::driver($c)->upload($zipPath, $name, 'application/zip', $folder);
                $record->fill(['status' => 'ok', 'storage_connection_id' => $c->id, 'provider' => $c->provider, 'external_id' => $up['external_id'], 'url' => $up['url'] ?? null]);
                @unlink($zipPath);
            } else {
                // Nowhere off the server to send it: kept locally, and the status page says so.
                $record->fill(['status' => 'local', 'local_path' => self::DIR.'/'.$name, 'error' => 'لا توجد خدمة تخزين مربوطة: النسخة على الخادم فقط.']);
            }
        } catch (\Throwable $e) {
            @unlink($sql);
            if ($c && $e instanceof StorageException && $e->status === 404) {
                StorageManager::forgetBackupFolder($c); // the folder was removed in the provider: recreate next time
            }
            // The archive is kept when only the upload failed, so the night is not lost.
            $kept = is_file($zipPath);
            $record->fill(['status' => $kept ? 'local' : 'failed', 'local_path' => $kept ? self::DIR.'/'.$name : null,
                'error' => mb_substr(($e instanceof StorageException ? 'تعذّر الرفع إلى خدمة التخزين: ' : '').$e->getMessage(), 0, 2000)]);
            if (! $e instanceof StorageException) {
                report($e);
            }
        }
        $record->save();
        ActivityLogger::log('ops.backup', null, match ($record->status) {
            'ok' => "نسخة احتياطية {$record->name} رُفعت إلى خدمة التخزين",
            'local' => "نسخة احتياطية {$record->name} على الخادم فقط",
            default => 'فشلت النسخة الاحتياطية',
        }, ['status' => $record->status, 'size' => $record->size]);
        self::prune();

        return $record;
    }

    /** Drop backups older than the keep period (from the provider, the server and the list). The newest good one always stays. */
    public static function prune(): int
    {
        $keepId = BackupRecord::whereIn('status', ['ok', 'local'])->latest('id')->value('id');
        $n = 0;
        foreach (BackupRecord::where('created_at', '<', now()->subDays(max(1, (int) config('ops.backup_keep_days'))))->whereKeyNot($keepId ?? 0)->get() as $b) {
            try {
                if ($b->external_id && $b->storageConnection && $b->storageConnection->status === 'connected') {
                    Providers::driver($b->storageConnection)->delete($b->external_id);
                }
            } catch (\Throwable) {
                // The provider copy outlives its record: harmless, and never a reason to stop pruning.
            }
            if ($b->local_path) {
                Storage::disk('local')->delete($b->local_path);
            }
            $b->delete();
            $n++;
        }

        return $n;
    }

    /**
     * Write every table (structure, then rows) as SQL.
     *
     * @return array{0: int, 1: int} [tables, rows]
     */
    public static function dump(string $path): array
    {
        $conn = DB::connection();
        $pdo = $conn->getPdo();
        $driver = $conn->getDriverName();
        $mysql = in_array($driver, ['mysql', 'mariadb'], true);
        $out = fopen($path, 'w');
        if (! $out) {
            throw new \RuntimeException('تعذّر إنشاء ملف النسخة على الخادم.');
        }
        $put = function (string $statement) use ($out) {
            fwrite($out, $statement.";\n".self::SEPARATOR."\n");
        };
        fwrite($out, '-- Insight BOS backup '.now()->toIso8601String()." ($driver)\n");
        $put($mysql ? 'SET FOREIGN_KEY_CHECKS=0' : 'PRAGMA foreign_keys=OFF');
        if ($mysql) {
            $put("SET NAMES utf8mb4");
        }

        $tables = $mysql
            ? array_map(fn ($r) => array_values((array) $r)[0], $conn->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))
            : array_map(fn ($r) => $r->name, $conn->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"));
        $skip = (array) config('ops.backup_skip_data');
        $total = 0;
        foreach ($tables as $t) {
            $q = '`'.str_replace('`', '``', $t).'`';
            $put("DROP TABLE IF EXISTS $q");
            $create = $mysql
                ? array_values((array) $conn->selectOne("SHOW CREATE TABLE $q"))[1]
                : $conn->selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$t])->sql;
            $put($create);
            if (! $mysql) {
                foreach ($conn->select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND sql IS NOT NULL", [$t]) as $idx) {
                    $put($idx->sql);
                }
            }
            if (in_array($t, $skip, true)) {
                continue;
            }
            $buffer = [];
            $cols = null;
            $flush = function () use (&$buffer, &$cols, $q, $put) {
                if ($buffer) {
                    $put("INSERT INTO $q ($cols) VALUES\n".implode(",\n", $buffer));
                    $buffer = [];
                }
            };
            foreach ($conn->table($t)->cursor() as $row) {
                $row = (array) $row;
                $cols ??= implode(', ', array_map(fn ($c) => '`'.str_replace('`', '``', $c).'`', array_keys($row)));
                $buffer[] = '('.implode(', ', array_map(fn ($v) => match (true) {
                    $v === null => 'NULL',
                    is_int($v) || is_float($v) => (string) $v,
                    is_bool($v) => $v ? '1' : '0',
                    default => $pdo->quote((string) $v),
                }, $row)).')';
                $total++;
                if (count($buffer) >= 200) {
                    $flush();
                }
            }
            $flush();
        }
        $put($mysql ? 'SET FOREIGN_KEY_CHECKS=1' : 'PRAGMA foreign_keys=ON');
        fclose($out);

        return [count($tables), $total];
    }

    /** Why no backup can be taken right now (shown on the status page), or null when one can. */
    public static function blocked(): ?string
    {
        if ((string) config('ops.backup_password') === '') {
            return 'لم تُضبط كلمة مرور النسخ الاحتياطي (BACKUP_PASSWORD في ملف .env ثم config:cache). لا تُؤخذ نسخة بلا تشفير.';
        }
        if (! method_exists(ZipArchive::class, 'setEncryptionName') || ! defined('ZipArchive::EM_AES_256')) {
            return 'الخادم لا يدعم تشفير الأرشيف (ZipArchive AES-256). لا تُؤخذ نسخة بلا تشفير.';
        }

        return null;
    }

    /** Zip the dump, encrypted (AES-256) with the backup password. An archive that could not be encrypted is not kept. */
    private static function package(string $zipPath, string $sqlPath): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('تعذّر إنشاء أرشيف النسخة الاحتياطية.');
        }
        $zip->addFile($sqlPath, 'database.sql');
        $encrypted = $zip->setEncryptionName('database.sql', ZipArchive::EM_AES_256, (string) config('ops.backup_password'));
        if (! $zip->close() || ! $encrypted) {
            @unlink($zipPath);
            throw new \RuntimeException('تعذّر تشفير أرشيف النسخة الاحتياطية.');
        }
    }

    /**
     * Run a backup archive (or a plain .sql dump) back into the configured database. Everything in it replaces
     * what is there. Meant for the test site and for disaster recovery.
     *
     * @return int statements run
     */
    public static function restore(string $path, ?string $password = null, ?string $connection = null): int
    {
        if (! is_file($path)) {
            throw ValidationException::withMessages(['file' => "الملف غير موجود: $path"]);
        }
        $sql = $path;
        $temp = null;
        if (str_ends_with(strtolower($path), '.zip')) {
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                throw ValidationException::withMessages(['file' => 'تعذّر فتح الأرشيف.']);
            }
            if ($pw = $password ?? (string) config('ops.backup_password')) {
                $zip->setPassword($pw);
            }
            $stream = $zip->getStream('database.sql');
            if (! $stream) {
                throw ValidationException::withMessages(['file' => 'لا يوجد database.sql في الأرشيف، أو كلمة المرور خاطئة.']);
            }
            $temp = tempnam(sys_get_temp_dir(), 'bos-restore-');
            file_put_contents($temp, $stream);
            fclose($stream);
            $zip->close();
            $sql = $temp;
        }
        $h = fopen($sql, 'r');
        $first = (string) fgets($h);
        if (! str_starts_with($first, '-- Insight BOS backup')) {
            fclose($h);
            throw ValidationException::withMessages(['file' => 'الملف ليس نسخة احتياطية من Insight BOS (أو كلمة المرور خاطئة).']);
        }
        $pdo = DB::connection($connection)->getPdo();
        $n = 0;
        $statement = '';
        while (($line = fgets($h)) !== false) {
            if (rtrim($line, "\r\n") === self::SEPARATOR) {
                $s = rtrim(rtrim($statement), ';');
                if ($s !== '') {
                    $pdo->exec($s);
                    $n++;
                }
                $statement = '';
            } else {
                $statement .= $line;
            }
        }
        fclose($h);
        if ($temp) {
            @unlink($temp);
        }

        return $n;
    }
}
