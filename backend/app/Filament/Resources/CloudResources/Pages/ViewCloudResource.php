<?php

declare(strict_types=1);

namespace App\Filament\Resources\CloudResources\Pages;

use App\Filament\Resources\CloudResources\CloudResourceResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewCloudResource extends ViewRecord
{
    protected static string $resource = CloudResourceResource::class;

    protected function getHeaderActions(): array
    {
        return CloudResourceResource::actions();
    }
}
