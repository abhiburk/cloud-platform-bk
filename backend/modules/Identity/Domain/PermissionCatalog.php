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
    ];

    /** @var array<string, string> */
    public const PORTAL_PERMISSIONS = [
        'customer.view' => 'See the customer',
    ];

    public const OWNER = 'owner';

    /** @var array<string, list<string>> staff role => permissions */
    public const STAFF_ROLES = [
        self::OWNER => ['admin.access', 'staff.view', 'staff.manage', 'portal_users.view', 'portal_users.manage', 'customers.view', 'customers.manage', 'connections.view', 'connections.manage', 'inventory.view', 'inventory.sync'],
        'admin' => ['admin.access', 'staff.view', 'staff.manage', 'portal_users.view', 'portal_users.manage', 'customers.view', 'customers.manage', 'connections.view', 'connections.manage', 'inventory.view', 'inventory.sync'],
        'operator' => ['admin.access', 'portal_users.view', 'customers.view', 'connections.view', 'inventory.view', 'inventory.sync'],
        'support_agent' => ['admin.access', 'portal_users.view', 'customers.view'],
        'read_only' => ['admin.access', 'staff.view', 'portal_users.view', 'customers.view', 'connections.view', 'inventory.view'],
    ];

    /** @var array<string, list<string>> portal role => permissions within one customer */
    public const PORTAL_ROLES = [
        'customer_owner' => ['customer.view'],
        'customer_admin' => ['customer.view'],
        'customer_member' => ['customer.view'],
        'customer_billing' => ['customer.view'],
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
