<?php

declare(strict_types=1);

namespace Modules\Onboarding\Infrastructure;

use Modules\Identity\Contracts\PendingCustomerAccess;
use Modules\Onboarding\Application\OnboardingRules;

/** During onboarding, members may only use support, and only when the provider allows it (ADR-0039). */
final readonly class OnboardingPendingAccess implements PendingCustomerAccess
{
    public function __construct(private OnboardingRules $rules) {}

    public function allowsPermission(string $permission): bool
    {
        return in_array($permission, ['support.view', 'support.create'], true) && $this->rules->current()['tickets_during_onboarding'];
    }

    public function allowsRoute(string $routeName): bool
    {
        return str_starts_with($routeName, 'api.v1.customers.tickets.') && $this->rules->current()['tickets_during_onboarding'];
    }
}
