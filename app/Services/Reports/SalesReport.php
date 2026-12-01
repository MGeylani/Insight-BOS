<?php

namespace App\Services\Reports;

use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Sales and the funnel: leads in and converted, opportunities won and lost, quotes sent and accepted,
 * the open pipeline by stage, sources, salespeople and lost reasons. Amounts in USD. Records the person may see (crm.view).
 */
class SalesReport extends Report
{
    public function key(): string
    {
        return 'sales';
    }

    public function label(): string
    {
        return 'المبيعات والقمع';
    }

    public function group(): string
    {
        return 'sales';
    }

    public function description(): string
    {
        return 'المحتملون الجدد والمحوَّلون، الفرص المكسوبة والخاسرة ونسبة الفوز، العروض، الصفقات المفتوحة حسب المرحلة، المصادر، ومسؤولو المبيعات.';
    }

    public function allowed(User $u): bool
    {
        return $u->hasPermission('crm.view');
    }

    public function filters(User $u): array
    {
        return [
            ['type' => 'period', 'default' => 'quarter'],
            ['type' => 'select', 'key' => 'owner', 'label' => 'المسؤول', 'options' => self::peopleOptions(), 'all' => 'كل المسؤولين'],
        ];
    }

    public function build(array $p, User $u): array
    {
        $from = $p['from'].' 00:00:00';
        $to = $p['to'].' 23:59:59';
        $owner = fn ($q) => $q->when($p['owner'], fn ($q, $v) => $q->where('owner_id', $v));

        $leads = Lead::visibleTo($u)->tap($owner)->whereNull('merged_into_id')
            ->where(fn ($q) => $q->whereBetween('created_at', [$from, $to])->orWhereBetween('converted_at', [$from, $to]))
            ->get(['id', 'source', 'owner_id', 'created_at', 'converted_at']);
        $newLeads = $leads->filter(fn ($l) => $l->created_at->between($from, $to));
        $converted = $leads->filter(fn ($l) => $l->converted_at?->between($from, $to));

        $closed = Opportunity::visibleTo($u)->tap($owner)->whereIn('stage', Opportunity::CLOSED)->whereBetween('closed_at', [$from, $to])->get();
        $won = $closed->where('stage', 'won');
        $lost = $closed->where('stage', 'lost');
        $createdOpps = Opportunity::visibleTo($u)->tap($owner)->whereBetween('created_at', [$from, $to])->count();
        $open = Opportunity::visibleTo($u)->tap($owner)->open()->get();
        $quotes = Quote::visibleTo($u)->tap($owner)->with('items')->whereNotNull('sent_at')->whereBetween('sent_at', [$from, $to])->get();
        $accepted = $quotes->where('status', 'accepted');

        $usd = fn (Collection $c) => round($c->sum(fn ($o) => $o->amountInBase() ?? 0), 2);
        $winRate = self::pct($won->count(), $closed->count());
        $cycle = $won->isNotEmpty() ? round($won->avg(fn ($o) => $o->created_at->diffInDays($o->closed_at)), 1) : null;

        // Open pipeline by stage.
        $stages = collect(config('crm.opportunity_stages'))->except(Opportunity::CLOSED)->map(fn ($s, $k) => [
            'label' => $s['label'], 'probability' => $s['probability'],
            'count' => $open->where('stage', $k)->count(),
            'value' => $usd($open->where('stage', $k)),
            'weighted' => round($open->where('stage', $k)->sum(fn ($o) => $o->weightedInBase() ?? 0), 2),
        ])->values()->all();

        // Lead sources: new leads in the period and how many of them have converted since.
        $sources = config('crm.lead_sources');
        $bySource = $newLeads->groupBy(fn ($l) => $l->source ?: '')->map(fn ($g, $k) => [
            'label' => $sources[$k] ?? 'غير محدد',
            'leads' => $g->count(),
            'converted' => $g->whereNotNull('converted_at')->count(),
            'rate' => self::pct($g->whereNotNull('converted_at')->count(), $g->count()),
        ])->sortByDesc('leads')->values()->all();

        // Salespeople.
        $ownerIds = $newLeads->pluck('owner_id')->merge($closed->pluck('owner_id'))->merge($open->pluck('owner_id'))->merge($quotes->pluck('owner_id'))->unique();
        $names = User::whereIn('id', $ownerIds->filter())->pluck('name', 'id');
        $byOwner = $ownerIds->map(fn ($id) => [
            'label' => $id ? ($names[$id] ?? '—') : 'بلا مسؤول',
            'leads' => $newLeads->where('owner_id', $id)->count(),
            'converted' => $converted->where('owner_id', $id)->count(),
            'won' => $won->where('owner_id', $id)->count(),
            'won_value' => $usd($won->where('owner_id', $id)),
            'lost' => $lost->where('owner_id', $id)->count(),
            'win_rate' => self::pct($won->where('owner_id', $id)->count(), $closed->where('owner_id', $id)->count()),
            'pipeline' => $usd($open->where('owner_id', $id)),
        ])->sortByDesc('won_value')->values()->all();

        $reasons = config('crm.lost_reasons');
        $byReason = $lost->groupBy(fn ($o) => $o->lost_reason ?: '')->map(fn ($g, $k) => [
            'label' => $reasons[$k] ?? 'غير محدد', 'count' => $g->count(), 'value' => $usd($g),
        ])->sortByDesc('count')->values()->all();

        $quoteValue = round($quotes->sum(fn ($q) => $q->totalInBase() ?? 0), 2);
        $acceptedValue = round($accepted->sum(fn ($q) => $q->totalInBase() ?? 0), 2);

        return [
            'summary' => [
                self::stat('محتملون جدد', $newLeads->count()),
                self::stat('حُوِّلوا لعملاء', $converted->count(), 'int', 'good', 'في الفترة'),
                self::stat('صفقات مكسوبة', $usd($won), 'money', 'good', $won->count().' فرصة'),
                self::stat('نسبة الفوز', $winRate, 'percent', null, 'المكسوبة ÷ المغلقة'),
                self::stat('الصفقات المفتوحة', $usd($open), 'money', null, $open->count().' فرصة · المرجَّح '.number_format(collect($stages)->sum('weighted'), 0)),
                self::stat('عروض أُرسلت', $quoteValue, 'money', null, $quotes->count().' عرض · قُبل '.$accepted->count()),
            ],
            'sections' => [
                self::section('totals', 'نتائج الفترة', [
                    self::col('label', 'البند'), self::col('count', 'العدد', 'int'), self::col('value', 'القيمة', 'money'),
                ], [
                    ['label' => 'محتملون جدد', 'count' => $newLeads->count(), 'value' => null],
                    ['label' => 'محتملون حُوِّلوا لعملاء', 'count' => $converted->count(), 'value' => null],
                    ['label' => 'فرص جديدة', 'count' => $createdOpps, 'value' => null],
                    ['label' => 'فرص مكسوبة', 'count' => $won->count(), 'value' => $usd($won)],
                    ['label' => 'فرص خاسرة', 'count' => $lost->count(), 'value' => $usd($lost)],
                    ['label' => 'عروض أسعار أُرسلت', 'count' => $quotes->count(), 'value' => $quoteValue],
                    ['label' => 'عروض أسعار قُبلت', 'count' => $accepted->count(), 'value' => $acceptedValue],
                    ['label' => 'متوسط أيام الفوز (من إنشاء الفرصة)', 'count' => $cycle, 'value' => null],
                ]),
                self::section('pipeline', 'الصفقات المفتوحة حسب المرحلة (الآن)', [
                    self::col('label', 'المرحلة'), self::col('probability', 'الاحتمال', 'percent'), self::col('count', 'الفرص', 'int'),
                    self::col('value', 'القيمة', 'money'), self::col('weighted', 'المرجَّح', 'money'),
                ], $stages, self::sum($stages, ['count', 'value', 'weighted'], ['label' => 'المجموع'])),
                self::section('sources', 'مصادر المحتملين الجدد', [
                    self::col('label', 'المصدر'), self::col('leads', 'محتملون', 'int'), self::col('converted', 'تحوّلوا', 'int'), self::col('rate', 'نسبة التحويل', 'percent'),
                ], $bySource, ['label' => 'المجموع', 'leads' => $newLeads->count(), 'converted' => $newLeads->whereNotNull('converted_at')->count(), 'rate' => self::pct($newLeads->whereNotNull('converted_at')->count(), $newLeads->count())]),
                self::section('owners', 'حسب المسؤول', [
                    self::col('label', 'المسؤول'), self::col('leads', 'محتملون جدد', 'int'), self::col('converted', 'تحويلات', 'int'),
                    self::col('won', 'مكسوبة', 'int'), self::col('won_value', 'قيمة المكسوبة', 'money'), self::col('lost', 'خاسرة', 'int'),
                    self::col('win_rate', 'نسبة الفوز', 'percent'), self::col('pipeline', 'مفتوحة الآن', 'money'),
                ], $byOwner),
                self::section('lost', 'أسباب الخسارة', [
                    self::col('label', 'السبب'), self::col('count', 'الفرص', 'int'), self::col('value', 'القيمة', 'money'),
                ], $byReason),
            ],
            'notes' => ['المبالغ بالدولار بسعر صرف اليوم للفرص، وبسعر يوم الإصدار للعروض. «الصفقات المفتوحة» حالة اليوم لا الفترة. مصادر المحتملين تُحسب لمن دخل في الفترة، و«تحوّلوا» منهم حتى اليوم.'],
        ];
    }
}
