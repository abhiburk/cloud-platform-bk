<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Application\Sessions;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records signed-in browser sessions and signs out sessions ended elsewhere (before the route's own authentication
 * runs, so an ended session is simply not signed in any more).
 */
final class TrackSession
{
    public function __construct(private readonly Sessions $sessions) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && $request->session()->isStarted()) {
            foreach (['portal', 'staff'] as $guard) {
                $user = auth($guard)->user();
                if ($user !== null && ! $this->sessions->track($request, $guard, $user)) {
                    auth($guard)->logout();
                    $request->session()->invalidate();
                    break;
                }
            }
        }

        return $next($request);
    }
}
