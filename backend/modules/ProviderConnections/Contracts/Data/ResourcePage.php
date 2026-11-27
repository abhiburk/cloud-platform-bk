<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** One page of discovered resources; pass nextCursor back to get the next page (null = last page). */
final readonly class ResourcePage
{
    /** @param  list<DiscoveredResource>  $items */
    public function __construct(
        public array $items,
        public ?string $nextCursor = null,
    ) {}
}
