<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

final readonly class UsagePage
{
    /** @param  list<UsageRecord>  $records */
    public function __construct(
        public array $records,
        public ?string $nextCursor = null,
    ) {}
}
