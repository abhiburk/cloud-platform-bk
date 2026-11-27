<?php

declare(strict_types=1);

use App\Support\Http\Middleware\AssignRequestId;
use App\Support\Http\Middleware\ForceJsonResponse;
use App\Support\Http\Problems\ProblemDetailsRenderer;
use App\Support\Idempotency\EnforceIdempotency;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: static function (): void {
            // Health probes: no session, cookies or CSRF.
            Route::group([], base_path('routes/health.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);
        $middleware->api(prepend: [ForceJsonResponse::class]);
        $middleware->throttleApi();
        $middleware->alias(['idempotent' => EnforceIdempotency::class]);
        // Browser requests from the portal (SANCTUM_STATEFUL_DOMAINS) get session + CSRF on /api.
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        ProblemDetailsRenderer::register($exceptions);
    })->create();
