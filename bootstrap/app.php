<?php

use App\Http\Middleware\EnsureUserCanAccessAdmin;
use App\Http\Middleware\EnsureUserCanAccessApp;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveDealerContext;
use App\Http\Middleware\RestrictTechnicianWorkspace;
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
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'middleware' => ['web', 'auth:web', 'auth.session', 'app.access'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'admin.access' => EnsureUserCanAccessAdmin::class,
            'app.access' => EnsureUserCanAccessApp::class,
            'dealer.context' => ResolveDealerContext::class,
            'technician.scope' => RestrictTechnicianWorkspace::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['api_key']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
