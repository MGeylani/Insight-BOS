<?php

namespace App\Http\Middleware;

use App\Services\Ops\Performance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Times every request; slow ones are kept for «حالة النظام» (App\Services\Ops\Performance). */
class MeasureRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        Performance::begin();
        $start = defined('LARAVEL_START') && ! app()->runningUnitTests() ? LARAVEL_START : microtime(true);
        $response = $next($request);
        Performance::finish($request, (microtime(true) - $start) * 1000, $response->getStatusCode());

        return $response;
    }
}
