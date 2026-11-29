<?php

declare(strict_types=1);

namespace App\Filament\Resources\Billing\Pages;

use App\Filament\Resources\Billing\BillingReconciliationResource;
use Filament\Resources\Pages\ListRecords;

final class ListBillingReconciliations extends ListRecords
{
    protected static string $resource = BillingReconciliationResource::class;
}
