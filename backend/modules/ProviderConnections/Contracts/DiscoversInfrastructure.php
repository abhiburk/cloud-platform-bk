<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\RegionData;
use Modules\ProviderConnections\Contracts\Data\ResourcePage;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Data\ZoneData;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/** Capabilities discovery.topology and discovery.resources. All methods @throws ProviderException */
interface DiscoversInfrastructure
{
    /** @return list<RegionData> */
    public function regions(): array;

    /** @return list<ZoneData> */
    public function zones(): array;

    /** All resources of a type visible to the connection, page by page. */
    public function resources(ResourceType $type, ?string $cursor = null): ResourcePage;
}
