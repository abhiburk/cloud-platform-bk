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
        'storage.view' => 'See volumes, snapshots and backups',
        'storage.manage' => 'Create and change volumes, snapshots and backups',
        'network.view' => 'See networks, VPCs, interfaces, public IPs and firewall rules',
        'network.manage' => 'Create and change networks, VPCs, interfaces, public IPs and firewall rules',
        'orders.view' => 'See orders and their provisioning',
        'orders.manage' => 'Place orders on a customer\'s behalf, retry and cancel orders',
        'billing.manage' => 'Manage the billing integration and workflow',
        'branding.manage' => 'Change the portal branding and settings',
        'notifications.manage' => 'Edit email templates, send announcements, see email deliveries',
        'support.view' => 'See support tickets and the knowledge base',
        'support.manage' => 'Reply to tickets, add internal notes, assign and change tickets',
        'support.settings' => 'Configure departments, categories, SLA policies, business hours and the knowledge base',
        'ops.view' => 'See system health, queues, failures, audit logs and operational reports',
        'ops.manage' => 'Retry or discard failed jobs, outbox messages and webhooks',
        'lifecycle.manage' => 'Suspend, restore, terminate, activate and deactivate resources; handle drift; manage schedules and quotas',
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
        'storage.view' => 'See the customer\'s volumes, snapshots and backups',
        'storage.manage' => 'Attach, detach, resize and delete volumes, delete snapshots, back up and restore',
        'network.view' => 'See the customer\'s networks, VPCs, interfaces, public IPs and firewall rules',
        'network.manage' => 'Manage firewall rules and interfaces, delete networks and VPCs, release public IPs',
        'orders.view' => 'See the customer\'s orders',
        'orders.create' => 'Order new resources for the customer, cancel and retry its orders',
        'billing.view' => 'See the customer\'s invoices and balance (from billing)',
        'support.view' => 'See the customer\'s support tickets',
        'support.create' => 'Open, reply to, resolve and reopen the customer\'s support tickets',
        'integrations.manage' => 'Manage the customer\'s webhook endpoints',
    ];

    public const OWNER = 'owner';

    /** The portal role of whoever created or owns a customer. */
    public const CUSTOMER_OWNER = 'customer_owner';

    /** @var array<string, list<string>> staff role => permissions */
    public const STAFF_ROLES = [
        self::OWNER => ['admin.access', 'staff.view', 'staff.manage', 'portal_users.view', 'portal_users.manage', 'customers.view', 'customers.manage', 'connections.view', 'connections.manage', 'inventory.view', 'inventory.sync', 'resellers.view', 'resellers.manage', 'catalog.view', 'catalog.manage', 'compute.view', 'compute.manage', 'storage.view', 'storage.manage', 'network.view', 'network.manage', 'orders.view', 'orders.manage', 'lifecycle.manage', 'billing.manage', 'branding.manage', 'notifications.manage', 'support.view', 'support.manage', 'support.settings', 'ops.view', 'ops.manage'],
        'admin' => ['admin.access', 'staff.view', 'staff.manage', 'portal_users.view', 'portal_users.manage', 'customers.view', 'customers.manage', 'connections.view', 'connections.manage', 'inventory.view', 'inventory.sync', 'resellers.view', 'resellers.manage', 'catalog.view', 'catalog.manage', 'compute.view', 'compute.manage', 'storage.view', 'storage.manage', 'network.view', 'network.manage', 'orders.view', 'orders.manage', 'lifecycle.manage', 'billing.manage', 'branding.manage', 'notifications.manage', 'support.view', 'support.manage', 'support.settings', 'ops.view', 'ops.manage'],
        'operator' => ['admin.access', 'portal_users.view', 'customers.view', 'connections.view', 'inventory.view', 'inventory.sync', 'resellers.view', 'catalog.view', 'catalog.manage', 'compute.view', 'compute.manage', 'storage.view', 'storage.manage', 'network.view', 'network.manage', 'orders.view', 'orders.manage', 'lifecycle.manage', 'support.view', 'ops.view', 'ops.manage'],
        'support_agent' => ['admin.access', 'portal_users.view', 'customers.view', 'resellers.view', 'catalog.view', 'compute.view', 'storage.view', 'network.view', 'orders.view', 'support.view', 'support.manage'],
        'read_only' => ['admin.access', 'staff.view', 'portal_users.view', 'customers.view', 'connections.view', 'inventory.view', 'resellers.view', 'catalog.view', 'compute.view', 'storage.view', 'network.view', 'orders.view', 'support.view', 'ops.view'],
    ];

    /** @var array<string, list<string>> portal role => permissions within one customer (team = customer id) */
    public const PORTAL_ROLES = [
        'customer_owner' => ['customer.view', 'customer.update', 'members.view', 'members.manage', 'compute.view', 'compute.operate', 'compute.manage', 'operations.view', 'storage.view', 'storage.manage', 'network.view', 'network.manage', 'orders.view', 'orders.create', 'billing.view', 'support.view', 'support.create', 'integrations.manage'],
        'customer_admin' => ['customer.view', 'customer.update', 'members.view', 'members.manage', 'compute.view', 'compute.operate', 'compute.manage', 'operations.view', 'storage.view', 'storage.manage', 'network.view', 'network.manage', 'orders.view', 'orders.create', 'billing.view', 'support.view', 'support.create', 'integrations.manage'],
        'customer_member' => ['customer.view', 'members.view', 'compute.view', 'compute.operate', 'operations.view', 'storage.view', 'network.view', 'orders.view', 'support.view', 'support.create'],
        'customer_billing' => ['customer.view', 'orders.view', 'billing.view', 'support.view', 'support.create'],
    ];

    /**
     * Reseller role => permissions it gives over the reseller and EVERY customer it owns (team = reseller id).
     *
     * @var array<string, list<string>>
     */
    public const RESELLER_ROLES = [
        'reseller_admin' => ['reseller.view', 'customer.view', 'customer.update', 'members.view', 'members.manage', 'compute.view', 'compute.operate', 'compute.manage', 'operations.view', 'storage.view', 'storage.manage', 'network.view', 'network.manage', 'orders.view', 'orders.create'],
        'reseller_agent' => ['reseller.view', 'customer.view', 'members.view', 'compute.view', 'compute.operate', 'operations.view', 'storage.view', 'network.view', 'orders.view'],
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
