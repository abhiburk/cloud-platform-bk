<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Modules\Shared\Contracts\TenantContext;

/**
 * Tenant ownership for Eloquent models (docs/MULTI_TENANCY.md §4):
 *  - every query is limited to the current tenant; without a tenant context it throws instead of returning all rows;
 *  - new rows get the current tenant; a row of another tenant cannot be created or moved between tenants.
 *
 * System code that must see all tenants uses withoutGlobalScope('tenant') explicitly.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', static function (Builder $query): void {
            $query->where($query->qualifyColumn('tenant_id'), app(TenantContext::class)->tenantId());
        });

        static::creating(static function (Model $model): void {
            $current = app(TenantContext::class)->tenantId();
            $tenantId = $model->getAttribute('tenant_id');

            if ($tenantId === null) {
                $model->setAttribute('tenant_id', $current);
            } elseif ($tenantId !== $current) {
                throw new LogicException('Cannot create a record for another tenant.');
            }
        });

        static::updating(static function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw new LogicException('A record cannot move to another tenant.');
            }
        });
    }
}
