<?php

namespace App\Services\Finance;

use App\Models\Advance;
use App\Models\Attachment;
use App\Models\Reimbursement;
use App\Models\User;
use App\Models\VendorPayment;
use App\Services\Storage\Attachments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

/**
 * Proof of payment on money paid out: a vendor or contractor payment, an advance, a reimbursement. One rule, one
 * place: the vendor's invoice stays on its credit expense (required when it is approved); the payment carries the
 * proof that it was paid — the transfer receipt, the vendor's receipt for cash, or (no receipt) the paper voucher
 * filled in with the vendor, or the printed voucher signed by the employee who received cash.
 *
 * A missing proof never blocks recording the payment (a voucher can only be printed once the payment exists): it is
 * flagged «ناقصة الإثبات» and listed on the finance dashboard until a file is attached. The proof is an attachment
 * of the record on the connected cloud storage; a reversed payment keeps it for the archive.
 */
class PayoutProofs
{
    /** morph alias => model */
    public const TYPES = [
        'vendor_payment' => VendorPayment::class,
        'advance' => Advance::class,
        'reimbursement' => Reimbursement::class,
    ];

    /** Who attaches or removes proofs: finance entering or editing payments for everyone. */
    public static function canAttach(User $user): bool
    {
        return $user->permissionScope('finance.create') === 'all' || $user->permissionScope('finance.edit') === 'all';
    }

    /** Who sees them: finance with scope «all» (the employee's own advance page shows its proof too). */
    public static function canView(User $user, Model $doc): bool
    {
        return $user->permissionScope('finance.view') === 'all'
            || ($doc instanceof Advance && (int) $doc->user_id === $user->id);
    }

    /** Attach a proof uploaded with the payment form (inside the caller's transaction: a refused file undoes the payment). */
    public static function attach(Model $doc, ?UploadedFile $file, User $by): void
    {
        if ($file) {
            Attachments::store($doc, $file, $by);
        }
    }

    /** @return array<int, list<array{id: int, name: string, status: string}>> record id => its proof files */
    public static function filesFor(string $type, iterable $ids): array
    {
        return Attachment::where('attachable_type', $type)->whereIn('attachable_id', collect($ids)->all())->orderBy('id')
            ->get(['id', 'attachable_id', 'name', 'status'])
            ->groupBy('attachable_id')
            ->map(fn ($g) => $g->map(fn (Attachment $a) => ['id' => $a->id, 'name' => $a->name, 'status' => $a->status])->values()->all())
            ->all();
    }

    /** Posted records of a type with no proof attached. */
    private static function missingQuery(string $type): Builder
    {
        $class = self::TYPES[$type];

        return $class::query()->where('status', 'posted')->whereNotExists(fn ($q) => $q->from('attachments')
            ->whereColumn('attachments.attachable_id', (new $class)->getTable().'.id')
            ->where('attachments.attachable_type', $type)->whereNull('attachments.deleted_at'));
    }

    public static function missingCount(): int
    {
        return collect(array_keys(self::TYPES))->sum(fn ($t) => self::missingQuery($t)->count());
    }

    /** Payouts waiting for their proof, oldest first. @return list<array<string, mixed>> */
    public static function missing(int $limit = 50): array
    {
        $rows = collect();
        foreach (self::missingQuery('vendor_payment')->with('vendor:id,name')->get() as $p) {
            $rows->push(self::row('vendor_payment', $p->id, $p->number, $p->vendor?->name, $p->amount, $p->currency, $p->date, "/finance/vendors/{$p->vendor_id}"));
        }
        foreach (self::missingQuery('advance')->with('user:id,name')->get() as $a) {
            $rows->push(self::row('advance', $a->id, $a->number, $a->user?->name, $a->amount, $a->currency, $a->date, "/finance/advances/{$a->id}"));
        }
        foreach (self::missingQuery('reimbursement')->with('user:id,name')->get() as $r) {
            $rows->push(self::row('reimbursement', $r->id, PayoutPdf::number($r), $r->user?->name, $r->amount, $r->currency, $r->date, '/finance/reimbursements'));
        }

        return $rows->sortBy('date')->take($limit)->values()->all();
    }

    /** Vendor payments still not settled against any vendor invoice (advance payments «بلا فاتورة»). @return list<array<string, mixed>> */
    public static function unbilled(): array
    {
        return VendorPayment::posted()->with('vendor:id,name')->withSum('allocations', 'payment_amount')->orderBy('date')->get()
            ->filter(fn (VendorPayment $p) => round((float) $p->amount - (float) $p->allocations_sum_payment_amount, 2) > 0)
            ->map(fn (VendorPayment $p) => self::row('vendor_payment', $p->id, $p->number, $p->vendor?->name,
                round((float) $p->amount - (float) $p->allocations_sum_payment_amount, 2), $p->currency, $p->date, "/finance/vendors/{$p->vendor_id}"))
            ->values()->all();
    }

    /** @return array<string, mixed> */
    private static function row(string $type, int $id, ?string $number, ?string $payee, $amount, string $currency, $date, string $url): array
    {
        return [
            'type' => $type, 'id' => $id, 'number' => $number, 'payee' => $payee, 'amount' => (float) $amount, 'currency' => $currency,
            'date' => $date->toDateString(), 'url' => $url,
            'kind' => ['vendor_payment' => 'دفعة مورد', 'advance' => 'عهدة/سلفة', 'reimbursement' => 'تعويض'][$type],
        ];
    }
}
