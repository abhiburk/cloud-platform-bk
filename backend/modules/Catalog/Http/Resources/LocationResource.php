<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Domain\Models\Location;

/** @mixin Location */
final class LocationResource extends JsonResource
{
    /** @return array{id: string, object: 'location', code: string, name: string, description: string|null} */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'object' => 'location', 'code' => $this->code, 'name' => $this->name, 'description' => $this->description];
    }
}
