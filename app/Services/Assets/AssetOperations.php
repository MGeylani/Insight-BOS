<?php

namespace App\Services\Assets;

use App\Models\Asset;
use App\Models\AssetBooking;
use App\Models\AssetMaintenance;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Services\ActivityLogger;
use App\Services\ExchangeRates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Bookings (no overlaps), maintenance (recurring), subscriptions (renewals) and their daily reminders. */
class AssetOperations
{
    /** @param array{starts_at: string, ends_at: string, project_id?: ?int, purpose?: ?string, user_id?: ?int} $data */
    public static function book(Asset $a, array $data, User $by): AssetBooking
    {
        $from = Carbon::parse($data['starts_at']);
        $to = Carbon::parse($data['ends_at']);
        if ($to->lte($from)) {
            throw ValidationException::withMessages(['ends_at' => 'نهاية الحجز بعد بدايته.']);
        }
        if ($a->status === 'disposed') {
            throw ValidationException::withMessages(['asset_id' => 'الأصل مُستبعد.']);
        }

        return DB::transaction(function () use ($a, $data, $from, $to, $by) {
            Asset::whereKey($a->id)->lockForUpdate()->first();
            $clash = AssetBooking::with('user:id,name')->active()->where('asset_id', $a->id)
                ->where('starts_at', '<', $to)->where('ends_at', '>', $from)->first();
            if ($clash) {
                throw ValidationException::withMessages(['starts_at' => "محجوز لـ {$clash->user?->name} من {$clash->starts_at->format('Y-m-d H:i')} إلى {$clash->ends_at->format('Y-m-d H:i')}."]);
            }
            $b = AssetBooking::create([
                'asset_id' => $a->id, 'starts_at' => $from, 'ends_at' => $to, 'project_id' => $data['project_id'] ?? null,
                'purpose' => $data['purpose'] ?? null, 'user_id' => $data['user_id'] ?? $by->id, 'booked_by' => $by->id,
            ]);
            ActivityLogger::log('assets.booked', $a, "حجز {$a->label()} من {$from->format('Y-m-d H:i')} إلى {$to->format('Y-m-d H:i')}");

            return $b;
        });
    }

    public static function canCancelBooking(User $u, AssetBooking $b): bool
    {
        return $b->booked_by === $u->id || $b->user_id === $u->id || $u->permissionScope('assets.edit') === 'all';
    }

    public static function cancelBooking(AssetBooking $b, User $by): void
    {
        abort_unless(self::canCancelBooking($by, $b), 403);
        $b->update(['cancelled_at' => now()]);
        ActivityLogger::log('assets.booking_cancelled', $b->asset, "إلغاء حجز {$b->asset?->label()}");
    }

    /** @param array<string, mixed> $data */
    public static function schedule(Asset $a, array $data, User $by): AssetMaintenance
    {
        $m = $a->maintenances()->create($data + ['status' => 'scheduled', 'created_by' => $by->id]);
        ActivityLogger::log('assets.maintenance_scheduled', $a, "صيانة «{$m->title}» لـ {$a->label()} في {$m->scheduled_on->toDateString()}");

        return $m;
    }

    /** Done: cost and notes recorded; a recurring job schedules the next one; the asset leaves maintenance. */
    public static function complete(AssetMaintenance $m, string $doneOn, ?float $cost, ?string $notes, User $by): ?AssetMaintenance
    {
        if ($m->status !== 'scheduled') {
            throw ValidationException::withMessages(['done_on' => 'هذه الصيانة ليست مجدولة.']);
        }

        return DB::transaction(function () use ($m, $doneOn, $cost, $notes, $by) {
            $m->update(['status' => 'done', 'done_on' => $doneOn, 'cost' => $cost, 'notes' => $notes ?? $m->notes]);
            $a = $m->asset;
            if ($a->status === 'maintenance') {
                $a->update(['status' => 'available']);
            }
            ActivityLogger::log('assets.maintenance_done', $a, "اكتملت صيانة «{$m->title}» لـ {$a->label()}");
            if ($m->interval_months) {
                return self::schedule($a, [
                    'type' => $m->type, 'title' => $m->title, 'vendor_id' => $m->vendor_id, 'currency' => $m->currency,
                    'interval_months' => $m->interval_months,
                    'scheduled_on' => Carbon::parse($doneOn)->addMonthsNoOverflow($m->interval_months)->toDateString(),
                ], $by);
            }

            return null;
        });
    }

    public static function cancelMaintenance(AssetMaintenance $m): void
    {
        $m->update(['status' => 'cancelled']);
    }

