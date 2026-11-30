<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\Mail\ClientMail;
use App\Services\Sales\QuotePdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * «أوقفوها من هنا» in automatic client emails (signed link, no login). GET only shows a confirm button,
 * so mail scanners that open links do not stop anything; the POST (the button, or the provider's one-click) does.
 * Emails the team sends by hand (an invoice, a quote) are not affected; the team can turn reminders back on from the client.
 */
class MailUnsubscribeController extends Controller
{
    public function show(Request $request, Client $client): Response
    {
        return $this->page($client, $client->mail_opt_out ? 'done' : 'ask', $request->fullUrl());
    }

    public function store(Request $request, Client $client): Response
    {
        ClientMail::optOut($client, true, 'link');

        return $this->page($client, 'done', $request->fullUrl());
    }

    private function page(Client $client, string $state, string $url): Response
    {
        return response(view('mail.unsubscribe', ['client' => $client->name, 'state' => $state, 'url' => $url, 'company' => QuotePdf::company()['name'] ?: 'Insight Media'])->render(), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'no-store',
        ]);
    }
}
