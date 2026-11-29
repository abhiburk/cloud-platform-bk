<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/**
 * What members of a customer that has not finished onboarding may still do (ADR-0039). Identity denies everything else;
 * the onboarding module decides this list (e.g. support tickets when the provider allows them).
 */
interface PendingCustomerAccess
{
    public function allowsPermission(string $permission): bool;

    /** Customer-scoped API routes (by name) that stay open during onboarding. */
    public function allowsRoute(string $routeName): bool;
}
