<?php

namespace App\Services\Storage;

use App\Models\Announcement;
use App\Models\Asset;
use App\Models\Attachment;
use App\Models\Channel;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Deliverable;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Quote;
use App\Models\StorageConnection;
use App\Models\Task;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Comms\Announcements;
use App\Services\Comms\Chat;
use App\Services\Finance\Expenses;
use App\Services\Finance\PayoutProofs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Mime\MimeTypes;

/**
 * The only place that uploads, retries and deletes attachments.
 *
 * Upload: the file is kept in a temporary local file, an attachment row is created (pending) and the
 * upload is tried at once. On success the temporary file is removed (BOS never keeps files); on failure
 * the row is marked failed with the error, and `storage:retry` (scheduler) or the retry button tries again.
 */
class Attachments
{
    /** Record types that take attachments: morph key => [model, permission module]. */
    public const TYPES = [
        'client' => [Client::class, 'crm'],
        'project' => [Project::class, 'projects'],
        'contract' => [Contract::class, 'crm'],
        'quote' => [Quote::class, 'crm'],
        'task' => [Task::class, 'tasks'],
        'invoice' => [Invoice::class, 'finance'],
        'expense' => [Expense::class, 'finance'],
        'employee' => [Employee::class, 'hr'],
        'asset' => [Asset::class, 'assets'],
        'channel' => [Channel::class, 'comms'],
        'announcement' => [Announcement::class, 'comms'],
        'deliverable' => [Deliverable::class, 'projects'],
        // Proof of payment on money paid out (PayoutProofs).
        'vendor_payment' => [\App\Models\VendorPayment::class, 'finance'],
        'advance' => [\App\Models\Advance::class, 'finance'],
        'reimbursement' => [\App\Models\Reimbursement::class, 'finance'],
    ];

    /** Record types whose files can be shown to the client in the portal's file library. */
    public const CLIENT_SHAREABLE = ['client', 'project'];

    private const TEMP_DIR = 'attachment-uploads';

