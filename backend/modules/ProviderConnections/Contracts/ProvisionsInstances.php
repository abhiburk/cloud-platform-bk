<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\InstanceSpec;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/** Capability compute.provision: creating virtual machines (Phase 10). @throws ProviderException */
interface ProvisionsInstances
{
    public function createInstance(InstanceSpec $spec): OperationHandle;
}
