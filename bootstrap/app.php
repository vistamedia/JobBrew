<?php

use App\Http\Middleware\AuthenticateN8n;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['n8n' => AuthenticateN8n::class]);

        // What n8n sends is kept as received: no trimming, no empty string turned into null.
        $receivedAsIs = fn (Request $request): bool => $request->is('api/*');
        $middleware->trimStrings(except: [$receivedAsIs]);
        $middleware->convertEmptyStringsToNull(except: [$receivedAsIs]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
