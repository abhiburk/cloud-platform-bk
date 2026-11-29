<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Identity\Contracts\PendingCustomerAccess;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\OnboardingIncomplete;
use Symfony\Component\HttpFoundation\Response;

/**
 * Clear answer for customer-scoped portal routes while onboarding is incomplete (ADR-0039). The Authorizer denies the
 * same requests anyway (this only names the reason), so routes without a {customer} parameter stay protected too.
 */
final readonly class EnsureCustomerOnboarded
{
    public function __construct(private CustomerDirectory $customers, private PendingCustomerAccess $pending) {}

    public function handle(Request $request, Closure $next): Response
    {
        $customer = $request->route('customer');
        $customerId = is_string($customer) ? $customer : (is_object($customer) && method_exists($customer, 'getKey') ? $customer->getKey() : null);
        if ($request->user('sanctum') instanceof PortalUser && is_string($customerId) && $this->customers->ownership($customerId)?->isPending() === true
            && ! $this->pending->allowsRoute((string) $request->route()?->getName())) {
            throw new OnboardingIncomplete;
        }

        $response = $next($request);

        return $response instanceof Response ? $response : throw new \LogicException('Unexpected response.');
    }
}
