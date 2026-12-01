<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\Pdf\PdfRenderer;
use App\Services\Sales\QuotePdf;
use App\Support\Xlsx;

/**
 * The reports module: the catalog, running a report for a person, and its Excel and PDF copies.
 * Opening the module needs reports.view; each report also needs its own module's permission (Report::allowed).
 * Finance reports and the payroll cost report keep their own pages and are linked from the catalog.
 */
class Reports
{
    /** @var list<class-string<Report>> */
    public const CLASSES = [
        TasksReport::class, TimeReport::class, UtilizationReport::class, ProjectsReport::class,
        SalesReport::class, AttendanceReport::class, PayrollReport::class, AssetsReport::class,
    ];

    /** @return array<string, Report> */
    public static function all(): array
    {
        $out = [];
        foreach (self::CLASSES as $c) {
            $r = new $c;
            $out[$r->key()] = $r;
        }

        return $out;
    }

    public static function find(string $key): ?Report
    {
        return self::all()[$key] ?? null;
    }

    public static function canOpen(User $u): bool
    {
        return ! $u->is_guest && $u->hasPermission('reports.view');
    }

    /** The catalog for this person, by group, with the reports kept elsewhere. @return list<array<string, mixed>> */
    public static function catalog(User $u): array
    {
        $items = [];
        foreach (self::all() as $r) {
            if ($r->allowed($u)) {
                $items[$r->group()][] = ['key' => $r->key(), 'label' => $r->label(), 'description' => $r->description(), 'href' => "/reports/{$r->key()}"];
            }
        }
        if ($u->permissionScope('finance.view') === 'all') {
            $items['finance'] = [
                ['key' => 'pnl', 'label' => 'الأرباح والخسائر', 'description' => 'الإيرادات والتكاليف المباشرة والمصاريف العامة شهراً بشهر.', 'href' => '/finance/reports?type=pnl'],
                ['key' => 'cashflow', 'label' => 'التدفق النقدي', 'description' => 'الداخل والخارج من الحسابات ورصيد أول الفترة وآخرها.', 'href' => '/finance/reports?type=cashflow'],
                ...($u->seesCosts() ? [['key' => 'profit', 'label' => 'الربحية', 'description' => 'ربح كل مشروع وعميل وخدمة وموظف.', 'href' => '/finance/reports?type=profit']] : []),
                ['key' => 'receivables', 'label' => 'الذمم وأعمار المستحقات', 'description' => 'المستحق على كل عميل وأعماره.', 'href' => '/finance/receivables'],
            ];
        }
        if ($u->hasPermission('payroll.view')) {
            $items['team'][] = ['key' => 'payroll_cost', 'label' => 'تكلفة الرواتب حسب المشروع', 'description' => 'ما كلّفته الرواتب لكل قسم ومشروع بنسبة الساعات المسجّلة.', 'href' => '/hr/payroll/report'];
        }
        $groups = Report::GROUPS + ['finance' => 'المالية'];

        return collect($groups)->filter(fn ($l, $k) => ! empty($items[$k]))->map(fn ($l, $k) => ['key' => $k, 'label' => $l, 'items' => $items[$k]])->values()->all();
    }

    /**
     * Run a report for a person with request input.
     *
     * @param  array<string, mixed>  $input
     * @return array{params: array<string, mixed>, filters: list<array<string, mixed>>, result: array<string, mixed>, describe: list<string>}
     */
    public static function run(Report $r, array $input, User $u): array
    {
        $filters = $r->filters($u);
        $params = $r->params($input, $u, $filters);
        $result = $r->build($params, $u) + ['summary' => [], 'sections' => [], 'notes' => [], 'links' => []];

        return ['params' => $params, 'filters' => $filters, 'result' => $result, 'describe' => $r->describe($params, $filters)];
    }

    /** File name without extension: «تقرير-المهام-والإنجاز-2026-12-01». */
    public static function filename(Report $r, array $params): string
    {
        $period = isset($params['from']) ? "{$params['from']}_{$params['to']}" : today()->toDateString();

        return 'تقرير-'.str_replace(' ', '-', $r->label()).'-'.$period;
    }

    // ---------------------------------------------------------------- Excel

