<?php

declare(strict_types=1);

namespace App\Filament\Resources\Helpdesk\Pages;

use App\Filament\Resources\Helpdesk\TicketResource;
use Filament\Resources\Pages\ListRecords;

final class ListTickets extends ListRecords
{
    protected static string $resource = TicketResource::class;
}
