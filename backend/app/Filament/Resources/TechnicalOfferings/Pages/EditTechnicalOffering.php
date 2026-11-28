<?php

declare(strict_types=1);

namespace App\Filament\Resources\TechnicalOfferings\Pages;

use App\Filament\Resources\TechnicalOfferings\TechnicalOfferingResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Application\Catalog;
use Modules\Catalog\Domain\Models\TechnicalOffering;

final class EditTechnicalOffering extends EditRecord
{
    protected static string $resource = TechnicalOfferingResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var TechnicalOffering $record */
        app(Catalog::class)->updateOffering($record, $data);

        return $record;
    }
}
