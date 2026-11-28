<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts;

final readonly class OperationSummary
{
    public function __construct(
        public string $id,
        public string $type,
        public OperationState $state,
        public ?string $resourceId,
        public ?string $errorMessage,
        public ?string $createdAt = null,
        public ?string $finishedAt = null,
        public ?string $resultExternalId = null,
        public ?string $resultResourceId = null,
        public ?string $errorCode = null,
    ) {}
}
