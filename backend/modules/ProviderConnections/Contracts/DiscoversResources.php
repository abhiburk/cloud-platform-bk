<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\ResourcePage;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/** Capability discovery.resources: customer resources (VMs, volumes, IPs…) on the connection. */
interface DiscoversResources
{
    /** @return list<ResourceType> the resource types this adapter can list */
    public function resourceTypes(): array;

    /** All resources of a type visible to the connection, page by page. @throws ProviderException */
    public function resources(ResourceType $type, ?string $cursor = null): ResourcePage;
}
