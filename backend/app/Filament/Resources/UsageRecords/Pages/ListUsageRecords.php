<?php

declare(strict_types=1);

namespace App\Filament\Resources\UsageRecords\Pages;

use App\Filament\Resources\UsageRecords\UsageRecordResource;
use Filament\Resources\Pages\ListRecords;

final class ListUsageRecords extends ListRecords
{
    protected static string $resource = UsageRecordResource::class;
}
