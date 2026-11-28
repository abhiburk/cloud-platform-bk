<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Customers\Domain\Models\CustomerContact;

/** @mixin CustomerContact */
final class ContactResource extends JsonResource
{
    /** @return array{id: string, object: 'contact', name: string, email: string|null, phone: string|null, role: string, is_primary: bool} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'object' => 'contact',
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'is_primary' => $this->is_primary,
        ];
    }
}
