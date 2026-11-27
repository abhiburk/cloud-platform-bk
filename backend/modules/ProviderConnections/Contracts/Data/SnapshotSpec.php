<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

final readonly class SnapshotSpec
{
    public function __construct(
        public string $volumeExternalId,
        public string $name,
    ) {}
}
