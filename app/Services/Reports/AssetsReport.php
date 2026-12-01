<?php

namespace App\Services\Reports;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetMaintenance;
use App\Models\User;
use App\Services\ExchangeRates;

/**
 * The asset register: what the agency owns, what it cost and what it is worth today (straight-line, as on the asset
 * page), who holds it, warranties ending, and maintenance spent in the period. Amounts in USD at the purchase-day rate.
 */
class AssetsReport extends Report
{
    public const SCOPES = ['active' => 'غير المستبعدة', 'disposed' => 'المستبعدة', 'all' => 'الكل'];

    public function key(): string
    {
        return 'assets';
    }

    public function label(): string
    {
        return 'الأصول';
    }

    public function group(): string
    {
        return 'assets';
    }

    public function description(): string
    {
        return 'سجل الأصول بالتكلفة والقيمة الدفترية، حسب الفئة وحامل العهدة، الضمانات القريبة من الانتهاء، وتكلفة الصيانة في الفترة.';
    }

    public function allowed(User $u): bool
    {
        return $u->hasPermission('assets.view');
    }

    public function filters(User $u): array
    {
        return [
            ['type' => 'period', 'default' => 'year'],
            ['type' => 'select', 'key' => 'status', 'label' => 'الأصول', 'options' => self::SCOPES, 'default' => 'active', 'always' => true],
            ['type' => 'select', 'key' => 'category', 'label' => 'الفئة', 'options' => AssetCategory::orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all(), 'all' => 'كل الفئات'],
        ];
    }

    public function build(array $p, User $u): array
    {
        $assets = Asset::visibleTo($u)->with(['category', 'holder:id,name'])
            ->when($p['status'] === 'active', fn ($q) => $q->where('status', '!=', 'disposed'))
            ->when($p['status'] === 'disposed', fn ($q) => $q->where('status', 'disposed'))
            ->when($p['category'], fn ($q, $v) => $q->where('asset_category_id', $v))
            ->orderBy('tag')->get();
        $statuses = config('assets.statuses');
        $soon = today()->addDays((int) config('assets.warranty_warning_days', 30));

        $rows = $assets->map(fn (Asset $a) => [
            'label' => $a->name, 'url' => "/assets/{$a->id}", 'tag' => $a->tag,
            'category' => $a->category?->name ?? '—',
            'status' => $statuses[$a->status] ?? $a->status,
            'tone' => ['assigned' => 'good', 'maintenance' => 'warn', 'disposed' => 'bad'][$a->status] ?? null,
            'holder' => $a->holder?->name,
            'purchase' => $a->purchase_date?->toDateString(),
            'cost' => $a->toUsd((float) $a->cost),
            'book' => $a->toUsd($a->bookValue()),
            'warranty' => $a->warranty_expires_at?->toDateString(),
        ]);

        $group = fn (string $by, string $empty) => $rows->groupBy(fn ($r) => $r[$by] ?? $empty)->map(fn ($g, $k) => [
            'label' => $k ?: $empty, 'count' => $g->count(), 'cost' => round($g->sum('cost'), 2), 'book' => round($g->sum('book'), 2),
        ])->sortByDesc('book')->values()->all();
        $byCategory = $group('category', '—');
        $byHolder = $rows->whereNotNull('holder')->groupBy('holder')->map(fn ($g, $k) => [
            'label' => $k, 'count' => $g->count(), 'cost' => round($g->sum('cost'), 2), 'book' => round($g->sum('book'), 2),
        ])->sortBy('label')->values()->all();

        $maint = AssetMaintenance::with('asset:id,name,tag')->whereIn('asset_id', Asset::visibleTo($u)->select('id'))
            ->where('status', 'done')->whereBetween('done_on', [$p['from'], $p['to']])->get();
        $maintUsd = fn (AssetMaintenance $m) => $m->cost === null ? 0.0 : (float) (ExchangeRates::toBase((float) $m->cost, $m->currency ?: 'USD', $m->done_on) ?? 0);
        $maintRows = $maint->sortBy('done_on')->map(fn ($m) => [
            'label' => $m->title, 'asset' => $m->asset ? "{$m->asset->tag} · {$m->asset->name}" : '—',
            'type' => config('assets.maintenance_types')[$m->type] ?? $m->type,
            'date' => $m->done_on?->toDateString(), 'cost' => round($maintUsd($m), 2),
        ])->values()->all();

        $warranty = $rows->filter(fn ($r) => $r['warranty'] && $r['warranty'] <= $soon->toDateString() && $r['warranty'] >= today()->toDateString() && $r['status'] !== $statuses['disposed']);
        $bought = $assets->filter(fn ($a) => $a->purchase_date && $a->purchase_date->between($p['from'], $p['to']));

        $three = [self::col('label', ''), self::col('count', 'العدد', 'int'), self::col('cost', 'التكلفة', 'money'), self::col('book', 'القيمة الدفترية', 'money')];
        $withFirst = fn (string $l) => [self::col('label', $l), ...array_slice($three, 1)];

        return [
            'summary' => [
                self::stat('الأصول', $assets->count()),
                self::stat('التكلفة', round($rows->sum('cost'), 2), 'money'),
                self::stat('القيمة الدفترية اليوم', round($rows->sum('book'), 2), 'money'),
                self::stat('في عهدة', $assets->where('status', 'assigned')->count()),
                self::stat('ضمان ينتهي قريباً', $warranty->count(), 'int', $warranty->count() ? 'bad' : null, 'خلال '.config('assets.warranty_warning_days', 30).' يوماً'),
                self::stat('صيانة في الفترة', round($maint->sum($maintUsd), 2), 'money', null, $maint->count().' عملية · شراء '.$bought->count().' أصل'),
            ],
            'sections' => [
                self::section('categories', 'حسب الفئة', $withFirst('الفئة'), $byCategory, self::sum($byCategory, ['count', 'cost', 'book'], ['label' => 'المجموع'])),
                self::section('holders', 'العهد حسب الموظف', $withFirst('الموظف'), $byHolder),
                self::section('register', 'سجل الأصول', [
                    self::col('tag', 'الرمز'), self::col('label', 'الأصل', 'text', 'url'), self::col('category', 'الفئة'),
                    self::col('status', 'الحالة', 'badge'), self::col('holder', 'العهدة'), self::col('purchase', 'الشراء', 'date'),
                    self::col('cost', 'التكلفة', 'money'), self::col('book', 'القيمة الدفترية', 'money'), self::col('warranty', 'نهاية الضمان', 'date'),
                ], $rows->values()->all(), ['label' => 'المجموع', 'cost' => round($rows->sum('cost'), 2), 'book' => round($rows->sum('book'), 2)]),
                self::section('maintenance', 'الصيانة المنجزة في الفترة', [
                    self::col('label', 'العملية'), self::col('asset', 'الأصل'), self::col('type', 'النوع'), self::col('date', 'التاريخ', 'date'), self::col('cost', 'التكلفة', 'money'),
                ], $maintRows, ['label' => 'المجموع', 'cost' => round($maint->sum($maintUsd), 2)]),
            ],
            'notes' => ['القيمة الدفترية بالقسط الثابت على العمر الإنتاجي (من الأصل أو فئته) حتى قيمة الخردة، كما في صفحة الأصل. المبالغ بالدولار بسعر يوم الشراء، والصيانة بسعر يوم إنجازها. الفترة تخص الصيانة والمشتريات فقط.'],
        ];
    }
}
