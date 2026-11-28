<?php

declare(strict_types=1);

namespace App\Filament\Resources\Locations\Pages;

use App\Filament\Resources\Locations\LocationResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Application\Catalog;
use Modules\Shared\Domain\Scalar;

final class CreateLocation extends CreateRecord
{
    protected static string $resource = LocationResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        return app(Catalog::class)->createLocation(
            Scalar::string($data['connection_id'] ?? null),
            Scalar::string($data['zone_item_id'] ?? null),
            Scalar::string($data['code'] ?? null),
            Scalar::string($data['name'] ?? null),
            Scalar::nullableString($data['description'] ?? null),
        );
    }
}
