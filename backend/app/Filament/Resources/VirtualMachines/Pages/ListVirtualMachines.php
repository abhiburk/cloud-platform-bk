<?php

declare(strict_types=1);

namespace App\Filament\Resources\VirtualMachines\Pages;

use App\Filament\Resources\VirtualMachines\VirtualMachineResource;
use Filament\Resources\Pages\ListRecords;

final class ListVirtualMachines extends ListRecords
{
    protected static string $resource = VirtualMachineResource::class;
}
