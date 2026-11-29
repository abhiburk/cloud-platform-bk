<?php

declare(strict_types=1);

namespace App\Filament\Resources\Billing\Pages;

use App\Filament\Resources\Billing\BillingReconciliationResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewBillingReconciliation extends ViewRecord
{
    protected static string $resource = BillingReconciliationResource::class;
}
