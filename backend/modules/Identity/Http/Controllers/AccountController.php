<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Identity\Application\PortalAccounts;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Http\Resources\MeResource;

/**
 * Portal account basics (Phase 10A): forgotten password, invitation and reset links, email verification, profile and
 * password. Links come by email and point to the tenant's portal; tokens are single-use and tenant-scoped.
 */
final class AccountController
{
    /**
     * Request a password reset link.
     *
     * Always answers 202, whether or not the address has an account (no account enumeration).
     *
     * @unauthenticated
     *
     * @status 202
     */
    public function forgotPassword(Request $request, PortalAccounts $accounts): JsonResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:320']]);
        $accounts->requestPasswordReset($request->string('email')->toString());

        return new JsonResponse(['data' => ['object' => 'password_reset_request', 'status' => 'accepted']], 202);
    }

    /**
     * Set a new password.
     *
     * With the token from a password reset or invitation email. Confirms the email address and signs out other
     * sessions. Passwords: at least 12 characters with letters and numbers.
     *
     * @unauthenticated
     */
    public function resetPassword(Request $request, PortalAccounts $accounts): Response
    {
        $request->validate(['token' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:255', 'confirmed']]);
        $accounts->resetPassword($request->string('token')->toString(), $request->string('password')->toString());

        return response()->noContent();
    }

    /**
     * Confirm the email address.
     *
     * With the token from the verification email.
     *
     * @unauthenticated
     */
    public function verifyEmail(Request $request, PortalAccounts $accounts): Response
    {
        $request->validate(['token' => ['required', 'string', 'max:255']]);
        $accounts->verifyEmail($request->string('token')->toString());

        return response()->noContent();
    }

    /**
     * Send the verification email again.
     *
     * @status 202
     */
    public function resendVerification(Request $request, PortalAccounts $accounts): JsonResponse
    {
        $accounts->sendVerification(self::user($request));

        return new JsonResponse(['data' => ['object' => 'email_verification', 'status' => 'accepted']], 202);
    }

    /**
     * Update my profile.
     *
     * Name, language and time zone.
     */
    public function update(Request $request, PortalAccounts $accounts): MeResource
    {
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:255'], 'locale' => ['sometimes', 'string', 'max:10'], 'timezone' => ['sometimes', 'string', 'max:64']]);

        /** @var array{name?: string, locale?: string, timezone?: string} $data */
        return new MeResource($accounts->updateProfile(self::user($request), $data));
    }

    /**
     * Change my password.
     */
    public function changePassword(Request $request, PortalAccounts $accounts): Response
    {
        $request->validate(['current_password' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:255', 'confirmed']]);
        $accounts->changePassword(self::user($request), $request->string('current_password')->toString(), $request->string('password')->toString());

        return response()->noContent();
    }

    private static function user(Request $request): PortalUser
    {
        $user = $request->user();
        abort_unless($user instanceof PortalUser, 403, 'Only portal users have a portal account.');

        return $user;
    }
}
