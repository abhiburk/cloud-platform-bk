<?php

declare(strict_types=1);

namespace Modules\Operations\Http\Resources;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Operations\Contracts\ResourceActions;

/**
 * A customer resource as customers see it: no connection, provider ids or hosts; only the provider details the
 * owning module declared public, and only actions the resource supports now.
 *
 * @property ResourceSummary $resource
 */
final class ResourceResource extends JsonResource
{
    /**
     * @return array{
     *     id: string, object: 'resource', type: string, name: string, state: string, customer_id: string|null,
     *     parent_id: string|null, missing: bool, service_state: string, managed: bool, termination_protection: bool,
     *     details: array<string, scalar|null>, actions: list<string>
     * }
     */
    public function toArray(Request $request): array
    {
        $item = $this->resource;
        $registry = app(ResourceActions::class);
        $user = $request->user();

        $details = [];
        foreach ($registry->publicAttributes($item->type) as $key) {
            $value = $item->attributes[$key] ?? null;
            $details[$key] = is_scalar($value) && $value !== '' ? $value : null;
        }

        return [
            'id' => $item->id,
            'object' => 'resource',
            'type' => $item->type->value,
            'name' => $item->name,
            'state' => $item->state->value,
            'customer_id' => $item->customerId,
            'parent_id' => $item->parentId,
            'missing' => $item->missing,
            'service_state' => $item->serviceState,
            'managed' => $item->managementState === 'managed',
            'termination_protection' => $item->terminationProtection,
            'details' => $details,
            'actions' => $user instanceof Authorizable ? $registry->available($item, $user, staff: false) : [],
        ];
    }
}
