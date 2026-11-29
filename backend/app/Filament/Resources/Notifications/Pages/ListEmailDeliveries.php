<?php

declare(strict_types=1);

namespace App\Filament\Resources\Notifications\Pages;

use App\Filament\Resources\Notifications\EmailDeliveryResource;
use Filament\Resources\Pages\ListRecords;

final class ListEmailDeliveries extends ListRecords
{
    protected static string $resource = EmailDeliveryResource::class;
}
