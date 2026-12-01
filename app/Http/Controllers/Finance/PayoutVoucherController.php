<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Advance;
use App\Models\Reimbursement;
use App\Models\VendorPayment;
use App\Services\ActivityLogger;
use App\Services\Finance\PayoutPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Printed payment vouchers (سند صرف) for vendor payments, advances and reimbursements: finance prints them, the payee signs. */
class PayoutVoucherController extends Controller
{
    public function vendorPayment(Request $request, VendorPayment $payment): Response
    {
        return $this->pdf($request, $payment);
    }

    public function advance(Request $request, Advance $advance): Response
    {
        return $this->pdf($request, $advance);
    }

    public function reimbursement(Request $request, Reimbursement $reimbursement): Response
    {
        return $this->pdf($request, $reimbursement);
    }

    private function pdf(Request $request, VendorPayment|Advance|Reimbursement $doc): Response
    {
        abort_unless($request->user()->permissionScope('finance.view') === 'all', 403, 'طباعة سندات الصرف للمالية بنطاق «الكل».');
        $pdf = PayoutPdf::render($doc);
        ActivityLogger::log('finance.voucher_printed', $doc, 'طباعة سند الصرف '.PayoutPdf::number($doc));
        $name = PayoutPdf::filename($doc);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline')."; filename=\"$name\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
