<?php

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCustomer;
use App\Http\Middleware\EnsureSuperAdmin;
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
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'permission' => CheckPermission::class,
            'customer' => EnsureCustomer::class,
            'super_admin' => EnsureSuperAdmin::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'iotec/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // The mobile app and fetch() callers always get JSON errors, never an HTML error page.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
