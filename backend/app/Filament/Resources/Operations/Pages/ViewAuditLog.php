<?php

declare(strict_types=1);

namespace App\Filament\Resources\Operations\Pages;

use App\Filament\Resources\Operations\AuditLogResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewAuditLog extends ViewRecord
{
    protected static string $resource = AuditLogResource::class;
}
