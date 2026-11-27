<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\InstanceSpec;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\ResizeSpec;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/** Capabilities compute.instances and compute.resize. All methods @throws ProviderException */
interface ManagesCompute
{
    public function createInstance(InstanceSpec $spec): OperationHandle;

    public function startInstance(string $externalId): OperationHandle;

    public function stopInstance(string $externalId, bool $force = false): OperationHandle;

    public function rebootInstance(string $externalId): OperationHandle;

    public function resizeInstance(string $externalId, ResizeSpec $spec): OperationHandle;

    public function destroyInstance(string $externalId): OperationHandle;
}
