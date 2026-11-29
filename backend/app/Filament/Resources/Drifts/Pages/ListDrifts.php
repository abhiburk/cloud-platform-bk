<?php

declare(strict_types=1);

namespace App\Filament\Resources\Drifts\Pages;

use App\Filament\Resources\Drifts\DriftResource;
use Filament\Resources\Pages\ListRecords;

final class ListDrifts extends ListRecords
{
    protected static string $resource = DriftResource::class;
}
