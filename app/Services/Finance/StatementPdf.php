<?php

namespace App\Services\Finance;

use App\Models\Client;
use App\Services\Pdf\PdfRenderer;
use App\Services\Sales\QuotePdf;
use App\Services\Signatures\DocumentSigner;

/** The client's account statement as a branded PDF (to email it; the page and Excel export stay as they were). */
class StatementPdf
{
    public static function filename(Client $client, string $to): string
    {
        return 'كشف-حساب-'.preg_replace('/[\\\\\/:*?"<>|]+/u', '-', $client->name)."-$to.pdf";
    }

    public static function render(Client $client, string $from, string $to): string
    {
        $co = QuotePdf::company();
        $sig = DocumentSigner::sign($client, ['from' => $from, 'to' => $to]);
        $html = view('pdf.statement', ['d' => [
            'seal' => DocumentSigner::seal($sig),
            'logo' => resource_path('pdf/logo.png'),
            'client' => $client->name,
            'from' => $from,
            'to' => $to,
            'statement' => Receivables::statement($client, $from, $to),
            'generated' => now()->format('Y-m-d H:i'),
        ]])->render();

        return (new PdfRenderer)->render($html, [
            'title' => "كشف حساب {$client->name}",
            'author' => $co['name'],
            'footer' => PdfRenderer::footer(implode(' · ', array_filter([$co['name'], $co['website'], $co['email'], $co['phone']])), $sig->formattedCode()),
        ]);
    }
}
