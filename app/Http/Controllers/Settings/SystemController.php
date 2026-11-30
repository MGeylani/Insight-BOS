<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Backup as BackupRecord;
use App\Services\Ops\Backup;
use App\Services\Ops\SystemStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** System status for the admin (settings.manage): scheduler, backups, stuck files, recent errors. */
class SystemController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('settings/System', ['status' => SystemStatus::report()]);
    }

    public function backup(Request $request): RedirectResponse
    {
        $b = Backup::run($request->user());

        return back()->with($b->status === 'ok' ? 'success' : 'error', match ($b->status) {
            'ok' => 'أُخذت نسخة احتياطية ورُفعت إلى خدمة التخزين.',
            'local' => 'أُخذت النسخة لكنها على الخادم فقط: '.($b->error ?? ''),
            default => 'فشلت النسخة الاحتياطية: '.($b->error ?? ''),
        });
    }

    /** A backup kept on the server (no provider, or the upload failed) can be downloaded by hand. */
    public function download(BackupRecord $backup): BinaryFileResponse
    {
        abort_unless($backup->local_path && Storage::disk('local')->exists($backup->local_path), 404);

        return response()->download(Storage::disk('local')->path($backup->local_path), $backup->name);
    }
}
