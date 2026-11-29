<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shared\Domain\TenantModel;

/**
 * A billing directive being carried out (Phase 15).
 *
 * @property string $id
 * @property string $directive_id
 * @property string $action suspend|resume|terminate|restrict|lift_restriction
 * @property string $scope resource|billing_account
 * @property string|null $customer_id
 * @property string $status awaiting_approval|executing|completed|failed|rejected|cancelled
 * @property string $remote_status
 * @property int $attempt
 * @property int $remote_version
 * @property string|null $reason_code
 * @property string|null $reason_note
 * @property string|null $result
 * @property string|null $message
 * @property CarbonImmutable|null $occurred_at
 * @property bool $acknowledged
 * @property string|null $ack_error
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Enforcement extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['attempt' => 'integer', 'remote_version' => 'integer', 'acknowledged' => 'boolean', 'occurred_at' => 'immutable_datetime'];
    }

    /** @return HasMany<EnforcementTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(EnforcementTarget::class);
    }
}
