<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Machine-readable events about a customer's services, for the customer's own webhook endpoints (Phase 20). Call
 * after the change happened; data carries ids and states, never internal notes or secrets.
 */
interface CustomerEvents
{
    /** @param  array<string, scalar|null>  $data */
    public function publish(string $customerId, string $type, array $data): void;
}
