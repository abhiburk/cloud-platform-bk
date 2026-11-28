<?php

declare(strict_types=1);

namespace Modules\Identity\Domain;

/**
 * Every permission and system role (ADR-0005), defined in code and synced to the database by
 * `cloud-platform:permissions:sync`. Staff permissions are tenant-wide (guard `staff`, team = tenant);
 * portal permissions apply within one customer (guard `portal`, team = customer).
 *
 * Phases add permissions here together with the features that check them.
 */
final class PermissionCatalog
{
    public const STAFF_GUARD = 'staff';

    public const PORTAL_GUARD = 'portal';

    /** @var array<string, string> permission => what it allows */
    public const STAFF_PERMISSIONS = [
        'admin.access' => 'Sign in to the Provider Admin',
        'staff.view' => 'See staff users',
        'staff.manage' => 'Add, change and disable staff users',
        'portal_users.view' => 'See portal users and their memberships',
        'portal_users.manage' => 'Add and disable portal users, grant and revoke memberships',
        'customers.view' => 'See all customers',
        'customers.manage' => 'Add, change and suspend customers',
        'connections.view' => 'See provider connections, their capabilities and health',
        'connections.manage' => 'Add and change provider connections, rotate credentials, disable/enable',
        'inventory.view' => 'See provider infrastructure inventory and synchronisation runs',
        'inventory.sync' => 'Start an inventory synchronisation',
        'resellers.view' => 'See resellers and their customers',
        'resellers.manage' => 'Add and change resellers, assign customers to resellers',
        'catalog.view' => 'See locations and technical offerings',
        'catalog.manage' => 'Define locations and technical offerings, publish and retire them',
        'compute.view' => 'See virtual machines and their operations',
        'compute.manage' => 'Start, stop, reboot, resize, destroy and recover any virtual machine',
    ];

    /** @var array<string, string> */
    public const PORTAL_PERMISSIONS = [
        'customer.view' => 'See the customer and its contacts',
        'customer.update' => 'Change the customer profile and contacts',
        'members.view' => 'See the customer\'s users and their roles',
        'members.manage' => 'Change the customer\'s users and their roles',
        'reseller.view' => 'See the reseller',
        'compute.view' => 'See the customer\'s virtual machines',
        'compute.operate' => 'Start, stop and reboot the customer\'s virtual machines',
        'compute.manage' => 'Resize, destroy and recover the customer\'s virtual machines',
        'operations.view' => 'See the status of the customer\'s operations',
    ];

    public const OWNER = 'owner';

    /** @var array<string, list<string>> staff role => permissions */
    public const STAFF_ROLES = [
        self::OWNER => ['admin.access', 'staff.view', 'staff.manage', 'portal_users.view', 'portal_users.manage', 'customers.view', 'customers.manage', 'connections.view', 'connections.manage', 'inventory.view', 'inventory.sync', 'resellers.view', 'resellers.manage', 'catalog.view', 'catalog.manage', 'compute.view', 'compute.manage'],
        'admin' => ['admin.access', 'staff.view', 'staff.manage', 'portal_users.view', 'portal_users.manage', 'customers.view', 'customers.manage', 'connections.view', 'connections.manage', 'inventory.view', 'inventory.sync', 'resellers.view', 'resellers.manage', 'catalog.view', 'catalog.manage', 'compute.view', 'compute.manage'],
        'operator' => ['admin.access', 'portal_users.view', 'customers.view', 'connections.view', 'inventory.view', 'inventory.sync', 'resellers.view', 'catalog.view', 'catalog.manage', 'compute.view', 'compute.manage'],
        'support_agent' => ['admin.access', 'portal_users.view', 'customers.view', 'resellers.view', 'catalog.view', 'compute.view'],
        'read_only' => ['admin.access', 'staff.view', 'portal_users.view', 'customers.view', 'connections.view', 'inventory.view', 'resellers.view', 'catalog.view', 'compute.view'],
    ];

    /** @var array<string, list<string>> portal role => permissions within one customer (team = customer id) */
    public const PORTAL_ROLES = [
        'customer_owner' => ['customer.view', 'customer.update', 'members.view', 'members.manage', 'compute.view', 'compute.operate', 'compute.manage', 'operations.view'],
        'customer_admin' => ['customer.view', 'customer.update', 'members.view', 'members.manage', 'compute.view', 'compute.operate', 'compute.manage', 'operations.view'],
        'customer_member' => ['customer.view', 'members.view', 'compute.view', 'compute.operate', 'operations.view'],
        'customer_billing' => ['customer.view'],
    ];

    /**
     * Reseller role => permissions it gives over the reseller and EVERY customer it owns (team = reseller id).
     *
     * @var array<string, list<string>>
     */
    public const RESELLER_ROLES = [
        'reseller_admin' => ['reseller.view', 'customer.view', 'customer.update', 'members.view', 'members.manage', 'compute.view', 'compute.operate', 'compute.manage', 'operations.view'],
        'reseller_agent' => ['reseller.view', 'customer.view', 'members.view', 'compute.view', 'compute.operate', 'operations.view'],
    ];

    public static function isStaffPermission(string $name): bool
    {
        return array_key_exists($name, self::STAFF_PERMISSIONS);
    }

    public static function isPortalPermission(string $name): bool
    {
        return array_key_exists($name, self::PORTAL_PERMISSIONS);
    }

    /** @return array<string, string> role => label, for forms */
    public static function staffRoleOptions(): array
    {
        return self::labels(self::STAFF_ROLES);
    }

    /** @return array<string, string> */
    public static function portalRoleOptions(): array
    {
        return self::labels(self::PORTAL_ROLES);
    }

    /** @return array<string, string> */
    public static function resellerRoleOptions(): array
    {
        return self::labels(self::RESELLER_ROLES);
    }

    /**
     * @param  array<string, list<string>>  $roles
     * @return array<string, string>
     */
    private static function labels(array $roles): array
    {
        $labels = [];
        foreach (array_keys($roles) as $role) {
            $labels[$role] = ucfirst(str_replace('_', ' ', $role));
        }

        return $labels;
    }
}
