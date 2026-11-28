<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Customers\Domain\Models\Customer;

/**
 * Portal representation of a customer. Provider notes are internal and never included.
 *
 * @mixin Customer
 */
final class CustomerResource extends JsonResource
{
    /**
     * @return array{
     *     id: string, object: 'customer', name: string, type: string, legal_name: string|null, reference: string|null,
     *     status: string, email: string|null, phone: string|null, country_code: string|null, website: string|null,
     *     reseller_id: string|null, created_at: string
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'object' => 'customer',
            'name' => $this->name,
            'type' => $this->type,
            'legal_name' => $this->legal_name,
            'reference' => $this->reference,
            'status' => $this->status,
            'email' => $this->email,
            'phone' => $this->phone,
            'country_code' => $this->country_code,
            'website' => $this->website,
            'reseller_id' => $this->reseller_id,
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}
