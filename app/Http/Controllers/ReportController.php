<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use App\Services\Reports\Report;
use App\Services\Reports\Reports;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The reports module: the catalog, one report on screen, and its Excel / PDF copies (reports.export). */
class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('reports/Index', ['groups' => Reports::catalog($request->user())]);
    }

    public function show(Request $request, string $key): Response
    {
        $r = $this->report($request, $key);
        $run = Reports::run($r, $request->query(), $request->user());

        return Inertia::render('reports/Show', [
            'report' => ['key' => $r->key(), 'label' => $r->label(), 'description' => $r->description()],
            'filters' => $run['filters'],
            'params' => $run['params'],
            'result' => $run['result'],
            'canExport' => $request->user()->hasPermission('reports.export'),
        ]);
    }

    public function xlsx(Request $request, string $key): BinaryFileResponse
    {
        [$r, $run] = $this->export($request, $key, 'Excel');

        return response()->download(Reports::xlsx($r, $run), Reports::filename($r, $run['params']).'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function pdf(Request $request, string $key): \Illuminate\Http\Response
    {
        [$r, $run] = $this->export($request, $key, 'PDF');

        return response(Reports::pdf($r, $run), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename*=UTF-8\'\''.rawurlencode(Reports::filename($r, $run['params']).'.pdf'),
        ]);
    }

    /** @return array{0: Report, 1: array<string, mixed>} */
    private function export(Request $request, string $key, string $kind): array
    {
        abort_unless($request->user()->hasPermission('reports.export'), 403);
        $r = $this->report($request, $key);
        $run = Reports::run($r, $request->query(), $request->user());
        ActivityLogger::log('reports.exported', null, "تصدير تقرير «{$r->label()}» ({$kind}) — ".implode('، ', $run['describe']));

        return [$r, $run];
    }

    private function report(Request $request, string $key): Report
    {
        $r = Reports::find($key);
        abort_unless($r, 404);
        abort_unless($r->allowed($request->user()), 403, 'هذا التقرير يحتاج صلاحية الموديول الذي يعرضه.');

        return $r;
    }
}
