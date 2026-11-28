<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Mail;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $template
 * @property string $recipient
 * @property string $subject
 * @property string $status queued|sent|failed
 * @property int $attempts
 * @property string|null $last_error
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 */
final class EmailDelivery extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'sent_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
