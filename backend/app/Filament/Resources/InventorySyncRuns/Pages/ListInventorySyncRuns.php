<?php

declare(strict_types=1);

namespace App\Filament\Resources\InventorySyncRuns\Pages;

use App\Filament\Resources\InventorySyncRuns\InventorySyncRunResource;
use Filament\Resources\Pages\ListRecords;

final class ListInventorySyncRuns extends ListRecords
{
    protected static string $resource = InventorySyncRunResource::class;
}
