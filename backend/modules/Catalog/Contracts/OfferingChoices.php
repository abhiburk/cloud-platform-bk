<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/**
 * Published offerings of a category valid on a connection (and zone, when given): resize targets, sizes for new
 * volumes, network offerings… Current tenant only.
 */
interface OfferingChoices
{
    /**
     * @param  string  $category  compute|storage|public_ip|network|vpc
     * @return list<OfferingChoice>
     */
    public function available(string $category, string $connectionId, ?string $zoneItemId): array;

    /** @param  string|null  $category  null = any category */
    public function find(?string $category, string $offeringId, string $connectionId, ?string $zoneItemId): ?OfferingChoice;
}
