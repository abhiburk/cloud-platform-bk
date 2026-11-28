<?php

declare(strict_types=1);

namespace App\Filament\Resources\TechnicalOfferings\Pages;

use App\Filament\Resources\TechnicalOfferings\TechnicalOfferingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListTechnicalOfferings extends ListRecords
{
    protected static string $resource = TechnicalOfferingResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
