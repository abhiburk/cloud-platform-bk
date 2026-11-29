<?php

declare(strict_types=1);

use Modules\Billing\Infrastructure\CloudBill\CloudBillBillingProvider;
use Modules\ProviderConnections\Infrastructure\CloudStack\CloudStackAdapter;
use Modules\Shared\Infrastructure\Health\DatabaseCheck;
use Modules\Shared\Infrastructure\Health\QueueCheck;
use Modules\Shared\Infrastructure\Health\RedisCheck;
use Modules\Shared\Infrastructure\Health\SchedulerCheck;

/*
| Cloud Platform settings that are not part of a Laravel package config.
| Architecture: docs/API_STANDARDS.md, docs/RELIABILITY.md.
*/

return [

    'errors' => [
        // Base of the RFC 9457 "type" URI; the error code is appended.
        'type_base_url' => env('CLOUD_ERRORS_TYPE_BASE_URL', 'https://docs.cloud-platform.dev/errors'),
    ],

    'idempotency' => [
        'retention_hours' => (int) env('CLOUD_IDEMPOTENCY_RETENTION_HOURS', 24),
        'lock_timeout_seconds' => 5,
    ],

    'outbox' => [
        // topic => class implementing Modules\Shared\Contracts\OutboxHandler. Modules register their topics here.
        'handlers' => [],
        'batch_size' => 100,
        'max_attempts' => 12,
        'backoff_base_seconds' => 30,
        'backoff_cap_seconds' => 3600,
        // A dispatched message is not re-dispatched for this long while its job runs.
        'lease_seconds' => 300,
        'queue' => 'default',
    ],

    // Installed provider types: type => adapter class implementing ProviderConnections\Contracts\ProviderAdapter
    // (docs/PROVIDER_ADAPTERS.md §2). Adding a provider = an adapter folder + one entry here.
    'providers' => [
        'cloudstack' => CloudStackAdapter::class,
    ],

    'credentials' => [
        // Separate from APP_KEY (docs/SECURITY.md §5). Generate: php artisan cloud-platform:credentials:key
        'key' => env('CLOUD_PLATFORM_CREDENTIALS_KEY', ''),
        'previous_keys' => env('CLOUD_PLATFORM_CREDENTIALS_PREVIOUS_KEYS', ''),
    ],

    'connections' => [
        // Consecutive failed health checks after which a connection is unreachable (circuit open).
        'unreachable_after' => 3,
    ],

    'inventory' => [
        // How often each usable connection's infrastructure is synchronised.
        'sync_every_minutes' => 60,
        // Complete runs an item may be missing from the provider before it is flagged removed (never deleted).
        'remove_after_missed' => 3,
        // Attempts (with backoff 1 / 5 / 15 min) when the provider is unavailable.
        'max_attempts' => 3,
        // A run still "running" after this long is treated as abandoned.
        'stale_after_minutes' => 60,
    ],

    // The product brand people see (ADR-0025). APP_NAME is the product name (default "Jeev Cloud"); technical
    // identifiers never derive from it. Tenants override name/logo for their portal and emails (Phase 16).
    'brand' => [
        'logo_url' => env('CLOUD_PLATFORM_BRAND_LOGO_URL'),
        'favicon_url' => env('CLOUD_PLATFORM_BRAND_FAVICON_URL'),
        // Optional primary colour (#rrggbb) over shadcn's default Neutral theme; empty = Neutral as shipped. Tenants
        // choose base colour, primary, radius and style in branding settings (Phase 16).
        'primary_color' => env('CLOUD_PLATFORM_BRAND_PRIMARY_COLOR'),
        'default_theme' => env('CLOUD_PLATFORM_BRAND_DEFAULT_THEME', 'light'),
        // The vendor credit ("Powered by Jeev"). Removing it becomes a licence entitlement in Phase 22.
        'vendor' => 'Jeev',
        'show_powered_by' => (bool) env('CLOUD_PLATFORM_BRAND_SHOW_POWERED_BY', true),
    ],

    'portal' => [
        // Scheme of links into the portal (emails). Production is always https; local Herd sites use http.
        'scheme' => env('CLOUD_PLATFORM_PORTAL_SCHEME', 'https'),
        // Lifetime of one-time account links, in minutes.
        'password_reset_minutes' => 60,
        'invitation_minutes' => 60 * 72,
        'verification_minutes' => 60 * 24,
        // Portal languages (vue-i18n); English only for now (Q-37).
        'locales' => ['en'],
    ],

    'billing' => [
        // The billing engine (ADR-0032). The CloudBill adapter is connected per tenant in Provider Admin → Billing;
        // until then registrations stay pending. Remote or bundled CloudBill differ only in the configured URL.
        'provider' => CloudBillBillingProvider::class,
        // Seconds to wait for CloudBill before treating a call as unavailable (retried later).
        'timeout_seconds' => (int) env('CLOUD_PLATFORM_BILLING_TIMEOUT', 15),
        // How long an order waits for preauthorisation while billing is unreachable before it fails.
        'preauthorization_wait_hours' => 24,
    ],

    'api' => [
        // Requests per minute: signed-in portal users, and each API key on its own.
        'rate_limit' => (int) env('CLOUD_PLATFORM_API_RATE_LIMIT', 120),
        'key_rate_limit' => (int) env('CLOUD_PLATFORM_API_KEY_RATE_LIMIT', 60),
        // /docs/api open to everyone (the public API reference); false = signed-in staff only.
        'public_docs' => (bool) env('CLOUD_PLATFORM_PUBLIC_API_DOCS', true),
        // API key request log retention.
        'log_days' => 30,
    ],

    'webhooks' => [
        // Resolve endpoint names and refuse private addresses (SSRF). Only switch off in isolated test environments.
        'resolve_dns' => (bool) env('CLOUD_PLATFORM_WEBHOOKS_RESOLVE_DNS', true),
    ],

    'sso' => [
        // Identity providers for portal sign-in: key => class implementing Modules\Identity\Contracts\SsoProvider.
        'providers' => [],
        // Link a provider identity to an existing user whose email the provider verified (never creates users).
        'link_by_verified_email' => false,
    ],

    'helpdesk' => [
        // Optional virus scanner for ticket attachments (class implementing Modules\Helpdesk\Contracts\AttachmentScanner, Q-23).
        'scanner' => env('CLOUD_PLATFORM_HELPDESK_SCANNER'),
    ],

    'enforcement' => [
        // Billing may ask for termination (destroys machines, deletes volumes). Off by default: such directives are
        // answered "rejected" and staff terminate after review. Billing must also have recorded an approval.
        'allow_terminate' => (bool) env('CLOUD_PLATFORM_ENFORCEMENT_ALLOW_TERMINATE', false),
    ],

    'lifecycle' => [
        // Power a suspended machine off again when the provider reports it running (the only automatic correction).
        'auto_reconcile' => true,
        // Automation hooks around transitions (class names implementing Modules\Lifecycle\Contracts\LifecycleHook).
        'hooks' => [],
    ],

    'usage' => [
        // First collection of a new connection reaches this many days back.
        'initial_days' => 7,
        // Every run re-reads this many days before the watermark (providers deliver late and correct themselves).
        'lookback_days' => 3,
        // A day becomes final only this long after it ended.
        'settle_hours' => 48,
        // Gap detection looks at this many final days.
        'gap_days' => 7,
    ],

    'operations' => [
        // After this long without a final provider answer, the operation is verified against the resource.
        'timeout_minutes' => 30,
        // Submissions retried while the provider is unreachable (before it accepted the request).
        'max_attempts' => 3,
    ],

    'licensing' => [
        // "development" = everything allowed (never in production). Anything else = unlicensed until Phase 22.
        'driver' => env('CLOUD_PLATFORM_LICENSING_DRIVER', 'unlicensed'),
    ],

    // Shown in Provider Admin (maintenance visibility); set by the release pipeline.
    'version' => env('CLOUD_PLATFORM_VERSION', 'development'),

    'health' => [
        'checks' => [
            DatabaseCheck::class,
            RedisCheck::class,
            QueueCheck::class,
            SchedulerCheck::class,
        ],
        // The scheduler writes a heartbeat every minute; older than this means it is not running.
        'scheduler_max_age_seconds' => 150,
    ],

];
