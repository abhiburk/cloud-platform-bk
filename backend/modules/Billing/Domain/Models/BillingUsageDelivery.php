<?php

declare(strict_types=1);

namespace Modules\Billing\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * One usage batch sent to billing.
 *
 * @property string $id
 * @property string $batch_key
 * @property string|null $cloudbill_batch_id
 * @property int $events
 * @property int $accepted
 * @property int $duplicate
 * @property int $rejected
 * @property array<string, string> $errors event id => reason
 * @property string $status delivered|failed
 * @property string|null $error
 * @property CarbonImmutable $created_at
 */
final class BillingUsageDelivery extends TenantModel
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['events' => 'integer', 'accepted' => 'integer', 'duplicate' => 'integer', 'rejected' => 'integer', 'errors' => 'array'];
    }
}
