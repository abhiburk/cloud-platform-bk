<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts\Provisioning;

use Modules\Operations\Contracts\OperationHandler;

/** The operation that creates the resource; `request` must set `result_type` and `result_match`. */
final readonly class ProvisioningPlan
{
    /**
     * @param  class-string<OperationHandler>  $handler
     * @param  array<string, mixed>  $request
     */
    public function __construct(
        public string $operationType,
        public string $handler,
        public array $request,
    ) {}
}
