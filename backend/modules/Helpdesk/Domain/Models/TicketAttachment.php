<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $ticket_id
 * @property string $message_id
 * @property string $filename
 * @property string $mime
 * @property int $size
 * @property string $path
 * @property string $sha256
 * @property CarbonImmutable $created_at
 */
final class TicketAttachment extends TenantModel
{
    public const UPDATED_AT = null;

    protected $guarded = [];
}
