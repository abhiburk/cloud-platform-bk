# ADR-0025: Generic code names, configurable product brand

- Status: Accepted (2026-11-28)
- Date: 2026-11-28
- Refines: [ADR-0014](0014-white-label-through-verified-domain-resolution-and-runtime-configuration.md), [ADR-0020](0020-module-layout-aligned-with-cloudbill.md)

## Context

The products are sold under the **Jeev** brand — Jeev Cloud, Jeev Bill, Jeev AI — and are installed on clients'
premises, where each client may white-label them with its own brand.

## Decision

- **Code uses generic names, never the brand.** Cloud Platform (`cloud-platform`), CloudBill / Cloud Bill, Cloud AI
  stay the names of repositories, namespaces, files, config keys (`cloud-platform.*`), artisan commands
  (`cloud-platform:*`), env vars (`CLOUD_PLATFORM_*`), databases, queues, cache/Redis/Horizon prefixes, session
  cookie, permissions, API paths, HTTP header names, webhook names, error codes and outbox topics. A rebrand never
  needs a code change, migration or redeploy, and integrations and operations scripts keep working.
- **The brand is configuration, at two levels.**
  - *Installation*: `APP_NAME` is the product name (default **Jeev Cloud**); `CLOUD_PLATFORM_BRAND_LOGO_URL`,
    `CLOUD_PLATFORM_BRAND_FAVICON_URL`; the vendor credit "Powered by Jeev" (`CLOUD_PLATFORM_BRAND_SHOW_POWERED_BY`).
    Read through `Modules\Shared\Infrastructure\Brand\Brand`; used by the Provider Admin (name, logo, favicon,
    authenticator issuer), the API index, the OpenAPI title and `GET /portal/config` (`product_name`, `logo_url`,
    `powered_by`). Editing it in the Provider Admin arrives with the installer (Phase 23).
  - *Tenant*: each tenant's portal and email branding overrides the installation brand (Phase 16, ADR-0014).
- **No user-facing text hard-codes "Jeev"** or any product name; it goes through `Brand` (backend) or the portal
  config (frontend; `VITE_APP_NAME` is only the fallback before it loads).
- Technical prefixes no longer derive from `APP_NAME` (Laravel's default did), so renaming the product cannot
  invalidate caches, queues or sessions.
- Removing the vendor credit is planned as a licence entitlement (`white_label`, Phase 22).
- Documentation uses the code names (Cloud Platform, CloudBill, Cloud AI) and calls the product "Jeev Cloud by
  default" where the brand matters.

## Consequences

Jeev Bill and Jeev AI follow the same rule in their own repositories. In this repository the billing integration
stays the CloudBill adapter behind the generic billing contract, whatever the client calls its billing product.
