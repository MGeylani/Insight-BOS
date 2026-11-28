<?php

namespace App\Services\Assets;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Services\ActivityLogger;
use App\Services\ExchangeRates;
use App\Services\NumberSequencer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The single place that registers assets and moves them between people. */
class Assets
{
    /** @param array<string, mixed> $data */
    public static function create(array $data, User $by): Asset
    {
        return DB::transaction(function () use ($data, $by) {
            $a = Asset::create(self::priced($data) + ['tag' => NumberSequencer::next('asset'), 'status' => 'available', 'created_by' => $by->id]);
            ActivityLogger::log('assets.created', $a, "تسجيل الأصل {$a->label()}");

            return $a;
        });
    }

    /** @param array<string, mixed> $data */
    public static function update(Asset $a, array $data): void
    {
        $a->fill(self::priced($data, $a))->save();
        if ($changes = ActivityLogger::diff($a)) {
            ActivityLogger::log('assets.updated', $a, "تعديل الأصل {$a->label()}", $changes);
        }
    }

    /** Lock the exchange rate of the purchase date with the cost. @param array<string, mixed> $data */
    private static function priced(array $data, ?Asset $a = null): array
    {
        $currency = $data['currency'] ?? $a?->currency ?? 'USD';
        $date = $data['purchase_date'] ?? $a?->purchase_date;
        if (! $a || $currency !== $a->currency || (string) $date !== (string) $a->purchase_date?->toDateString()) {
            $rate = ExchangeRates::rateFor($currency, $date ? \Illuminate\Support\Carbon::parse($date) : null)
                ?? throw ValidationException::withMessages(['currency' => "لا يوجد سعر صرف لـ {$currency}. أدخله من «العملات وأسعار الصرف»."]);
            $data['fx_rate'] = $rate['rate'];
        }

        return $data;
    }

    /** Hand the asset to someone (from available, or straight from another holder). */
    public static function assign(Asset $a, User $to, string $condition, ?string $note, User $by): AssetAssignment
    {
        if ($a->status === 'disposed') {
            throw ValidationException::withMessages(['user_id' => 'الأصل مُستبعد.']);
        }
        if ($a->status === 'maintenance') {
            throw ValidationException::withMessages(['user_id' => 'الأصل في الصيانة؛ استلمه أولاً.']);
        }
        if ($a->holder_id === $to->id) {
            throw ValidationException::withMessages(['user_id' => 'الأصل في عهدته بالفعل.']);
        }
        if ($to->is_guest || ! $to->is_active) {
            throw ValidationException::withMessages(['user_id' => 'لا يمكن تسليم العهدة لهذا الحساب.']);
        }

        return DB::transaction(function () use ($a, $to, $condition, $note, $by) {
            if ($open = $a->openAssignment()) {
                $open->update(['returned_at' => now(), 'received_by' => $by->id, 'condition_in' => $condition, 'note_in' => 'نُقلت إلى '.$to->name]);
            }
            $row = $a->assignments()->create([
                'user_id' => $to->id, 'assigned_at' => now(), 'assigned_by' => $by->id, 'condition_out' => $condition, 'note_out' => $note,
            ]);
            $a->update(['status' => 'assigned', 'holder_id' => $to->id, 'condition' => $condition]);
            ActivityLogger::log('assets.assigned', $a, "تسليم {$a->label()} إلى {$to->name}");
            if ($to->id !== $by->id) {
                $to->notify(new TaskNotification(['kind' => 'assets.assigned', 'title' => "استلمت عهدة: {$a->label()}", 'url' => "/assets/{$a->id}"]));
            }

            return $row;
        });
    }

    /** Take the asset back from its holder; damaged items can go straight to maintenance. */
    public static function receive(Asset $a, string $condition, ?string $note, User $by, bool $toMaintenance = false): void
    {
        $open = $a->openAssignment() ?? throw ValidationException::withMessages(['condition' => 'الأصل ليس في عهدة أحد.']);
        DB::transaction(function () use ($a, $open, $condition, $note, $by, $toMaintenance) {
            $open->update(['returned_at' => now(), 'received_by' => $by->id, 'condition_in' => $condition, 'note_in' => $note]);
            $a->update(['status' => $toMaintenance ? 'maintenance' : 'available', 'holder_id' => null, 'condition' => $condition]);
            ActivityLogger::log('assets.returned', $a, "استلام {$a->label()} من {$open->user?->name}");
        });
    }

    public static function setMaintenance(Asset $a, bool $on): void
    {
        if ($on && $a->status !== 'available') {
            throw ValidationException::withMessages(['status' => 'استلم الأصل من حامله قبل إرساله للصيانة.']);
        }
        if (! $on && $a->status !== 'maintenance') {
            return;
        }
        $a->update(['status' => $on ? 'maintenance' : 'available']);
        ActivityLogger::log($on ? 'assets.maintenance' : 'assets.back_from_maintenance', $a, ($on ? 'إرسال للصيانة: ' : 'عودة من الصيانة: ').$a->label());
    }

    /** Retire the asset (sold, scrapped, donated, lost). It stays in the register as disposed. */
    public static function dispose(Asset $a, string $date, string $method, ?float $value, ?string $note, User $by): void
    {
        if ($a->status === 'disposed') {
            throw ValidationException::withMessages(['method' => 'الأصل مُستبعد بالفعل.']);
        }
        DB::transaction(function () use ($a, $date, $method, $value, $note, $by) {
            if ($open = $a->openAssignment()) {
                $open->update(['returned_at' => now(), 'received_by' => $by->id, 'condition_in' => $a->condition, 'note_in' => 'استبعاد الأصل']);
            }
            $a->update(['status' => 'disposed', 'holder_id' => null, 'disposed_at' => $date, 'disposal_method' => $method, 'disposal_value' => $value, 'disposal_note' => $note]);
            ActivityLogger::log('assets.disposed', $a, "استبعاد {$a->label()} (".config("assets.disposal_methods.$method").')');
        });
    }

    public static function undispose(Asset $a): void
    {
        $a->update(['status' => 'available', 'disposed_at' => null, 'disposal_method' => null, 'disposal_value' => null, 'disposal_note' => null]);
        ActivityLogger::log('assets.undisposed', $a, "إلغاء استبعاد {$a->label()}");
    }

    /** What a person holds now (HR profile, offboarding). @return list<array<string, mixed>> */
    public static function heldBy(int $userId): array
    {
        return Asset::with('category:id,name')->where('holder_id', $userId)->where('status', 'assigned')->orderBy('tag')->get()
            ->map(fn (Asset $a) => [...$a->only('id', 'tag', 'name', 'serial', 'condition'), 'category' => $a->category?->name,
                'since' => $a->assignments()->whereNull('returned_at')->value('assigned_at')])->all();
    }
}
