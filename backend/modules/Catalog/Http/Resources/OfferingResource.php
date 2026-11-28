<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Domain\Models\OfferingAvailability;
use Modules\Catalog\Domain\Models\TechnicalOffering;

/**
 * A technical offering as customers see it: what it is and where it can be ordered. No prices (CloudBill) and no
 * provider internals (connection, zone, provider item).
 *
 * @mixin TechnicalOffering
 */
final class OfferingResource extends JsonResource
{
    /**
     * @return array{
     *     id: string, object: 'offering', code: string, name: string, description: string|null, category: string,
     *     specification: array{cpu_cores: int|null, memory_mb: int|null, root_disk_gb: int|null, volume_size_gb: int|null},
     *     location_ids: list<string>
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'object' => 'offering',
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'category' => $this->category->value,
            'specification' => ['cpu_cores' => $this->cpu_cores, 'memory_mb' => $this->memory_mb, 'root_disk_gb' => $this->root_disk_gb, 'volume_size_gb' => $this->volume_size_gb],
            'location_ids' => array_values($this->availabilities->map(static fn (OfferingAvailability $a): string => $a->location_id)->all()),
        ];
    }
}
