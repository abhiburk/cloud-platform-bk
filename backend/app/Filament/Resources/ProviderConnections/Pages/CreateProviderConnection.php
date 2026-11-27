<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProviderConnections\Pages;

use App\Filament\Resources\ProviderConnections\ProviderConnectionResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\ProviderConnections\Application\ProviderConnections;
use Modules\Shared\Domain\Scalar;

final class CreateProviderConnection extends CreateRecord
{
    protected static string $resource = ProviderConnectionResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        return app(ProviderConnections::class)->create(
            Scalar::string($data['provider_type'] ?? null),
            Scalar::string($data['name'] ?? null),
            Scalar::string($data['endpoint_url'] ?? null),
            Scalar::map($data['credentials'] ?? null),
            Scalar::map($data['config'] ?? null),
        );
    }
}
