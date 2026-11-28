<?php

declare(strict_types=1);

namespace Modules\Compute\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Inventory\Contracts\ResourceSummary;

/**
 * A virtual machine as customers see it. No provider internals (connection, provider ids, host).
 *
 * @property ResourceSummary $resource
 */
final class InstanceResource extends JsonResource
{
    /**
     * @return array{
     *     id: string, object: 'instance', name: string, state: string, customer_id: string|null,
     *     cpu_cores: int|null, memory_mb: int|null, ip_addresses: string|null
     * }
     */
    public function toArray(Request $request): array
    {
        $machine = $this->resource;
        $attr = $machine->attributes;

        return [
            'id' => $machine->id,
            'object' => 'instance',
            'name' => $machine->name,
            'state' => $machine->state->value,
            'customer_id' => $machine->customerId,
            'cpu_cores' => is_int($attr['cpu_cores'] ?? null) ? $attr['cpu_cores'] : null,
            'memory_mb' => is_int($attr['memory_mb'] ?? null) ? $attr['memory_mb'] : null,
            'ip_addresses' => is_string($attr['ip_addresses'] ?? null) && $attr['ip_addresses'] !== '' ? $attr['ip_addresses'] : null,
        ];
    }
}
