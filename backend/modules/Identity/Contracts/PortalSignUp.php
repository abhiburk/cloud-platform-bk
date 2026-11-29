<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

use Illuminate\Validation\ValidationException;

/** Portal accounts created by self-service sign-up and completed during onboarding (Phase 14A v2, ADR-0039). */
interface PortalSignUp
{
    /**
     * Creates the account and sends the email verification link. When the address already has an account, nothing is
     * created and that account's owner gets a password-reset email instead, so the answer never reveals who exists.
     *
     * @param  array{name: string, email: string, password: string, phone?: string|null, locale?: string, timezone?: string}  $data
     * @return string|null the new user's id, or null when the email already had an account
     *
     * @throws ValidationException
     */
    public function register(array $data): ?string;

    /** @return array{id: string, name: string, email: string, email_verified: bool, phone: string|null, locale: string, timezone: string}|null */
    public function account(string $userId): ?array;

    /**
     * @param  array{name?: string, phone?: string|null, locale?: string, timezone?: string}  $changes
     *
     * @throws ValidationException
     */
    public function updateAccount(string $userId, array $changes): void;

    /** Makes the user the owner of a customer they just created. */
    public function grantOwner(string $userId, string $customerId): void;

    /** @return list<array{customer_id: string, owner: bool}> the user's direct memberships, oldest first */
    public function memberships(string $userId): array;
}
