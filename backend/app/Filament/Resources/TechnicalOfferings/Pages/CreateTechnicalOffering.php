<?php

declare(strict_types=1);

namespace App\Filament\Resources\TechnicalOfferings\Pages;

use App\Filament\Resources\TechnicalOfferings\TechnicalOfferingResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Application\Catalog;

final class CreateTechnicalOffering extends CreateRecord
{
    protected static string $resource = TechnicalOfferingResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        return app(Catalog::class)->createOffering($data);
    }

    protected function getRedirectUrl(): string
    {
        return TechnicalOfferingResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
