<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

/**
 * A billing decision for the CMP to carry out (CloudBill contract §6), as billing currently states it. Only fetched
 * from billing itself, never taken from a webhook body.
 */
final readonly class EnforcementDirective
{
    /**
     * @param  string  $action  suspend|resume|restrict|lift_restriction|terminate
     * @param  string  $scope  resource|billing_account
     * @param  string  $status  pending_approval|requested|accepted|in_progress|completed|failed|cancelled|superseded
     */
    public function __construct(
        public string $id,
        public string $action,
        public string $scope,
        public string $status,
        public int $retryCount,
        public int $version,
        public string $reasonCode,
        public ?string $reasonNote,
        public ?string $billingResourceId,
        public ?string $resourceType,
        public ?string $resourceExternalId,
        public ?string $billingAccountId,
        public ?string $customerExternalId,
        public ?string $approvedAt,
        public ?string $issuedAt,
    ) {}

    public function open(): bool
    {
        return in_array($this->status, ['requested', 'accepted', 'in_progress'], true);
    }
}