    /**
     * Renew: the date moves one cycle forward (or to $data['period_end']) and the renewal is logged with what it cost,
     * optionally tied to the expense that paid it.
     *
     * @param  array{cost?: mixed, currency?: ?string, period_end?: ?string, expense_id?: ?int, note?: ?string}  $data
     */
    public static function renew(Subscription $s, array $data = [], ?User $by = null): \App\Models\SubscriptionRenewal
    {
        $from = $s->renews_on->copy();
        $to = ! empty($data['period_end']) ? \Illuminate\Support\Carbon::parse($data['period_end'])
            : ($s->cycle === 'yearly' ? $from->copy()->addYearNoOverflow() : $from->copy()->addMonthNoOverflow());
        if ($to->lte($from)) {
            throw ValidationException::withMessages(['period_end' => 'نهاية الفترة بعد موعد التجديد الحالي.']);
        }

        return DB::transaction(function () use ($s, $data, $by, $from, $to) {
            $r = \App\Models\SubscriptionRenewal::create([
                'subscription_id' => $s->id, 'period_start' => $from, 'period_end' => $to,
                'cost' => isset($data['cost']) && $data['cost'] !== '' ? (float) $data['cost'] : (float) $s->cost,
                'currency' => $data['currency'] ?? $s->currency, 'expense_id' => $data['expense_id'] ?? null,
                'note' => $data['note'] ?? null, 'created_by' => $by?->id,
            ]);
            $s->update(['renews_on' => $to]);
            ActivityLogger::log('assets.subscription_renewed', null, "تجديد الاشتراك {$s->name} حتى {$to->toDateString()}");

            return $r;
        });
    }

    /** Undo the latest renewal: the renewal date goes back to what it was. Earlier ones cannot be removed before it. */
    public static function deleteRenewal(\App\Models\SubscriptionRenewal $r): void
    {
        $s = $r->subscription;
        $latest = \App\Models\SubscriptionRenewal::where('subscription_id', $r->subscription_id)->orderByDesc('period_end')->orderByDesc('id')->first();
        if (! $latest || $latest->id !== $r->id) {
            throw ValidationException::withMessages(['renewal' => 'احذف التجديد الأحدث أولاً.']);
        }
        DB::transaction(function () use ($r, $s) {
            $s?->update(['renews_on' => $r->period_start, 'reminded_for' => null]);
            $r->delete();
        });
        ActivityLogger::log('assets.subscription_renewal_deleted', null, 'حذف تجديد الاشتراك '.($s?->name ?? '').' (عاد الموعد إلى '.$r->period_start->toDateString().')');
    }

    /** Monthly and yearly totals of active subscriptions, in USD at today's rates. @return array{monthly_usd: float, yearly_usd: float} */
    public static function costs(): array
    {
        $monthly = Subscription::where('status', 'active')->get()->sum(function (Subscription $s) {
            $rate = ExchangeRates::rateFor($s->currency)['rate'] ?? 1;

            return $s->monthly() / max((float) $rate, 0.000001);
        });

        return ['monthly_usd' => round($monthly, 2), 'yearly_usd' => round($monthly * 12, 2)];
    }

    /** Whoever runs the assets (edit, scope all); super admins when nobody does. @return Collection<int, User> */
    public static function team(): Collection
    {
        $users = User::where('is_active', true)->where('is_guest', false)->get();
        $team = $users->filter(fn (User $u) => ! $u->is_super_admin && $u->permissionScope('assets.edit') === 'all');

        return ($team->isNotEmpty() ? $team : $users->where('is_super_admin', true))->values();
    }

    /** Daily (assets:reminders): renewals, due maintenance, ending warranties. Each is reminded once. */
    public static function reminders(): int
    {
        $sent = 0;
        $team = self::team();
        $notify = function (Collection $to, string $kind, string $title, string $url) use (&$sent) {
            foreach ($to->unique('id') as $u) {
                $u->notify(new TaskNotification(['kind' => $kind, 'title' => $title, 'url' => $url]));
            }
            $sent++;
        };

        Subscription::with('owner')->where('status', 'active')
            ->whereDate('renews_on', '<=', today()->addDays((int) config('assets.renewal_warning_days')))
            ->get()->filter(fn ($s) => ! $s->reminded_for || ! $s->reminded_for->equalTo($s->renews_on))
            ->each(function (Subscription $s) use ($team, $notify) {
                $when = $s->renews_on->lt(today()) ? 'انتهى في' : 'يتجدد في';
                $notify($team->concat([$s->owner])->filter(), 'assets.renewal', "الاشتراك {$s->name} {$when} {$s->renews_on->toDateString()}", '/assets/subscriptions');
                $s->update(['reminded_for' => $s->renews_on]);
            });

        AssetMaintenance::with('asset')->where('status', 'scheduled')->whereNull('reminded_on')
            ->whereDate('scheduled_on', '<=', today()->addDays((int) config('assets.maintenance_warning_days')))
            ->each(function (AssetMaintenance $m) use ($team, $notify) {
                $notify($team, 'assets.maintenance', "صيانة «{$m->title}» لـ {$m->asset?->label()} في {$m->scheduled_on->toDateString()}", '/assets/maintenance');
                $m->update(['reminded_on' => today()]);
            });

        Asset::where('status', '!=', 'disposed')->whereNotNull('warranty_expires_at')
            ->whereDate('warranty_expires_at', '>=', today())
            ->whereDate('warranty_expires_at', '<=', today()->addDays((int) config('assets.warranty_warning_days')))
            ->get()->filter(fn ($a) => ! $a->warranty_reminded_for || ! $a->warranty_reminded_for->equalTo($a->warranty_expires_at))
            ->each(function (Asset $a) use ($team, $notify) {
                $notify($team, 'assets.warranty', "ضمان {$a->label()} ينتهي في {$a->warranty_expires_at->toDateString()}", "/assets/{$a->id}");
                $a->update(['warranty_reminded_for' => $a->warranty_expires_at]);
            });

        return $sent;
    }
}