    /**
     * The only types BOS shows in the browser from its own address: pictures, video, audio and PDF. Every other
     * file is handed over as a download (see headers()). Exact names on purpose: no prefixes, no "+xml" types.
     */
    public const INLINE_TYPES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/bmp', 'image/x-ms-bmp',
        'image/vnd.microsoft.icon', 'image/x-icon',
        'video/mp4', 'video/webm', 'video/ogg', 'video/quicktime', 'video/x-m4v', 'video/3gpp', 'video/x-matroska',
        'audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/aac', 'audio/ogg', 'audio/wav', 'audio/x-wav', 'audio/webm',
        'audio/flac', 'audio/x-flac',
        'application/pdf',
    ];

    /** What the content check answers when it cannot tell: the file extension is asked next (detectType()). */
    private const VAGUE_TYPES = [
        'application/octet-stream', 'application/zip', 'text/plain', 'application/x-empty', 'inode/x-empty',
        'application/cdfv2', 'application/x-ole-storage',
    ];

    public static function resolve(string $type, int $id): Model
    {
        $class = self::TYPES[$type][0] ?? abort(404);

        return $class::findOrFail($id);
    }

    public static function can(User $user, Model $owner, string $action): bool
    {
        // Expense receipts: whoever sees the expense views them; its submitter (while pending), approvers and finance add or remove them.
        if ($owner instanceof Expense) {
            return $action === 'view' ? $owner->isVisibleTo($user) : Expenses::canAttach($user, $owner);
        }
        // Proofs of payment: finance sees and attaches them (PayoutProofs).
        if (isset(PayoutProofs::TYPES[$owner->getMorphClass()])) {
            return $action === 'view' ? PayoutProofs::canView($user, $owner) : PayoutProofs::canAttach($user);
        }
        // Chat files: readers of the channel see them, anyone who may post there uploads them.
        if ($owner instanceof Channel) {
            return $action === 'view' ? Chat::canRead($user, $owner) : Chat::canPost($user, $owner);
        }
        // Announcement files: its readers see them, whoever manages it adds or removes them.
        if ($owner instanceof Announcement) {
            return $action === 'view' ? Announcements::canSee($user, $owner) : Announcements::canManage($user, $owner);
        }
        $module = self::TYPES[$owner->getMorphClass()][1] ?? null;

        return $module !== null && $user->hasPermission("$module.$action") && $owner->isVisibleTo($user, "$module.$action");
    }

    /** Upload rules for the UI and validation. @return array<string, mixed> */
    public static function policy(): array
    {
        $c = StorageConnection::active();

        return [
            'connected' => $c?->status === 'connected',
            'provider' => $c ? (Providers::all()[$c->provider]['label'] ?? $c->provider) : null,
            'max_mb' => (int) ($c->max_upload_mb ?? 100),
            'types' => array_values($c->allowed_types ?? []),
        ];
    }

    /** Everything the attachments panel needs for one record. @return array<string, mixed> */
    public static function payload(Model $owner, User $user): array
    {
        return [
            'type' => $owner->getMorphClass(),
            'id' => $owner->getKey(),
            'items' => self::listFor($owner, $user),
            'can_upload' => self::can($user, $owner, 'edit'),
            'can_share' => in_array($owner->getMorphClass(), self::CLIENT_SHAREABLE, true) && self::can($user, $owner, 'edit'),
            'policy' => self::policy(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function listFor(Model $owner, User $user): array
    {
        $canEdit = self::can($user, $owner, 'edit');

        return Attachment::with('uploader:id,name')
            ->where('attachable_type', $owner->getMorphClass())->where('attachable_id', $owner->getKey())
            ->latest('id')->get()
            ->map(fn (Attachment $a) => [
                ...$a->only('id', 'name', 'size', 'mime', 'status', 'provider', 'attempts', 'version'),
                'proofable' => $owner->getMorphClass() === 'task' && $a->isProofable(),
                'client_visible' => (bool) $a->client_visible,
                'error' => $a->status === 'failed' ? $a->error : null,
                'uploader' => $a->uploader?->name,
                'created_at' => $a->created_at?->toIso8601String(),
                'can_delete' => $canEdit,
                'can_retry' => $canEdit && $a->status !== 'uploaded',
            ])->all();
    }

    /**
     * The file's type as the server reads it: from its content, and from its extension only when the content
     * check is vague (an Office file reads as a zip). The type the browser sends with the upload is never used.
     * A type BOS shows in the page (INLINE_TYPES, SVG) has to come from the content itself.
     */
    public static function detectType(UploadedFile $file): string
    {
        try {
            $byContent = strtolower((string) $file->getMimeType());
        } catch (\Throwable) {
            $byContent = '';
        }
        if ($byContent !== '' && ! in_array($byContent, self::VAGUE_TYPES, true)) {
            return $byContent;
        }
        $ext = strtolower($file->getClientOriginalExtension());
        $byExt = $ext !== '' ? strtolower((string) (MimeTypes::getDefault()->getMimeTypes($ext)[0] ?? '')) : '';
        if ($byExt !== '' && $byExt !== 'image/svg+xml' && ! in_array($byExt, self::INLINE_TYPES, true)) {
            return $byExt;
        }

        return $byContent ?: 'application/octet-stream';
    }

    /**
     * Headers for sending a stored file to a browser. INLINE_TYPES go out under their own type and open in the
     * page; anything else is a plain download that the browser never reads as a page of this site. An SVG keeps
     * its type so an <img> can draw it, but opened on its own it downloads too.
     *
     * @return array<string, string>
     */
    public static function headers(Attachment $a, bool $download = false, string $cache = 'private, max-age=3600'): array
    {
        $type = strtolower(trim(explode(';', (string) $a->mime)[0]));
        $name = '; filename*=UTF-8\'\''.rawurlencode($a->name);
        $headers = ['Cache-Control' => $cache, 'X-Content-Type-Options' => 'nosniff'];
        if (in_array($type, self::INLINE_TYPES, true)) {
            return $headers + ['Content-Type' => $type, 'Content-Disposition' => ($download ? 'attachment' : 'inline').$name];
        }

        return $headers + [
            'Content-Type' => $type === 'image/svg+xml' ? $type : 'application/octet-stream',
            'Content-Disposition' => 'attachment'.$name,
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ];
    }

    /**
     * Send the file's bytes through BOS (the temporary copy while the upload is pending, else read from the
     * provider). Used where the reader has no access to the agency's storage account: the client portal.
     */
    public static function stream(Attachment $a, bool $download = false): Response
    {
        $headers = self::headers($a, $download) + ['Accept-Ranges' => 'bytes'];
        if ($a->temp_path && Storage::disk('local')->exists($a->temp_path)) {
            // BinaryFileResponse answers Range requests itself.
            return response()->file(Storage::disk('local')->path($a->temp_path), $headers);
        }
        abort_unless($a->isUploaded() && $a->storageConnection, 404);
        // Seeking inside a video: the browser asks for a byte range, which is passed on to the provider.
        $range = self::range(request()->header('Range'), (int) $a->size);
        try {
            $remote = Providers::driver($a->storageConnection)->read($a->external_id, $range ? "bytes={$range[0]}-{$range[1]}" : null);
        } catch (StorageException $e) {
            abort($e->status === 416 ? 416 : 502, $e->getMessage());
        }
        $status = 200;
        if ($range && $remote->status() === 206) {
            $status = 206;
            $headers['Content-Range'] = $remote->header('Content-Range') ?: "bytes {$range[0]}-{$range[1]}/{$a->size}";
            $headers['Content-Length'] = (string) ($range[1] - $range[0] + 1);
        } elseif ($a->size > 0) {
            $headers['Content-Length'] = (string) $a->size;
        }
        $body = $remote->toPsrResponse()->getBody();

        return new StreamedResponse(function () use ($body) {
            while (! $body->eof()) {
                echo $body->read(1024 * 256);
                flush();
            }
        }, $status, $headers);
    }

    /**
     * One byte range out of a Range header ("bytes=0-", "bytes=500-999", "bytes=-500").
     *
     * @return array{0: int, 1: int}|null null = the whole file
     */
    public static function range(?string $header, int $size): ?array
    {
        if (! $header || $size <= 0 || ! preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $m) || ($m[1] === '' && $m[2] === '')) {
            return null;
        }
        if ($m[1] === '') {
            $start = max(0, $size - (int) $m[2]);
            $end = $size - 1;
        } else {
            $start = (int) $m[1];
            $end = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
        }
        if ($start > $end || $start >= $size) {
            abort(416, 'Range Not Satisfiable', ['Content-Range' => "bytes */$size"]);
        }

        return [$start, $end];
    }

    public static function store(Model $owner, UploadedFile $file, User $user): Attachment
    {
        $c = StorageManager::connected();
        if (! $c) {
            throw ValidationException::withMessages(['file' => 'لا توجد خدمة تخزين مربوطة. اربطها من الإعدادات ← التخزين السحابي.']);
        }
        $policy = self::policy();
        $ext = strtolower($file->getClientOriginalExtension());
        if ($policy['types'] && ! in_array($ext, $policy['types'], true)) {
            throw ValidationException::withMessages(['file' => 'نوع الملف غير مسموح. المسموح: '.implode('، ', $policy['types'])]);
        }
        if ($file->getSize() > $policy['max_mb'] * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => "حجم الملف أكبر من الحد المسموح ({$policy['max_mb']} ميغابايت)."]);
        }

        $temp = Storage::disk('local')->putFileAs(self::TEMP_DIR, $file, (string) Str::uuid());
        if ($temp === false) {
            throw ValidationException::withMessages(['file' => 'تعذّر استلام الملف على الخادم.']);
        }
        $a = Attachment::create([
            'attachable_type' => $owner->getMorphClass(),
            'attachable_id' => $owner->getKey(),
            'storage_connection_id' => $c->id,
            'provider' => $c->provider,
            'name' => mb_substr($file->getClientOriginalName() ?: 'file', 0, 190),
            'size' => (int) $file->getSize(),
            'mime' => self::detectType($file),
            'temp_path' => $temp,
            'uploaded_by' => $user->id,
        ]);
        $a->status = 'pending';
        ActivityLogger::log('files.uploaded', $owner, "رفع الملف: {$a->name}");
        // A large file goes up in the background (the page comes back at once, «قيد الرفع» until done);
        // small ones are sent now. With QUEUE_CONNECTION=sync (tests, or no queue) both run now.
        if ($a->size > config('ops.background_upload_mb', 5) * 1024 * 1024 && config('queue.default') !== 'sync') {
            $a->save();
            \App\Jobs\UploadAttachment::dispatch($a->id)->afterCommit();
        } else {
            self::attempt($a);
        }

        return $a;
    }

    /** Try (again) to send a pending or failed attachment to its provider. */
    public static function attempt(Attachment $a): bool
    {
        if ($a->isUploaded()) {
            return true;
        }
        $c = $a->storageConnection;
        $owner = $a->attachable;
        $path = $a->temp_path ? Storage::disk('local')->path($a->temp_path) : null;

        try {
            if (! $owner) {
                throw new StorageException('السجل المرتبط بالملف لم يعد موجوداً.');
            }
            if (! $path || ! is_file($path)) {
                throw new StorageException('النسخة المؤقتة من الملف لم تعد موجودة على الخادم؛ ارفعه من جديد.');
            }
            if (! $c || $c->status !== 'connected') {
                throw new StorageException('خدمة التخزين غير مربوطة حالياً.');
            }
            $folder = StorageManager::folderFor($c, $owner);
            $result = Providers::driver($c)->upload($path, $a->name, $a->mime ?: 'application/octet-stream', $folder);
        } catch (StorageException $e) {
            if ($e->status === 404 && $c && $owner) {
                StorageManager::forget($c, $owner); // a folder was removed in the provider: recreate next time
            }
            $a->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000), 'attempts' => $a->attempts + 1])->save();

            return false;
        }

        $temp = $a->temp_path;
        $a->forceFill([
            'status' => 'uploaded', 'error' => null, 'attempts' => $a->attempts + 1, 'uploaded_at' => now(),
            'external_id' => $result['external_id'], 'url' => $result['url'], 'size' => $result['size'] ?: $a->size,
            'mime' => $result['mime'] ?: $a->mime, 'temp_path' => null,
        ])->save();
        Storage::disk('local')->delete($temp);

        return true;
    }

    /**
     * A second record of a stored file under another owner (no second upload): used to send a task's file to the
     * client as a deliverable version. A file still waiting for its upload gets its own temporary copy.
     */
    public static function alias(Attachment $src, Model $owner, User $by): Attachment
    {
        if (! $src->isUploaded()) {
            self::attempt($src);
            $src->refresh();
        }
        $a = new Attachment([
            'attachable_type' => $owner->getMorphClass(), 'attachable_id' => $owner->getKey(),
            'storage_connection_id' => $src->storage_connection_id, 'provider' => $src->provider, 'name' => $src->name,
            'size' => $src->size, 'mime' => $src->mime, 'uploaded_by' => $by->id, 'source_id' => $src->id,
        ]);
        if ($src->isUploaded()) {
            $a->forceFill(['status' => 'uploaded', 'external_id' => $src->external_id, 'url' => $src->url, 'uploaded_at' => $src->uploaded_at])->save();
        } else {
            $temp = null;
            if ($src->temp_path && Storage::disk('local')->exists($src->temp_path)) {
                $temp = self::TEMP_DIR.'/'.Str::uuid();
                Storage::disk('local')->copy($src->temp_path, $temp);
            }
            $a->forceFill(['status' => $src->status ?: 'pending', 'temp_path' => $temp, 'error' => $src->error])->save();
        }

        return $a;
    }

    /** Remove the attachment: from the provider when it was uploaded there, and from BOS. */
    public static function delete(Attachment $a): void
    {
        // The stored file may be shared with another record (a task file sent as a deliverable): keep it while one remains.
        $shared = $a->external_id && Attachment::whereKeyNot($a->id)->where('storage_connection_id', $a->storage_connection_id)->where('external_id', $a->external_id)->exists();
        if ($a->isUploaded() && $a->external_id && ! $shared) {
            $c = $a->storageConnection;
            if ($c && ! empty($c->credentials) && $c->status === 'connected') {
                try {
                    Providers::driver($c)->delete($a->external_id);
                } catch (StorageException $e) {
                    throw ValidationException::withMessages(['file' => 'تعذّر حذف الملف من خدمة التخزين: '.$e->getMessage()]);
                }
            }
        }
        if ($a->temp_path) {
            Storage::disk('local')->delete($a->temp_path);
        }
        $a->forceFill(['temp_path' => null])->save();
        $a->delete();
        if ($a->attachable) {
            ActivityLogger::log('files.deleted', $a->attachable, "حذف الملف: {$a->name}");
        }
    }

    /** Retry failed uploads (scheduler). @return array{0: int, 1: int} [uploaded, still failing] */
    public static function retryFailed(int $limit = 50): array
    {
        $ok = 0;
        $bad = 0;
        Attachment::whereIn('status', ['pending', 'failed'])->where('attempts', '<', Attachment::MAX_AUTO_ATTEMPTS)
            ->where('created_at', '<', now()->subMinute())->orderBy('id')->limit($limit)->get()
            ->each(function (Attachment $a) use (&$ok, &$bad) {
                self::attempt($a) ? $ok++ : $bad++;
            });

        return [$ok, $bad];
    }
}
