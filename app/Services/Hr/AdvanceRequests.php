<?php

namespace App\Services\Hr;

use App\Models\Account;
use App\Models\Advance;
use App\Models\AdvanceRequest;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Finance\Expenses;
use App\Services\Finance\Payables;
use Illuminate\Support\Collection;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Employees asking for a salary advance — only while payroll's «advance requests» switch is on (off by default:
 * finance records advances for anyone from «السلف والعهد»). Approval hands out the advance from an account;
 * payroll then recovers it at once or in instalments.
 */
class AdvanceRequests
{
    public static function enabled(): bool
    {
        return (bool) Payroll::settings()['advance_requests'];
    }

    /** Who decides: finance handing out advances (finance.create, scope all). */
    public static function canDecide(User $u, ?AdvanceRequest $r = null): bool
    {
        return $u->permissionScope('finance.create') === 'all' && (! $r || ($r->status === 'pending' && ($r->user_id !== $u->id || $u->is_super_admin)));
    }

    /** @param array{amount: float, reason?: ?string, repay_mode: string, instalments?: ?int} $data */
    public static function request(User $user, array $data): AdvanceRequest
    {
        if (! self::enabled()) {
            abort(403, 'طلب السلف غير متاح حالياً.');
        }
        if ($user->isContractor() || $user->is_guest) {
            abort(403);
        }
        if (AdvanceRequest::where('user_id', $user->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['amount' => 'لديك طلب سلفة بانتظار القرار.']);
        }
        $r = new AdvanceRequest([
            'user_id' => $user->id, 'amount' => round((float) $data['amount'], 2), 'reason' => $data['reason'] ?? null,
            ...self::repay($data),
        ]);
        $r->status = 'pending';
        $r->save();
        ActivityLogger::log('payroll.advance_requested', $r, "طلب سلفة {$r->amount} USD");
        Payroll::notify(self::deciders()->reject(fn (User $u) => $u->id === $user->id), 'payroll.advance_requested', "طلب سلفة من {$user->name}",
            number_format((float) $r->amount, 2).' USD'.($r->reason ? " — {$r->reason}" : ''), '/finance/advances');

        return $r;
    }

    /** Approve: hand out the advance from an account (amount converted when the account is not in USD). */
    public static function approve(AdvanceRequest $r, User $by, int $accountId, string $date, ?string $note = null): Advance
    {
        $account = Account::where('is_active', true)->findOrFail($accountId);
        $rate = Expenses::rate($account->currency, $date);

        return DB::transaction(function () use ($r, $by, $account, $rate, $date, $note) {
            // One advance per request, however many times «اعتماد» is pressed.
            self::lockPending($r);
            abort_unless(self::canDecide($by, $r), 403);
            $adv = Payables::giveAdvance([
                'user_id' => $r->user_id, 'kind' => 'salary_advance', 'account_id' => $account->id, 'date' => $date,
                'amount' => round((float) $r->amount * $rate, 2), 'notes' => $r->reason, 'repay_mode' => $r->repay_mode, 'instalments' => $r->instalments,
            ], $by->id);
            $r->forceFill(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note, 'advance_id' => $adv->id])->save();
            Payroll::notify(User::whereKey($r->user_id)->get(), 'payroll.advance_decided', 'اعتُمد طلب السلفة',
                "{$adv->number}: ".number_format((float) $adv->amount, 2)." {$adv->currency}".($note ? " — $note" : ''), '/self/advances');

            return $adv;
        });
    }

    public static function reject(AdvanceRequest $r, User $by, string $note): void
    {
        DB::transaction(function () use ($r, $by, $note) {
            self::lockPending($r);
            abort_unless(self::canDecide($by, $r), 403);
            $r->forceFill(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
            ActivityLogger::log('payroll.advance_rejected', $r, "رفض طلب سلفة: $note");
            Payroll::notify(User::whereKey($r->user_id)->get(), 'payroll.advance_decided', 'رُفض طلب السلفة', $note, '/self/advances');
        });
    }

    private static function lockPending(AdvanceRequest $r): void
    {
        RowLock::refresh($r);
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'الطلب ليس بانتظار الاعتماد.']);
        }
    }

    public static function cancel(AdvanceRequest $r, User $by): void
    {
        abort_unless($r->user_id === $by->id && $r->status === 'pending', 403);
        $r->forceFill(['status' => 'cancelled'])->save();
    }

    /** @param array<string, mixed> $data @return array{repay_mode: string, instalments: ?int} */
    public static function repay(array $data): array
    {
        $mode = ($data['repay_mode'] ?? 'once') === 'instalments' ? 'instalments' : 'once';
        $n = $mode === 'instalments' ? (int) ($data['instalments'] ?? 0) : null;
        if ($mode === 'instalments' && ($n < 2 || $n > 24)) {
            throw ValidationException::withMessages(['instalments' => 'عدد الأقساط من 2 إلى 24.']);
        }

        return ['repay_mode' => $mode, 'instalments' => $n];
    }

    /** @return Collection<int, User> */
    public static function deciders(): Collection
    {
        return User::where('is_active', true)->where('is_guest', false)->get()->filter(fn (User $u) => self::canDecide($u))->values();
    }
}
