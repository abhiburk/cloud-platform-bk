<?php

declare(strict_types=1);

namespace Modules\Notifications\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $portal_user_id
 * @property string $customer_id
 * @property string $kind
 * @property string $title
 * @property string|null $body
 * @property string|null $link
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable $created_at
 */
final class PortalNotification extends TenantModel
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['read_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
