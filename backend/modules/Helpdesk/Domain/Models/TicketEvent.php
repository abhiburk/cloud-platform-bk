<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $ticket_id
 * @property string $kind
 * @property string|null $from_value
 * @property string|null $to_value
 * @property string $actor
 * @property bool $internal
 * @property CarbonImmutable $created_at
 */
final class TicketEvent extends TenantModel
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['internal' => 'boolean', 'created_at' => 'immutable_datetime'];
    }
}
