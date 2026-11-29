<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Modules\Identity\Domain\ConfirmationRequired;
use Modules\Identity\Domain\Models\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sensitive actions (API keys, webhook secrets, MFA off, ending all sessions) need a password or MFA confirmation in
 * this browser session within the last 15 minutes. API keys can never perform them.
 */
final class RequireRecentConfirmation
{
    public const SESSION_KEY = 'auth.confirmed_at';

    public const MINUTES = 15;

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && method_exists($user, 'currentAccessToken') && $user->currentAccessToken() instanceof PersonalAccessToken) {
            abort(403, 'This action is only available in the portal, not with an API key.');
        }
        $at = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        if (! is_int($at) || Date::now()->getTimestamp() - $at > self::MINUTES * 60) {
            throw new ConfirmationRequired;
        }

        return $next($request);
    }
}
