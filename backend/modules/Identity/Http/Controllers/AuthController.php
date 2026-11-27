<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Http\Requests\LoginRequest;
use Modules\Identity\Http\Resources\MeResource;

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
    public function login(LoginRequest $request): MeResource
    {
        abort_unless($request->hasSession(), 400, 'Sign-in needs the browser session flow; API clients use tokens.');

        $credentials = [
            'email' => mb_strtolower(trim($request->string('email')->toString())),
            'password' => $request->string('password')->toString(),
            'status' => PortalUser::STATUS_ACTIVE,
        ];

        if (! Auth::guard('portal')->attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        $request->session()->regenerate();

        /** @var PortalUser $user */
        $user = Auth::guard('portal')->user();

        return new MeResource($user);
    }

    /**
     * Sign out.
     *
     * Ends the browser session.
     */
    public function logout(Request $request): Response
    {
        Auth::guard('portal')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
