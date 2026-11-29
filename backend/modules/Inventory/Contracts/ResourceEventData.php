<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

final readonly class ResourceEventData
{
    public function __construct(
        public string $id,
        public string $kind,
        public ?string $fromState,
        public ?string $toState,
        public ?string $actor,
        public ?string $message,
        public ?string $operationId,
        public string $at,
    ) {}
}
