<?php

declare(strict_types=1);

namespace Modules\Notifications\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * An operational announcement from staff to customers.
 *
 * @property string $id
 * @property string $title
 * @property string $message
 * @property string $audience all|customers
 * @property list<string> $customer_ids
 * @property bool $send_email
 * @property string $status draft|sending|sent
 * @property int $recipients
 * @property string|null $created_by
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 */
final class Announcement extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['customer_ids' => 'array', 'send_email' => 'boolean', 'recipients' => 'integer', 'sent_at' => 'immutable_datetime'];
    }
}
