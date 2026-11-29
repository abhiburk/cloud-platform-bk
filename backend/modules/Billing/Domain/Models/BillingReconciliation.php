<?php

declare(strict_types=1);

namespace Modules\Billing\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * One inventory comparison with billing (daily).
 *
 * @property string $id
 * @property string $sync_key
 * @property CarbonImmutable $as_of
 * @property int $resource_count
 * @property string $status succeeded|failed
 * @property array<string, int> $summary
 * @property list<array<string, mixed>> $discrepancies
 * @property string|null $error
 * @property CarbonImmutable $created_at
 */
final class BillingReconciliation extends TenantModel
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['as_of' => 'immutable_datetime', 'resource_count' => 'integer', 'summary' => 'array', 'discrepancies' => 'array'];
    }
}
