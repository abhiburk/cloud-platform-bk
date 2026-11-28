<?php

declare(strict_types=1);

namespace App\Filament\Resources\InventoryItems\Pages;

use App\Filament\Resources\InventoryItems\InventoryItemResource;
use Filament\Resources\Pages\ListRecords;

final class ListInventoryItems extends ListRecords
{
    protected static string $resource = InventoryItemResource::class;
}
