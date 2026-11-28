<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts;

/** What a handler gets to carry out one operation. */
final readonly class OperationContext
{
    /** @param  array<string, mixed>  $request */
    public function __construct(
        public string $operationId,
        public string $type,
        public string $connectionId,
        public ?string $resourceId,
        public array $request,
        public ?string $providerJobRef,
        public ?string $resultExternalId = null,
    ) {}
}
