<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetBooking;
use App\Models\AssetMaintenance;
use App\Models\Currency;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ActivityLogger;
use App\Services\Assets\AssetOperations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Equipment bookings, maintenance and software/hosting subscriptions. */
class AssetOpsController extends Controller
{
    public function bookings(Request $request): Response
    {
        $user = $request->user();
        $m = (string) $request->query('month');
        $month = preg_match('/^\d{4}-\d{2}$/', $m) ? Carbon::createFromFormat('Y-m-d', "$m-01")->startOfDay() : today()->startOfMonth();
        $from = $month->copy()->subDays(7);
        $to = $month->copy()->endOfMonth()->addDays(7);
        $rows = AssetBooking::with(['asset:id,tag,name', 'user:id,name', 'project:id,name,number'])->active()
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)
            ->when($request->integer('asset'), fn ($q, $a) => $q->where('asset_id', $a))
            ->orderBy('starts_at')->get();

        return Inertia::render('assets/Bookings', [
            'month' => $month->format('Y-m'),
            'asset' => $request->integer('asset') ?: null,
            'bookings' => $rows->map(fn (AssetBooking $b) => self::booking($b) + ['can_cancel' => AssetOperations::canCancelBooking($user, $b)]),
            'assets' => self::bookable(),
            'projects' => Project::whereIn('status', ['planning', 'active'])->orderBy('name')->get(['id', 'name', 'number']),
            'people' => User::where('is_active', true)->where('is_guest', false)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeBooking(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'asset_ids' => ['required', 'array', 'min:1', 'max:30'],
            'asset_ids.*' => ['exists:assets,id'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'user_id' => ['nullable', Rule::exists('users', 'id')->where('is_guest', false)],
        ]);
        // A kit (camera + lenses + lights) is booked together: all or nothing.
        \Illuminate\Support\Facades\DB::transaction(function () use ($data, $request) {
            foreach (Asset::whereIn('id', $data['asset_ids'])->get() as $a) {
                AssetOperations::book($a, $data, $request->user());
            }
        });

        return back()->with('success', count($data['asset_ids']) > 1 ? 'حُجزت المعدات.' : 'تم الحجز.');
    }

    public function cancelBooking(Request $request, AssetBooking $booking): RedirectResponse
    {
        AssetOperations::cancelBooking($booking, $request->user());

        return back()->with('success', 'أُلغي الحجز.');
    }

    public function maintenance(Request $request): Response
    {
        $status = $request->query('status', 'scheduled');
        $rows = AssetMaintenance::with(['asset:id,tag,name,status', 'vendor:id,name'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderBy($status === 'done' ? 'done_on' : 'scheduled_on', $status === 'done' ? 'desc' : 'asc')->limit(300)->get();

        return Inertia::render('assets/Maintenance', [
            'status' => $status,
            'rows' => $rows->map(fn (AssetMaintenance $m) => self::maint($m)),
            'assets' => self::bookable(),
            'vendors' => Vendor::orderBy('name')->get(['id', 'name']),
            'currencies' => Currency::where('is_active', true)->orderByDesc('is_base')->pluck('code'),
            'types' => config('assets.maintenance_types'),
            'can' => ['manage' => $request->user()->hasPermission('assets.edit')],
        ]);
    }

    public function storeMaintenance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'asset_id' => ['required', 'exists:assets,id'],
            'type' => ['required', Rule::in(array_keys(config('assets.maintenance_types')))],
            'title' => ['required', 'string', 'max:160'],
            'vendor_id' => ['nullable', 'exists:vendors,id'],
            'scheduled_on' => ['required', 'date'],
            'currency' => ['nullable', 'exists:currencies,code'],
            'interval_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $a = Asset::findOrFail($data['asset_id']);
        unset($data['asset_id']);
        AssetOperations::schedule($a, $data + ['currency' => $data['currency'] ?? 'USD'], $request->user());

        return back()->with('success', 'جُدولت الصيانة.');
    }

    public function completeMaintenance(Request $request, AssetMaintenance $maintenance): RedirectResponse
    {
        $data = $request->validate([
            'done_on' => ['required', 'date', 'before_or_equal:today'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $next = AssetOperations::complete($maintenance, $data['done_on'], isset($data['cost']) ? (float) $data['cost'] : null, $data['notes'] ?? null, $request->user());

        return back()->with('success', 'سُجّلت الصيانة.'.($next ? " الموعد القادم {$next->scheduled_on->toDateString()}." : ''));
    }

    public function cancelMaintenance(Request $request, AssetMaintenance $maintenance): RedirectResponse
    {
        AssetOperations::cancelMaintenance($maintenance);

        return back();
    }

    public function subscriptions(Request $request): Response
    {
        $rows = Subscription::with(['vendor:id,name', 'owner:id,name', 'renewals'])->orderByRaw("case when status = 'active' then 0 else 1 end")->orderBy('renews_on')->get();

        return Inertia::render('assets/Subscriptions', [
            'rows' => $rows->map(fn (Subscription $s) => [
                ...$s->only('id', 'name', 'category', 'vendor_id', 'currency', 'cycle', 'auto_renew', 'seats', 'account', 'owner_id', 'status', 'notes'),
                'cost' => (float) $s->cost, 'monthly' => $s->monthly(), 'renews_on' => $s->renews_on->toDateString(),
                'vendor' => $s->vendor?->name, 'owner' => $s->owner?->name,
                'days' => (int) today()->diffInDays($s->renews_on, false),
                'renewals' => $s->renewals->map(fn ($r) => [
                    'id' => $r->id, 'from' => $r->period_start->toDateString(), 'to' => $r->period_end->toDateString(), 'cost' => (float) $r->cost,
                    'currency' => $r->currency, 'note' => $r->note, 'expense_id' => $r->expense_id,
                ])->values(),
            ]),
            // Recent expenses to tie a renewal to (optional).
            'expenses' => $request->user()->hasPermission('finance.view') ? \App\Models\Expense::latest('id')->limit(60)->get()
                ->map(fn ($e) => ['id' => $e->id, 'label' => trim(($e->number ?: '#'.$e->id).' · '.mb_substr((string) $e->description, 0, 40).' · '.(float) $e->amount.' '.$e->currency)]) : [],
            'costs' => AssetOperations::costs(),
            'vendors' => Vendor::orderBy('name')->get(['id', 'name']),
            'people' => User::where('is_active', true)->where('is_guest', false)->orderBy('name')->get(['id', 'name']),
            'currencies' => Currency::where('is_active', true)->orderByDesc('is_base')->pluck('code'),
            'vocab' => ['categories' => config('assets.subscription_categories'), 'cycles' => config('assets.cycles')],
            'warning_days' => (int) config('assets.renewal_warning_days'),
            'can' => ['manage' => $request->user()->hasPermission('assets.edit')],
        ]);
    }

    public function storeSubscription(Request $request): RedirectResponse
    {
        $s = Subscription::create($this->subscription($request) + ['created_by' => $request->user()->id]);
        ActivityLogger::log('assets.subscription_created', null, "إضافة الاشتراك {$s->name}");

        return back()->with('success', 'أُضيف الاشتراك.');
    }

    public function updateSubscription(Request $request, Subscription $subscription): RedirectResponse
    {
        $subscription->update($this->subscription($request));
        ActivityLogger::log('assets.subscription_updated', null, "تعديل الاشتراك {$subscription->name}");

        return back()->with('success', 'حُفظ الاشتراك.');
    }

    public function renewSubscription(Request $request, Subscription $subscription): RedirectResponse
    {
        $data = $request->validate([
            'cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'currency' => ['nullable', 'exists:currencies,code'],
            'period_end' => ['nullable', 'date'],
            'expense_id' => ['nullable', 'exists:expenses,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        AssetOperations::renew($subscription, $data, $request->user());

        return back()->with('success', "سُجّل التجديد. التجديد القادم {$subscription->renews_on->toDateString()}.");
    }

    /** Remove the latest renewal: the renewal date goes back. */
    public function destroyRenewal(Request $request, \App\Models\SubscriptionRenewal $renewal): RedirectResponse
    {
        AssetOperations::deleteRenewal($renewal);

        return back()->with('success', 'حُذف التجديد وعاد موعد التجديد السابق.');
    }

    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    public static function bookable()
    {
        return Asset::with('category:id,name')->where('status', '!=', 'disposed')->orderBy('tag')->get(['id', 'tag', 'name', 'asset_category_id', 'status'])
            ->map(fn ($a) => ['id' => $a->id, 'tag' => $a->tag, 'name' => $a->name, 'category' => $a->category?->name, 'status' => $a->status]);
    }

    /** @return array<string, mixed> */
    public static function booking(AssetBooking $b): array
    {
        return [
            'id' => $b->id, 'asset_id' => $b->asset_id, 'asset' => $b->asset ? "{$b->asset->tag} · {$b->asset->name}" : null,
            'start' => $b->starts_at->format('Y-m-d\TH:i'), 'end' => $b->ends_at->format('Y-m-d\TH:i'),
            'user' => $b->user?->name, 'project' => $b->project ? "{$b->project->number} · {$b->project->name}" : null, 'purpose' => $b->purpose,
        ];
    }

    /** @return array<string, mixed> */
    public static function maint(AssetMaintenance $m): array
    {
        return [
            ...$m->only('id', 'asset_id', 'type', 'title', 'status', 'currency', 'interval_months', 'notes'),
            'asset' => $m->asset ? "{$m->asset->tag} · {$m->asset->name}" : null, 'vendor' => $m->vendor?->name,
            'scheduled_on' => $m->scheduled_on->toDateString(), 'done_on' => $m->done_on?->toDateString(),
            'cost' => $m->cost !== null ? (float) $m->cost : null, 'overdue' => $m->isOverdue(),
        ];
    }

    /** @return array<string, mixed> */
    private function subscription(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_keys(config('assets.subscription_categories')))],
            'vendor_id' => ['nullable', 'exists:vendors,id'],
            'cost' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'currency' => ['required', 'exists:currencies,code'],
            'cycle' => ['required', Rule::in(array_keys(config('assets.cycles')))],
            'renews_on' => ['required', 'date'],
            'auto_renew' => ['boolean'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'account' => ['nullable', 'string', 'max:160'],
            'owner_id' => ['nullable', Rule::exists('users', 'id')->where('is_guest', false)],
            'status' => ['required', Rule::in(['active', 'cancelled'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
