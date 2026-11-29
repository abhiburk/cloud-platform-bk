<?php

declare(strict_types=1);

namespace App\Filament\Resources\Operations\Pages;

use App\Filament\Resources\Operations\InboundWebhookResource;
use Filament\Resources\Pages\ListRecords;

final class ListInboundWebhooks extends ListRecords
{
    protected static string $resource = InboundWebhookResource::class;
}
