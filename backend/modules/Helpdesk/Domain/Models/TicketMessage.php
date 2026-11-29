<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $ticket_id
 * @property string $author_type customer|staff|system
 * @property string|null $author_id
 * @property string $author_name
 * @property string $visibility public|internal
 * @property string $body
 * @property CarbonImmutable $created_at
 */
final class TicketMessage extends TenantModel
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
