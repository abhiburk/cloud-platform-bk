<?php

declare(strict_types=1);

namespace App\Filament\Resources\Operations\Pages;

use App\Filament\Resources\Operations\WebhookDeliveryResource;
use Filament\Resources\Pages\ListRecords;

final class ListWebhookDeliveries extends ListRecords
{
    protected static string $resource = WebhookDeliveryResource::class;
}
