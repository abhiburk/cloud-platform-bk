<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Customers\Domain\Models\Customer;

/** @mixin Customer */
final class CustomerResource extends JsonResource
{
    /** @return array{id: string, object: 'customer', name: string, status: string, created_at: string} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'object' => 'customer',
            'name' => $this->name,
            'status' => $this->status,
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}
