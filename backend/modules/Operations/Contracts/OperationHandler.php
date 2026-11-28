<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts;

use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/**
 * Carries out one operation type (e.g. instance.start) through the provider adapter. Registered by the module that
 * owns the operation (Compute…). The framework handles states, retries, polling, timeouts and history.
 */
interface OperationHandler
{
    /** Sends the request. @throws ProviderException */
    public function submit(OperationContext $operation): OperationHandle;

    /**
     * The provider reports success: record the result (e.g. refresh the resource).
     *
     * @return string|null the CMP id of a resource the operation created
     *
     * @throws ProviderException
     */
    public function completed(OperationContext $operation): ?string;

    /**
     * Outcome unknown: look at the provider. true = it happened, false = it did not, null = still cannot tell;
     * a string = it happened and created the resource with this provider id.
     *
     * @throws ProviderException
     */
    public function verify(OperationContext $operation): bool|string|null;
}
