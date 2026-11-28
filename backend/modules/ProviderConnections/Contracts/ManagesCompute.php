<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\ResizeSpec;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/**
 * Lifecycle of existing virtual machines (Phase 8): capabilities compute.instances (describe/start/stop/reboot/
 * destroy), compute.resize and compute.recover. Creating machines is ProvisionsInstances (Phase 10).
 * All methods @throws ProviderException
 */
interface ManagesCompute
{
    /** The machine's current state on the provider. */
    public function describeInstance(string $externalId): DiscoveredResource;

    public function startInstance(string $externalId): OperationHandle;

    public function stopInstance(string $externalId, bool $force = false): OperationHandle;

    public function rebootInstance(string $externalId): OperationHandle;

    public function resizeInstance(string $externalId, ResizeSpec $spec): OperationHandle;

    /** Destroys without expunging where the provider supports recovery. */
    public function destroyInstance(string $externalId): OperationHandle;

    /** Brings back a destroyed (not yet expunged) machine. */
    public function recoverInstance(string $externalId): OperationHandle;
}
