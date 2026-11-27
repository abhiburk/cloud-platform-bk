<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProviderConnections\Pages;

use App\Filament\Resources\ProviderConnections\ProviderConnectionResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\ProviderConnections\Application\ProviderConnections;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\Shared\Domain\Scalar;

final class EditProviderConnection extends EditRecord
{
    protected static string $resource = ProviderConnectionResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var ProviderConnection $record */
        app(ProviderConnections::class)->update(
            $record,
            Scalar::string($data['name'] ?? $record->name),
            Scalar::string($data['endpoint_url'] ?? $record->endpoint_url),
            Scalar::map($data['config'] ?? null),
        );

        return $record;
    }
}
