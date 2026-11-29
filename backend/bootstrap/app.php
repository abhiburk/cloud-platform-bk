<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Modules\Identity\Http\Middleware\EnsureCustomerOnboarded;
use Modules\Identity\Http\Middleware\LogApiKeyUsage;
use Modules\Identity\Http\Middleware\RequireRecentConfirmation;
use Modules\Identity\Http\Middleware\TrackSession;
use Modules\Platform\Http\Middleware\ResolveTenantFromHost;
use Modules\Shared\Http\Middleware\AssignRequestId;
use Modules\Shared\Http\Middleware\EnforceIdempotency;
use Modules\Shared\Http\Middleware\ForceJsonResponse;
use Modules\Shared\Http\Problems\ProblemDetailsRenderer;

return Application::configure(basePath: dirname(__DIR__))
    // Module routes (API, health) are loaded by each module's service provider (config/modules.php).
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);
        $middleware->api(prepend: [ForceJsonResponse::class]);
        // Tenant from the verified hostname, before any session, auth or tenant-owned query (docs/MULTI_TENANCY.md §3).
        $middleware->web(prepend: [ResolveTenantFromHost::class]);
        $middleware->api(prepend: [ResolveTenantFromHost::class]);
        $middleware->throttleApi();
        $middleware->alias(['idempotent' => EnforceIdempotency::class, 'confirmed' => RequireRecentConfirmation::class]);
        // Signed-in sessions are recorded and can be ended from elsewhere; API key requests are logged (Phase 20).
        $middleware->web(append: [TrackSession::class]);
        $middleware->api(append: [TrackSession::class, LogApiKeyUsage::class, EnsureCustomerOnboarded::class]);
        // Signed inbound webhooks: tenant from the verified host, JSON answers, no session/CSRF/auth.
        $middleware->group('webhooks', [ResolveTenantFromHost::class, ForceJsonResponse::class]);
        // Browser requests from the portal (SANCTUM_STATEFUL_DOMAINS) get session + CSRF on /api.
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        ProblemDetailsRenderer::register($exceptions);
    })->create();
