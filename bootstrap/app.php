<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [\App\Http\Middleware\MeasureRequests::class]);
        $middleware->web(append: [
            HandleInertiaRequests::class,
            EnsureUserIsActive::class,
            \App\Http\Middleware\EnsureTwoFactorEnrolled::class,
            \App\Http\Middleware\RestrictGuests::class,
            \App\Http\Middleware\TouchLastSeen::class,
        ]);
        // One-click unsubscribe (RFC 8058) is a POST from the mail provider, protected by the signed URL instead.
        // `once`: the same form with the same values within seconds is recorded once (money records).
        $middleware->alias(['once' => \App\Http\Middleware\PreventDuplicateSubmit::class]);
        $middleware->validateCsrfTokens(except: ['mail/unsubscribe/*']);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
    })->create();
