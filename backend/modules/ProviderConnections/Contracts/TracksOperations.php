<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\OperationStatus;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/** Capability operations.async: status of a provider job from an OperationHandle. @throws ProviderException */
interface TracksOperations
{
    public function operationStatus(string $providerJobRef): OperationStatus;
}
