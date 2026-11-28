<?php

declare(strict_types=1);

namespace App\Filament\Resources\Operations\Pages;

use App\Filament\Resources\Operations\OperationResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewOperation extends ViewRecord
{
    protected static string $resource = OperationResource::class;
}
