<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** Normalised state of an inventory item; the provider's own state is kept alongside as text. */
enum InventoryStatus: string
{
    case Available = 'available';
    case Unavailable = 'unavailable';
    case Disabled = 'disabled';
    case Unknown = 'unknown';
}
