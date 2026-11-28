<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The staff privacy notice (what attendance records, and why), with an acknowledgement. */
class PrivacyController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('self/Privacy', [
            'text' => HrSettingsController::privacyText(),
            'acked_at' => $request->user()->privacy_ack_at?->toIso8601String(),
            'can_edit' => $request->user()->permissionScope('hr.edit') === 'all',
        ]);
    }

    public function acknowledge(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['privacy_ack_at' => now()])->save();
        ActivityLogger::log('hr.privacy_acknowledged', null, 'الاطلاع على سياسة الخصوصية');

        return back()->with('success', 'شكراً، سُجّل اطلاعك.');
    }
}
