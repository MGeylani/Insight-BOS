<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetCategory;
use App\Models\Currency;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ActivityLogger;
use App\Services\Assets\Assets;
use App\Services\Storage\Attachments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The asset register: equipment, QR labels, custody and disposal. */
class AssetController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $f = $request->only('search', 'category', 'status', 'holder');
        $status = $f['status'] ?? 'active';
        $base = Asset::query()->visibleTo($user);
        $rows = (clone $base)->with(['category', 'holder:id,name'])
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('name', 'like', "%$s%")->orWhere('tag', 'like', "%$s%")
                ->orWhere('serial', 'like', "%$s%")->orWhere('brand', 'like', "%$s%")->orWhere('model', 'like', "%$s%")))
            ->when($f['category'] ?? null, fn ($q, $c) => $q->where('asset_category_id', $c))
            ->when($f['holder'] ?? null, fn ($q, $h) => $q->where('holder_id', $h))
            ->when($status === 'active', fn ($q) => $q->where('status', '!=', 'disposed'))
            ->when(! in_array($status, ['active', 'all'], true), fn ($q) => $q->where('status', $status))
            ->orderBy('tag')->get();
        $live = (clone $base)->with('category')->where('status', '!=', 'disposed')->get();

        return Inertia::render('assets/Index', [
            'assets' => $rows->map(fn (Asset $a) => [
                ...$a->only('id', 'tag', 'name', 'brand', 'model', 'serial', 'status', 'condition', 'location', 'currency'),
                'category' => $a->category?->name, 'holder' => $a->holder?->name,
                'cost' => (float) $a->cost, 'book_usd' => $a->toUsd($a->bookValue()), 'warranty' => $a->warrantyState(),
            ]),
            'summary' => [
                'count' => $live->count(),
                'assigned' => $live->where('status', 'assigned')->count(),
                'maintenance' => $live->where('status', 'maintenance')->count(),
                'cost_usd' => round($live->sum(fn ($a) => $a->toUsd((float) $a->cost)), 2),
                'book_usd' => round($live->sum(fn ($a) => $a->toUsd($a->bookValue())), 2),
                'warranty_soon' => $live->filter(fn ($a) => $a->warrantyState() === 'soon')->count(),
            ],
            'categories' => AssetCategory::withCount('assets')->orderBy('sort')->orderBy('name')->get(),
            'people' => User::where('is_guest', false)->whereIn('id', Asset::whereNotNull('holder_id')->select('holder_id'))->orderBy('name')->get(['id', 'name']),
            'filters' => $f + ['status' => $status],
            'vocab' => self::vocab(),
            'can' => ['create' => $user->hasPermission('assets.create'), 'categories' => $user->permissionScope('assets.edit') === 'all'],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('assets/Form', $this->formProps() + ['asset' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $a = Assets::create($this->validated($request), $request->user());

        return redirect("/assets/{$a->id}")->with('success', "سُجّل الأصل {$a->tag}. اطبع ملصق الـ QR وألصقه عليه.");
    }

    public function show(Request $request, Asset $asset): Response
    {
        $user = $request->user();
        // The current holder sees the asset they hold even without assets.view (scanning its QR).
        abort_unless($asset->holder_id === $user->id || ($user->hasPermission('assets.view') && $asset->isVisibleTo($user)), 403);
        $asset->load(['category', 'vendor:id,name', 'holder:id,name', 'assignments.user:id,name', 'assignments.assigner:id,name', 'assignments.receiver:id,name']);
        $book = $asset->bookValue();
        $life = $asset->lifeMonths();
        $canAssign = $user->hasPermission('assets.assign');

        return Inertia::render('assets/Show', [
            'asset' => [
                ...$asset->only('id', 'tag', 'name', 'brand', 'model', 'serial', 'status', 'condition', 'location', 'currency', 'warranty_provider',
                    'disposal_method', 'disposal_note', 'notes', 'holder_id'),
                'category' => $asset->category?->name, 'vendor' => $asset->vendor?->name, 'holder' => $asset->holder?->name,
                'purchase_date' => $asset->purchase_date?->toDateString(), 'warranty_expires_at' => $asset->warranty_expires_at?->toDateString(),
                'disposed_at' => $asset->disposed_at?->toDateString(), 'disposal_value' => $asset->disposal_value !== null ? (float) $asset->disposal_value : null,
                'cost' => (float) $asset->cost, 'cost_usd' => $asset->toUsd((float) $asset->cost),
                'book' => $book, 'book_usd' => $asset->toUsd($book), 'life_months' => $life,
                'monthly' => $life && $asset->purchase_date ? round(((float) $asset->cost * (1 - (float) ($asset->category?->salvage_percent ?? 0) / 100)) / $life, 2) : null,
                'warranty' => $asset->warrantyState(),
                'history' => $asset->assignments->map(fn (AssetAssignment $h) => [
                    'id' => $h->id, 'user' => $h->user?->name, 'assigned_at' => $h->assigned_at->toIso8601String(), 'assigned_by' => $h->assigner?->name,
                    'condition_out' => $h->condition_out, 'note_out' => $h->note_out, 'returned_at' => $h->returned_at?->toIso8601String(),
                    'received_by' => $h->receiver?->name, 'condition_in' => $h->condition_in, 'note_in' => $h->note_in,
                ]),
            ],
            'bookings' => $asset->bookings()->with(['user:id,name', 'project:id,name,number'])->active()->where('ends_at', '>=', now())->orderBy('starts_at')->limit(20)->get()
                ->map(fn ($b) => AssetOpsController::booking($b) + ['can_cancel' => \App\Services\Assets\AssetOperations::canCancelBooking($user, $b)]),
            'maintenance' => $asset->maintenances()->with('vendor:id,name')->orderByRaw("case when status = 'scheduled' then 0 else 1 end")->latest('scheduled_on')->limit(30)->get()
                ->map(fn ($m) => AssetOpsController::maint($m)),
            'files' => $user->hasPermission('assets.view') ? Attachments::payload($asset, $user) : null,
            'people' => $canAssign ? User::where('is_active', true)->where('is_guest', false)->orderBy('name')->get(['id', 'name']) : [],
            'vocab' => self::vocab(),
            'can' => [
                'edit' => $user->hasPermission('assets.edit') && $asset->isVisibleTo($user, 'assets.edit'),
                'assign' => $canAssign && $asset->status !== 'disposed',
                'dispose' => $user->hasPermission('assets.delete'),
            ],
        ]);
    }

    /** QR labels lead here: /assets/tag/AST-0001. */
    public function byTag(Request $request, string $tag): RedirectResponse
    {
        $a = Asset::where('tag', strtoupper(trim($tag)))->firstOrFail();

        return redirect("/assets/{$a->id}");
    }

    public function edit(Request $request, Asset $asset): Response
    {
        $this->authorizeRecord($asset, 'assets.edit');

        return Inertia::render('assets/Form', $this->formProps() + ['asset' => [
            ...$asset->only('id', 'tag', 'name', 'asset_category_id', 'brand', 'model', 'serial', 'currency', 'useful_life_months', 'vendor_id',
                'condition', 'location', 'warranty_provider', 'notes'),
            'cost' => (float) $asset->cost,
            'purchase_date' => $asset->purchase_date?->toDateString(), 'warranty_expires_at' => $asset->warranty_expires_at?->toDateString(),
        ]]);
    }

    public function update(Request $request, Asset $asset): RedirectResponse
    {
        $this->authorizeRecord($asset, 'assets.edit');
        Assets::update($asset, $this->validated($request));

        return redirect("/assets/{$asset->id}")->with('success', 'حُفظ الأصل.');
    }

    public function assign(Request $request, Asset $asset): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'condition' => ['required', Rule::in(array_keys(config('assets.conditions')))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        Assets::assign($asset, User::findOrFail($data['user_id']), $data['condition'], $data['note'] ?? null, $request->user());

        return back()->with('success', 'سُلّمت العهدة.');
    }

    public function receive(Request $request, Asset $asset): RedirectResponse
    {
        $data = $request->validate([
            'condition' => ['required', Rule::in(array_keys(config('assets.conditions')))],
            'note' => ['nullable', 'string', 'max:1000'],
            'maintenance' => ['boolean'],
        ]);
        Assets::receive($asset, $data['condition'], $data['note'] ?? null, $request->user(), (bool) ($data['maintenance'] ?? false));

        return back()->with('success', 'استُلمت العهدة.');
    }

    public function maintenance(Request $request, Asset $asset): RedirectResponse
    {
        $this->authorizeRecord($asset, 'assets.edit');
        Assets::setMaintenance($asset, $request->boolean('on'));

        return back();
    }

    public function dispose(Request $request, Asset $asset): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(array_keys(config('assets.disposal_methods')))],
            'value' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        Assets::dispose($asset, $data['date'], $data['method'], isset($data['value']) ? (float) $data['value'] : null, $data['note'] ?? null, $request->user());

        return back()->with('success', 'استُبعد الأصل. يبقى في السجل.');
    }

    public function undispose(Request $request, Asset $asset): RedirectResponse
    {
        Assets::undispose($asset);

        return back()->with('success', 'أُعيد الأصل إلى السجل.');
    }

    public function labels(Request $request): Response
    {
        $ids = array_map('intval', (array) $request->query('ids', []));

        return Inertia::render('assets/Labels', [
            'assets' => Asset::query()->visibleTo($request->user())->whereIn('id', $ids)->orderBy('tag')->get(['id', 'tag', 'name', 'serial']),
        ]);
    }

    public function scan(): Response
    {
        return Inertia::render('assets/Scan');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $this->guardCategories($request);
        AssetCategory::create($this->category($request) + ['sort' => (int) AssetCategory::max('sort') + 1]);

        return back()->with('success', 'أُضيفت الفئة.');
    }

    public function updateCategory(Request $request, AssetCategory $category): RedirectResponse
    {
        $this->guardCategories($request);
        $category->update($this->category($request));
        ActivityLogger::log('assets.category_updated', null, "تعديل فئة الأصول {$category->name}");

        return back()->with('success', 'حُفظت الفئة.');
    }

    public function destroyCategory(Request $request, AssetCategory $category): RedirectResponse
    {
        $this->guardCategories($request);
        if ($category->assets()->withTrashed()->exists()) {
            return back()->with('error', 'في الفئة أصول. انقلها إلى فئة أخرى أولاً.');
        }
        $category->delete();

        return back()->with('success', 'حُذفت الفئة.');
    }

    private function guardCategories(Request $request): void
    {
        abort_unless($request->user()->permissionScope('assets.edit') === 'all', 403);
    }

    /** @return array<string, mixed> */
    public static function vocab(): array
    {
        return ['statuses' => config('assets.statuses'), 'conditions' => config('assets.conditions'), 'disposal' => config('assets.disposal_methods')];
    }

    /** @return array<string, mixed> */
    private function formProps(): array
    {
        return [
            'categories' => AssetCategory::orderBy('sort')->orderBy('name')->get(['id', 'name', 'useful_life_months']),
            'vendors' => Vendor::orderBy('name')->get(['id', 'name']),
            'currencies' => Currency::where('is_active', true)->orderByDesc('is_base')->pluck('code'),
            'vocab' => self::vocab(),
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'asset_category_id' => ['nullable', 'exists:asset_categories,id'],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial' => ['nullable', 'string', 'max:120'],
            'purchase_date' => ['nullable', 'date', 'before_or_equal:today'],
            'cost' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'currency' => ['required', 'exists:currencies,code'],
            'useful_life_months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'vendor_id' => ['nullable', 'exists:vendors,id'],
            'condition' => ['required', Rule::in(array_keys(config('assets.conditions')))],
            'location' => ['nullable', 'string', 'max:120'],
            'warranty_provider' => ['nullable', 'string', 'max:120'],
            'warranty_expires_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /** @return array<string, mixed> */
    private function category(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'useful_life_months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'salvage_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]) + ['salvage_percent' => 0];
    }
}
