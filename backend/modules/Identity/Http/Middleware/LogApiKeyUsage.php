<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Domain\Models\PersonalAccessToken;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Shared\Contracts\TenantContext;
use Symfony\Component\HttpFoundation\Response;

/** Logs every request made with an API key (route pattern, status, duration; no bodies), and states the API version. */
final class LogApiKeyUsage
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $started = hrtime(true);
        $response = $next($request);
        $response->headers->set('API-Version', 'v1');

        $user = $request->user();
        $token = $user instanceof PortalUser ? $user->currentAccessToken() : null;
        if ($token instanceof PersonalAccessToken && app(TenantContext::class)->hasTenant()) {
            DB::table('api_request_logs')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => app(TenantContext::class)->tenantId(), 'token_id' => $token->id, 'portal_user_id' => $user->id,
                'method' => $request->method(), 'route' => Str::limit($request->route()?->uri() ?? $request->path(), 195, ''), 'status' => $response->getStatusCode(),
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000), 'ip' => $request->ip(), 'created_at' => Date::now(),
            ]);
        }

        return $response;
    }
}