    /** @param array{params: array, filters: array, result: array, describe: list<string>} $run */
    public static function xlsx(Report $r, array $run): string
    {
        $x = new Xlsx;
        $res = $run['result'];
        $head = ['bold' => true, 'fill' => '00027C', 'color' => 'FFFFFF', 'border' => true, 'align' => 'center', 'wrap' => true];
        $title = ['bold' => true, 'size' => 14, 'color' => '00027C'];
        $muted = ['color' => '64748B'];

        // First sheet: the title, filters and summary.
        $s = $x->sheet('الملخص');
        $s->widths([34, 22, 40]);
        $s->row([['v' => $r->label().' — Insight Media', 's' => $title]], [], 24);
        foreach ($run['describe'] as $d) {
            $s->row([$d], $muted);
        }
        $s->row(['أُعدّ في '.now()->format('Y-m-d H:i')], $muted);
        $s->row([]);
        $s->row(['المؤشر', 'القيمة', 'ملاحظة'], $head, 20);
        foreach ($res['summary'] as $st) {
            $s->row([$st['label'], self::cell($st['value'], $st['format'] ?? 'int'), $st['hint'] ?? null], ['border' => true]);
        }
        foreach ($res['notes'] as $n) {
            $s->row([]);
            $s->row([$n], $muted + ['wrap' => true]);
        }

        // One sheet per section.
        foreach ($res['sections'] as $sec) {
            if (! $sec['columns']) {
                continue;
            }
            $s = $x->sheet($sec['title']);
            $s->widths(array_map(fn ($c) => ($c['format'] ?? 'text') === 'text' ? ($c['key'] === 'label' ? 34 : 22) : 14, $sec['columns']));
            $s->row([['v' => $sec['title'], 's' => $title]], [], 22);
            $s->row([implode(' · ', $run['describe'])], $muted);
            $s->row(array_map(fn ($c) => $c['label'], $sec['columns']), $head, 30)->freeze(3, 1);
            foreach ($sec['rows'] as $row) {
                $s->row(array_map(fn ($c) => self::styledCell($row[$c['key']] ?? null, $c['format'] ?? 'text'), $sec['columns']));
            }
            if (! empty($sec['totals'])) {
                $s->row(array_map(fn ($c) => self::styledCell($sec['totals'][$c['key']] ?? null, $c['format'] ?? 'text', ['bold' => true, 'fill' => 'F1F5F9']), $sec['columns']));
            }
            if (! empty($sec['note'])) {
                $s->row([$sec['note']], $muted);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'rpt');
        $x->save($path);

        return $path;
    }

    private static function cell(mixed $v, string $format): mixed
    {
        if ($v === null || $v === '') {
            return null;
        }

        return match ($format) {
            'percent' => round((float) $v / 100, 4),
            'int', 'money', 'hours', 'days' => is_numeric($v) ? (float) $v : $v,
            default => (string) $v,
        };
    }

    /** @return array{v: mixed, s: array<string, mixed>} */
    private static function styledCell(mixed $v, string $format, array $extra = []): array
    {
        $num = match ($format) {
            'money' => '#,##0.00',
            'percent' => '0.0%',
            'hours', 'days' => '#,##0.0',
            'int' => '#,##0',
            default => null,
        };

        return ['v' => self::cell($v, $format), 's' => array_filter(['border' => true, 'num' => $num] + $extra)];
    }

    // ---------------------------------------------------------------- PDF

    /** @param array{params: array, filters: array, result: array, describe: list<string>} $run */
    public static function pdf(Report $r, array $run, ?string $subtitle = null): string
    {
        $co = QuotePdf::company();
        $wide = collect($run['result']['sections'])->contains(fn ($s) => count($s['columns']) > 7);
        $html = view('pdf.report', ['d' => [
            'logo' => resource_path('pdf/logo.png'),
            'title' => $r->label(),
            'subtitle' => $subtitle,
            'describe' => $run['describe'],
            'result' => $run['result'],
            'generated' => now()->format('Y-m-d H:i'),
        ]])->render();

        return (new PdfRenderer)->render($html, [
            'title' => $r->label(),
            'author' => $co['name'],
            'landscape' => $wide,
            'footer' => PdfRenderer::footer(implode(' · ', array_filter([$co['name'], $co['website'], $co['email'], $co['phone']]))),
        ]);
    }

    /** A value as text for the PDF (and plain text uses). */
    public static function text(mixed $v, string $format): string
    {
        if ($v === null || $v === '') {
            return '—';
        }

        return match ($format) {
            'money' => number_format((float) $v, 2),
            'percent' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%',
            'hours', 'days' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.'),
            'int' => is_numeric($v) ? number_format((float) $v, fmod((float) $v, 1) ? 1 : 0) : (string) $v,
            default => (string) $v,
        };
    }
}
