<?php

declare(strict_types=1);

namespace Modules\Customers\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;

/**
 * Customers created by self-service sign-up (Phase 14A v2, ADR-0039): they stay `pending`, with no access to the
 * platform, until onboarding completes.
 */
interface CustomerOnboarding
{
    /** Creates a pending customer of the given type (company|individual). */
    public function createPending(string $type, string $name, ?string $email): string;

    /**
     * @return array{id: string, type: string, name: string, legal_name: string|null, phone: string|null, country_code: string|null, status: string, onboarded_at: string|null}|null
     */
    public function profile(string $customerId): ?array;

    /**
     * Profile fields the customer completes during onboarding.
     *
     * @param  array{name?: string, legal_name?: string|null, phone?: string|null, country_code?: string|null, type?: string}  $profile
     *
     * @throws ValidationException
     */
    public function updateProfile(string $customerId, array $profile): void;

    /** Pending → active, `onboarded_at` now (idempotent). Staff pass themselves as actor; null = the journey itself. */
    public function markOnboarded(string $customerId, ?Authenticatable $actor = null): void;
}
