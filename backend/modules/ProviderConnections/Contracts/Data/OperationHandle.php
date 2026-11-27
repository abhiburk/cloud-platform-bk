<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/**
 * What a changing call returns (ADR-0008): either finished at once, or a provider job to poll through
 * TracksOperations until its status is final.
 */
final readonly class OperationHandle
{
    private function __construct(
        public bool $completed,
        public ?string $providerJobRef,
        public ?string $resourceExternalId,
    ) {}

    public static function completed(?string $resourceExternalId = null): self
    {
        return new self(true, null, $resourceExternalId);
    }

    public static function pending(string $providerJobRef, ?string $resourceExternalId = null): self
    {
        return new self(false, $providerJobRef, $resourceExternalId);
    }
}
