<?php

declare(strict_types=1);

namespace Modules\Usage\Contracts;

/**
 * Billing's view of usage (delivery readiness, Phase 13; used by the CloudBill adapter in Phase 14). Only usage of
 * billable resources is offered; event ids are deterministic and corrections carry the event they replace.
 */
interface UsageFeed
{
    /** @return list<DeliverableUsage> oldest first */
    public function pending(int $limit = 500): array;

    /** @param  list<string>  $usageIds */
    public function markDelivered(array $usageIds): void;

    /** @param  list<string>  $usageIds */
    public function markFailed(array $usageIds): void;
}
