<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Identity\Application\ApiKeys;
use Modules\Identity\Application\PortalMfa;
use Modules\Identity\Application\Sessions;
use Modules\Identity\Domain\Models\PersonalAccessToken;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Domain\Scalar;

/**
 * The signed-in user's own security (Phase 20): two-step verification, sessions, API keys. Browser session only —
 * an API key can never manage keys, sessions or MFA.
 */
final class SecurityController
{
    /**
     * Get my security overview.
     *
     * @response array{data: array{mfa_enabled: bool, recovery_codes_left: int, sessions: list<array{id: string, ip: string|null, user_agent: string|null, last_seen_at: string, created_at: string, current: bool}>}}
     */
    public function show(Request $request, Sessions $sessions): JsonResponse
    {
        $user = self::user($request);
        $codes = json_decode((string) $user->mfa_recovery_codes, true);

        return new JsonResponse(['data' => ['mfa_enabled' => $user->mfa_enabled_at !== null, 'recovery_codes_left' => is_array($codes) ? count($codes) : 0,
            'sessions' => $sessions->list('portal', $user->id, $request->session()->getId())]]);
    }

    /**
     * Start two-step verification.
     *
     * Returns a new secret and QR code for an authenticator app; nothing changes until a code confirms it.
     *
     * @response array{data: array{secret: string, otpauth_url: string, qr_svg: string}}
     */
    public function mfaSetup(Request $request, PortalMfa $mfa): JsonResponse
    {
        return new JsonResponse(['data' => $mfa->setup(self::user($request))]);
    }

    /**
     * Turn on two-step verification.
     *
     * Confirms the authenticator with a code; returns recovery codes, shown only this once.
     *
     * @response array{data: array{recovery_codes: list<string>}}
     */
    public function mfaEnable(Request $request, PortalMfa $mfa): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        return new JsonResponse(['data' => ['recovery_codes' => $mfa->enable(self::user($request), $request->string('code')->toString())]]);
    }

    /** Turn off two-step verification (needs a recent confirmation). */
    public function mfaDisable(Request $request, PortalMfa $mfa): JsonResponse
    {
        $mfa->disable(self::user($request));

        return new JsonResponse(['data' => ['mfa_enabled' => false]]);
    }

    /** End one of my sessions (another device or browser). */
    public function revokeSession(Request $request, string $session, Sessions $sessions): JsonResponse
    {
        $user = self::user($request);
        abort_if($sessions->revoke('portal', $user->id, $session, $request->session()->getId(), $user) === 0, 404);

        return new JsonResponse(null, 204);
    }

    /** End all my other sessions. */
    public function revokeOtherSessions(Request $request, Sessions $sessions): JsonResponse
    {
        $user = self::user($request);

        return new JsonResponse(['data' => ['ended' => $sessions->revoke('portal', $user->id, null, $request->session()->getId(), $user)]]);
    }

    /**
     * List my API keys.
     *
     * Never includes the key itself (it is shown once, when created).
     *
     * @response array{data: list<array{id: string, name: string, customer_id: string|null, abilities: list<string>, last_used_at: string|null, expires_at: string|null, created_at: string, requests_24h: int}>, meta: array{permissions: list<string>, max_days: int}}
     */
    public function keys(Request $request, ApiKeys $keys): JsonResponse
    {
        return new JsonResponse(['data' => $keys->list(self::user($request)),
            'meta' => ['permissions' => array_values(array_diff(array_keys(PermissionCatalog::PORTAL_PERMISSIONS), ['members.manage', 'integrations.manage', 'reseller.view'])), 'max_days' => ApiKeys::MAX_DAYS]]);
    }

    /**
     * Create an API key.
     *
     * For one customer, with permissions you hold there, expiring after 1–365 days. The key is in the answer only
     * this once; store it safely. Needs a recent confirmation.
     *
     * @response 201 array{data: array{id: string, key: string, expires_at: string|null}}
     */
    public function createKey(Request $request, ApiKeys $keys): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:100'], 'customer_id' => ['required', 'uuid'],
            'abilities' => ['required', 'array', 'min:1', 'max:30'], 'abilities.*' => ['string', Rule::in(array_keys(PermissionCatalog::PORTAL_PERMISSIONS))],
            'expires_in_days' => ['required', 'integer', 'min:1', 'max:'.ApiKeys::MAX_DAYS],
        ]);
        $issued = $keys->create(self::user($request), $request->string('customer_id')->toString(), $request->string('name')->toString(),
            array_values(array_filter((array) $request->input('abilities'), 'is_string')), $request->integer('expires_in_days'));

        return new JsonResponse(['data' => ['id' => (string) $issued['key']->id, 'key' => $issued['plaintext'], 'expires_at' => $issued['key']->expires_at?->toIso8601ZuluString()]], 201);
    }

    /** Revoke an API key at once. */
    public function revokeKey(Request $request, string $key, ApiKeys $keys): JsonResponse
    {
        $keys->revoke(self::user($request), $key);

        return new JsonResponse(null, 204);
    }

    /**
     * Recent requests made with one of my API keys.
     *
     * @response array{data: list<array{method: string, route: string, status: int, duration_ms: int, ip: string|null, at: string}>}
     */
    public function keyRequests(Request $request, string $key): JsonResponse
    {
        $user = self::user($request);
        abort_unless(PersonalAccessToken::query()->where('tokenable_id', $user->id)->whereKey($key)->exists(), 404);
        $rows = DB::table('api_request_logs')->where('token_id', $key)->orderByDesc('created_at')->limit(50)->get();

        return new JsonResponse(['data' => array_values($rows->map(static fn (object $r): array => ['method' => Scalar::string($r->method ?? null), 'route' => Scalar::string($r->route ?? null),
            'status' => Scalar::int($r->status ?? 0), 'duration_ms' => Scalar::int($r->duration_ms ?? 0), 'ip' => Scalar::nullableString($r->ip ?? null), 'at' => Scalar::string($r->created_at ?? null)])->all())]);
    }

    private static function user(Request $request): PortalUser
    {
        $user = $request->user();
        abort_unless($user instanceof PortalUser && $request->hasSession() && ! $user->currentAccessToken() instanceof PersonalAccessToken, 403, 'Only in the portal, not with an API key.');

        return $user;
    }
}
