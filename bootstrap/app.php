<?php

use App\Http\Middleware\EnsureAccountReady;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias(['account.ready' => EnsureAccountReady::class]);
        $middleware->authenticateSessions();
        $middleware->redirectGuestsTo(fn () => route('auth.azure'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['pin', 'activation_code']);
    })->create();
