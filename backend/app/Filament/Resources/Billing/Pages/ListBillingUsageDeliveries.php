<?php

declare(strict_types=1);

namespace App\Filament\Resources\Billing\Pages;

use App\Filament\Resources\Billing\BillingUsageDeliveryResource;
use Filament\Resources\Pages\ListRecords;

final class ListBillingUsageDeliveries extends ListRecords
{
    protected static string $resource = BillingUsageDeliveryResource::class;
}
