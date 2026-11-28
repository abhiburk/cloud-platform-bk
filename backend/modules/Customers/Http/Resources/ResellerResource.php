<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Customers\Domain\Models\Reseller;

/** @mixin Reseller */
final class ResellerResource extends JsonResource
{
    /** @return array{id: string, object: 'reseller', name: string, status: string, email: string|null, phone: string|null} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'object' => 'reseller',
            'name' => $this->name,
            'status' => $this->status,
            'email' => $this->email,
            'phone' => $this->phone,
        ];
    }
}
