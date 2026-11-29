<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Application\PortalMfa;
use Modules\Identity\Application\Sessions;
use Modules\Identity\Domain\Models\PersonalAccessToken;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Http\Middleware\RequireRecentConfirmation;
use Modules\Identity\Http\Requests\LoginRequest;
use Modules\Identity\Http\Resources\MeResource;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Portal sign-in with a Sanctum SPA session (ADR-0003): the portal first calls GET /sanctum/csrf-cookie, then
 * signs in here. The user is looked up within the tenant of this hostname only. API clients use tokens instead.
 */
final class AuthController
{
    /**
     * Sign in.
     *
     * Starts a browser session for the portal. Requires the session cookie flow (same origin + CSRF cookie).
     *
     * @unauthenticated
     */
    public function login(LoginRequest $request, PortalMfa $mfa, Audit $audit): MeResource|JsonResponse
    {
        abort_unless($request->hasSession(), 400, 'Sign-in needs the browser session flow; API clients use tokens.');

        $credentials = [
            'email' => mb_strtolower(trim($request->string('email')->toString())),
            'password' => $request->string('password')->toString(),
            'status' => PortalUser::STATUS_ACTIVE,
        ];

        if (! Auth::guard('portal')->validate($credentials)) {
            $audit->record('security.login_failed', null, ['email' => $credentials['email'], 'ip' => $request->ip()]);
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }
        $user = PortalUser::query()->where('email', $credentials['email'])->where('status', PortalUser::STATUS_ACTIVE)->firstOrFail();

        if ($user->mfa_enabled_at !== null) {
            // Second step: the password was right; the session remembers who, for five minutes, until a code arrives.
            $request->session()->put('portal.mfa_pending', ['user' => $user->id, 'until' => Date::now()->addMinutes(5)->getTimestamp()]);

            return new JsonResponse(['data' => ['mfa_required' => true]]);
        }

        return $this->signIn($request, $user, $audit);
    }

    /**
     * Complete sign-in with an authentication code.
     *
     * After a sign-in answered `mfa_required`: a 6-digit code from the authenticator app, or a recovery code.
     *
     * @unauthenticated
     */
    public function mfa(Request $request, PortalMfa $mfa, Audit $audit): MeResource
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $pending = $request->session()->get('portal.mfa_pending');
        $user = is_array($pending) && ($pending['until'] ?? 0) >= Date::now()->getTimestamp() && is_string($pending['user'] ?? null)
            ? PortalUser::query()->whereKey($pending['user'])->where('status', PortalUser::STATUS_ACTIVE)->first() : null;
        if ($user === null) {
            throw ValidationException::withMessages(['code' => 'Your sign-in expired. Please enter your password again.']);
        }
        if (! $mfa->verify($user, $request->string('code')->toString())) {
            $audit->record('security.mfa_failed', $user, ['ip' => $request->ip()], $user);
            throw ValidationException::withMessages(['code' => 'That code is not valid.']);
        }
        $request->session()->forget('portal.mfa_pending');

        return $this->signIn($request, $user, $audit);
    }

    /**
     * Confirm it is you.
     *
     * Before sensitive actions (API keys, webhook secrets, turning off two-step verification): your password, or an
     * authentication code when two-step verification is on. Valid for 15 minutes in this browser session.
     */
    public function confirm(Request $request, PortalMfa $mfa, Audit $audit): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof PortalUser && $request->hasSession() && ! $user->currentAccessToken() instanceof PersonalAccessToken, 403);
        $request->validate(['password' => ['nullable', 'string', 'max:200'], 'code' => ['nullable', 'string', 'max:20']]);
        $ok = ($request->filled('password') && Hash::check($request->string('password')->toString(), $user->password))
            || ($request->filled('code') && $mfa->verify($user, $request->string('code')->toString()));
        if (! $ok) {
            $audit->record('security.confirmation_failed', $user, ['ip' => $request->ip()], $user);
            throw ValidationException::withMessages(['password' => 'That did not match. Try again.']);
        }
        $request->session()->put(RequireRecentConfirmation::SESSION_KEY, Date::now()->getTimestamp());

        return new JsonResponse(['data' => ['confirmed_until' => Date::now()->addMinutes(RequireRecentConfirmation::MINUTES)->toIso8601ZuluString()]]);
    }

    private function signIn(Request $request, PortalUser $user, Audit $audit): MeResource
    {
        Auth::guard('portal')->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => Date::now()])->save();
        $audit->record('security.login', $user, ['ip' => $request->ip(), 'mfa' => $user->mfa_enabled_at !== null], $user);

        return new MeResource($user);
    }

    /**
     * Sign out.
     *
     * Ends the browser session.
     */
    public function logout(Request $request, Sessions $sessions): Response
    {
        if ($request->hasSession()) {
            $sessions->forget($request);
        }
        Auth::guard('portal')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
