<?php

declare(strict_types=1);

namespace App\Filament\Resources\VirtualMachines\Pages;

use App\Filament\Resources\VirtualMachines\VirtualMachineResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewVirtualMachine extends ViewRecord
{
    protected static string $resource = VirtualMachineResource::class;

    protected function getHeaderActions(): array
    {
        return VirtualMachineResource::actions();
    }
}
