<?php

declare(strict_types=1);

namespace App\Filament\Resources\CloudResources\Pages;

use App\Filament\Resources\CloudResources\CloudResourceResource;
use Filament\Resources\Pages\ListRecords;

/** New resources are ordered (Orders → Place order for customer), so they follow the billing workflow. */
final class ListCloudResources extends ListRecords
{
    protected static string $resource = CloudResourceResource::class;
}
