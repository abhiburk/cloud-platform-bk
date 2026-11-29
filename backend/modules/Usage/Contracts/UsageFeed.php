<?php

declare(strict_types=1);

namespace Modules\Usage\Contracts;

/**
 * Billing's view of usage (Phase 13, delivered by Billing in Phase 14). Only current usage of billable resources is
 * offered; event ids are deterministic.
 */
interface UsageFeed
{
    /**
     * @param  list<string>  $meters  only these meters (those billing has a code for)
     * @param  list<string>  $resourceIds  only these resources (those billing knows)
     * @return list<DeliverableUsage> oldest first
     */
    public function pending(array $meters, array $resourceIds, int $limit = 1000): array;

    /** @param  list<string>  $usageIds */
    public function markDelivered(array $usageIds): void;

    /** @param  array<string, string>  $errors  usage id => reason */
    public function markFailed(array $errors): void;
}
