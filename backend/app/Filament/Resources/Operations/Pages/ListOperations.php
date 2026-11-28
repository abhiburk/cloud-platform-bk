<?php

declare(strict_types=1);

namespace App\Filament\Resources\Operations\Pages;

use App\Filament\Resources\Operations\OperationResource;
use Filament\Resources\Pages\ListRecords;

final class ListOperations extends ListRecords
{
    protected static string $resource = OperationResource::class;
}
