<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProviderConnections\Pages;

use App\Filament\Resources\ProviderConnections\ProviderConnectionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListProviderConnections extends ListRecords
{
    protected static string $resource = ProviderConnectionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add connection')];
    }
}
