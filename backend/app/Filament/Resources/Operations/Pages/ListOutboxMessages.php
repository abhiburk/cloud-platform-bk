<?php

declare(strict_types=1);

namespace App\Filament\Resources\Operations\Pages;

use App\Filament\Resources\Operations\OutboxMessageResource;
use Filament\Resources\Pages\ListRecords;

final class ListOutboxMessages extends ListRecords
{
    protected static string $resource = OutboxMessageResource::class;
}
