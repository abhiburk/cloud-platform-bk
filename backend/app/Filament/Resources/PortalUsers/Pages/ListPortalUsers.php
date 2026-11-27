<?php

declare(strict_types=1);

namespace App\Filament\Resources\PortalUsers\Pages;

use App\Filament\Resources\PortalUsers\PortalUserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListPortalUsers extends ListRecords
{
    protected static string $resource = PortalUserResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
