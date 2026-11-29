<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Support\BillingLinkActions;
use App\Filament\Support\OnboardingActions;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/** Read-only view (staff with view permission); relation tabs are read-only here. */
final class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [OnboardingActions::progress(), OnboardingActions::complete(), BillingLinkActions::group(), EditAction::make()];
    }
}
