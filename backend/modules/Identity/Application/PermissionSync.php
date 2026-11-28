<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Domain\Models\Permission;
use Modules\Identity\Domain\Models\Role;
use Modules\Identity\Domain\PermissionCatalog;
use Spatie\Permission\PermissionRegistrar;

/** Writes PermissionCatalog to the database. Idempotent; run on install and on every deploy. */
final readonly class PermissionSync
{
    public function __construct(private PermissionRegistrar $registrar) {}

    public function sync(): void
    {
        DB::transaction(function (): void {
            $this->syncGuard(PermissionCatalog::STAFF_GUARD, PermissionCatalog::STAFF_PERMISSIONS, PermissionCatalog::STAFF_ROLES);
            $this->syncGuard(PermissionCatalog::PORTAL_GUARD, PermissionCatalog::PORTAL_PERMISSIONS, [...PermissionCatalog::PORTAL_ROLES, ...PermissionCatalog::RESELLER_ROLES]);
        });

        $this->registrar->forgetCachedPermissions();
    }

    /**
     * @param  array<string, string>  $permissions
     * @param  array<string, list<string>>  $roles
     */
    private function syncGuard(string $guard, array $permissions, array $roles): void
    {
        foreach (array_keys($permissions) as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => $guard]);
        }
        Permission::query()->where('guard_name', $guard)->whereNotIn('name', array_keys($permissions))->delete();

        foreach ($roles as $name => $granted) {
            /** @var Role $role */
            $role = Role::query()->firstOrCreate(['name' => $name, 'guard_name' => $guard, 'team_id' => null]);
            $role->syncPermissions($granted);
        }
        Role::query()->where('guard_name', $guard)->whereNull('team_id')->whereNotIn('name', array_keys($roles))->delete();
    }
}
