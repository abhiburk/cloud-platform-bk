<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** Current state of a provider job. */
final readonly class OperationStatus
{
    public function __construct(
        public OperationState $state,
        public ?string $resourceExternalId = null,
        public ?string $errorMessage = null,
    ) {}
}
