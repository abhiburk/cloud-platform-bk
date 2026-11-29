<?php

declare(strict_types=1);

namespace App\Filament\Resources\Billing\Pages;

use App\Filament\Resources\Billing\EnforcementResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewEnforcement extends ViewRecord
{
    protected static string $resource = EnforcementResource::class;
}
