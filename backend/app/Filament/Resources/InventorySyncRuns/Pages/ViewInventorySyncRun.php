<?php

declare(strict_types=1);

namespace App\Filament\Resources\InventorySyncRuns\Pages;

use App\Filament\Resources\InventorySyncRuns\InventorySyncRunResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewInventorySyncRun extends ViewRecord
{
    protected static string $resource = InventorySyncRunResource::class;
}
