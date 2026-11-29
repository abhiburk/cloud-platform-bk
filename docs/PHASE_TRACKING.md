# Phase tracking

Updated only when work is actually complete (C §22 step 7). Status: ⬜ not started · 🟡 in progress · 🔵 in review ·
✅ done · ⏸ deferred.

| Phase | Scope | Status | Notes |
|---|---|---|---|
| 0 | Architecture and technical design | ✅ done | Approved 2026-11-28: ADRs 0001–0019 accepted, [open questions](OPEN_QUESTIONS.md) decided (Q-04 → spatie/laravel-permission), roadmap refinements P-1…P-7 approved. No application code. |
| 1 | Project foundation | ✅ done | CI green on `main` incl. Docker smoke test (2026-11-28). Structure aligned with CloudBill (ADR-0020). |
| 2 | Tenancy, identity and access control | 🔵 in review | Implemented 2026-11-28 (see Phase 2 section). Local checks green; GitHub CI paused during development, Docker smoke test not re-run since the first-owner licence fix. |
| 3 | Multi-provider connection framework | 🔵 in review | Implemented 2026-11-28 (see Phase 3 section). No provider type installed until Phase 4. |
| 4 | Apache CloudStack adapter and API client | 🔵 in review | Implemented 2026-11-28 (see Phase 4 section); mocked HTTP only, live lab still needed (Q-09) |
| 5 | Infrastructure discovery and inventory | 🔵 in review | Implemented 2026-11-28 (see Phase 5 section) |
| 6 | Customer and reseller management | 🔵 in review | Implemented 2026-11-28 (see Phase 6 section) |
| 7 | Infrastructure catalog and technical offerings | 🔵 in review | Implemented 2026-11-28 (see Phase 7 section) |
| 8 | Compute management | 🔵 in review | Implemented 2026-11-28 (see Phase 8 section); mocked CloudStack only (Q-09) |
| 9 | Storage and networking | 🔵 in review | Implemented 2026-11-28 (see Phase 9 section); mocked CloudStack only (Q-09) |
| 10 | Provisioning and order orchestration | 🔵 in review | Implemented 2026-11-28 (see Phase 10 section); CloudBill calls not implemented (Phase 14) |
| 10A | Design system, portal foundation, account basics (supplementary) | 🔵 in review | Implemented 2026-11-28 (see Phase 10A section); shadcn default Neutral theme, sidebar-07 layout, login-02 auth screens (Q-31) |
| 11 | Resource lifecycle and automation | 🔵 in review | Implemented 2026-11-29 (see Phase 11 section) |
| 12 | Existing resource import and migration | ⏸ deferred | Owner 2026-11-29: plan after the other phases; not a priority now. Discovered resources stay `discovered` with billing `pending_decision` until then (Lifecycle → Activate can adopt single resources) |
| 13 | Usage collection and normalisation | 🔵 in review | Implemented 2026-11-30 (see Phase 13 section) |
| 14 | CloudBill integration | 🔵 in review | Implemented 2026-11-30 (see Phase 14 section); Q-16 provisional, Q-17/Q-10 open in CloudBill |
| 14A | Self-service onboarding (re-scoped v2) | 🟨 | Backend, Provider Admin and portal screens done 2026-12-01 (ADR-0039; CloudBill contract v1.1, ADR-0041); owner review of the running screens pending |
| 15 | Billing enforcement execution | 🔵 in review | Implemented 2026-11-30 (see Phase 15 section) |
| 16 | Customer portal and white-label experience | 🔵 in review | Implemented 2026-11-30 (see Phase 16 section) |
| 17 | Customer notifications and email templates | 🔵 in review | Implemented 2026-11-30 (see Phase 17 section) |
| 18 | Native ticketing and customer support | 🔵 in review | Implemented 2026-11-30 (see Phase 18 section) |
| 19 | Administration, monitoring and operations | 🔵 in review | Implemented 2026-11-30 (see Phase 19 section) |
| 20 | API, integrations and security enhancements | 🔵 in review | Implemented 2026-11-30 (see Phase 20 section) |
| 21 | Reseller capabilities expansion | ⬜ | |
| 22 | CMP licensing management | ⬜ | Q-01 |
| 23 | Installation, deployment and upgrade system | ⬜ | |
| 24 | Commercial and production readiness | ⬜ | |

## Phase 0 deliverables

| Deliverable | File | Status |
|---|---|---|
| Product vision | PRODUCT_OVERVIEW.md | approved |
| Product requirements | PRODUCT_REQUIREMENTS.md | approved |
| Development roadmap | DEVELOPMENT_ROADMAP.md | approved, refinements applied |
| Open questions | OPEN_QUESTIONS.md | approved |
| System architecture + diagrams | SYSTEM_ARCHITECTURE.md | approved |
| Module boundaries | MODULE_BOUNDARIES.md | approved |
| Tenancy | MULTI_TENANCY.md | approved |
| Provider adapters | PROVIDER_ADAPTERS.md | approved |
| Resources, provisioning, import | RESOURCE_LIFECYCLE.md | approved |
| CloudBill integration | CLOUDBILL_INTEGRATION.md | approved |
| Commercial capabilities | COMMERCIAL_CAPABILITIES.md | approved |
| Database design (conceptual) | DATABASE_DESIGN.md | approved |
| API standards | API_STANDARDS.md | approved |
| Security | SECURITY.md | approved |
| Reliability | RELIABILITY.md | approved |
| Deployment | PRODUCTION_DEPLOYMENT.md | approved |
| Coding standards | CODING_STANDARDS.md | approved |
| Testing strategy | TESTING_STRATEGY.md | approved |
| ADRs 0001–0019 | adr/ | accepted |

## Phase 1 — project foundation (2026-11-28)

| Area | Delivered |
|---|---|
| Backend | Laravel 13.44, PHP ^8.4.1; PostgreSQL (UTC sessions), Redis (DBs 3–5); CloudBill-style modules (`modules/Shared`, `modules/Identity`; ADR-0020) |
| Shared kernel (P-2) | RFC 9457 errors, `X-Request-Id`, idempotency middleware, outbox + relay + delivery job, webhook inbox, append-only audit log with secret redaction |
| API | `/api/v1` index, JSON-only errors, rate limit, Sanctum (tokens; SPA guard set in Phase 2), CORS off (same origin), Scramble docs at `/docs/api` |
| Provider Admin | Filament 5 at `/admin`, `staff` guard, `staff_users`, `cloud-platform:staff:create`, login audited |
| Queues / scheduler | Horizon with the queues from reliability-architecture §3; scheduler heartbeat, outbox relay, Horizon snapshot, failed-job pruning |
| Health | `/up` liveness; `/ready` checks database, Redis, Horizon, scheduler heartbeat (503 when any fails) |
| Portal | Vue 3.5 + TS 5.9 + Vite 8 + Router 5 + Tailwind 4; typed client from OpenAPI, problem handling, central error banner, layout, 404 |
| Quality | Pest 5 (+ arch tests), Larastan level max, Pint; Vitest, ESLint + oxlint, Prettier, vue-tsc |
| Deploy (P-7) | `deploy/` Dockerfile (app, web targets), Caddy, Compose for staging/production |
| CI | GitHub Actions: backend, frontend, Docker build + smoke test |

Left for Phase 2 at the time (delivered there): tenants and `tenant_id` on kernel tables, portal users and the Sanctum
SPA guard, MFA, roles (spatie/laravel-permission).

## Phase 2 — tenancy, identity and access control (2026-11-28)

| Area | Delivered |
|---|---|
| Platform | `installations` (single row), `tenants`, `tenant_domains` (verified, unique case-insensitive); tenant from verified hostname (`ResolveTenantFromHost` on web, api, Filament); `TenantContext` in Laravel Context (logs, queued jobs); `cloud-platform:install` |
| Isolation | `BelongsToTenant` / `TenantModel`: queries fail closed without context, rows cannot be created for or moved to another tenant; composite FKs (memberships); `tenant_id` on idempotency keys, outbox, inbox, audit |
| Identity | Staff (tenant, status, mandatory TOTP MFA), portal users (Sanctum session + tokens), memberships; spatie/laravel-permission with teams (tenant / customer); `PermissionCatalog` + `cloud-platform:permissions:sync`; `Authorizer` as `Gate::before`; last-owner guard; login audit and throttling |
| Customers | Minimal `customers`; `GET /api/v1/customers`, `/customers/{id}` (404 outside memberships); `CustomerAccess`, `CustomerScoped` contracts |
| Licensing | `Entitlements` gate; development licence (never in production) / unlicensed (blocks new users); user limit checked on create and re-enable |
| API | `POST /auth/login`, `/auth/logout`, `GET /me`, `GET /portal/config`; CloudBill cursor envelope (`CursorPage`) |
| Provider Admin | Staff, Portal users (+ customer access manager), Customers screens; policies per role; Horizon/API docs need `admin.access` |
| Portal | Login page (CSRF cookie flow), session, route guard, sign-out, customers list, tenant name from `/portal/config` |
| Tests | 85 backend (tenant resolution, fail-closed scope, cross-tenant/-customer, tokens, roles, MFA, admin access, install, licence), 11 frontend |

Not in Phase 2: portal MFA, password reset, email invitations, resellers, staff MFA reset, custom roles.

## Phase 3 — multi-provider connection framework (2026-11-28)

| Area | Delivered |
|---|---|
| Module | `ProviderConnections` (layer 3): `provider_connections`, `connection_capabilities`, `connection_health_checks` |
| Contracts | `ProviderAdapter` + capability interfaces (discovery, compute, storage, networking, usage, async operations), `ProviderAdapters` registry, 25 provider-neutral DTOs/enums, `Capability` enum tied to interfaces |
| Errors | `ProviderUnavailable`, `ProviderAuthFailed`, `ProviderRejected`, `ProviderNotFound`, `OutcomeUnknown`, `CapabilityNotSupported` (422) |
| Registry | Config-driven provider types; adapter per connection with its own settings |
| Credentials | Own AES-256-GCM key, rotation + re-encrypt command, never serialised / logged / audited |
| Health | Per-connection checks (scheduled + on change), circuit breaker (degraded → unreachable), auth_failed, history |
| Admin | Provider connections screen (dynamic credential/setting fields, test now, rotate credentials, disable/enable, capabilities, health history); `connections.view` / `connections.manage` |
| Tests | 124 backend (incl. 38 new): multiple same-type connections, isolation, credentials, health, capabilities, admin, provider-independence architecture test |

Not in Phase 3: CloudStack (Phase 4), regions/zones tables (Phase 5), per-connection rate limiting (Phase 4), manual capability narrowing.

## Phase 4 — Apache CloudStack adapter and API client (2026-11-28)

| Area | Delivered |
|---|---|
| Client | `CloudStackClient`: signed (v3, expiring) requests per connection, timeouts, TLS option, JSON parsing, per-connection request limiter |
| Errors | Auth (401/511) separate from network failures; rate limits (429 + Retry-After, new `ProviderRateLimited`); API error codes; wrong-URL / proxy answers; write timeouts → `OutcomeUnknown` |
| Adapter | `CloudStackAdapter` (type `cloudstack`): definition (keys, timeout, rate, TLS), `testConnection` via `listCapabilities` with version policy (≥ 4.18, tested ≤ 4.20), `operations.async` via `queryAsyncJobResult` keeping job ids |
| Secrets | Never in messages, previous exceptions, logs, health history (tests) |
| Tests | 149 backend (25 new, mocked HTTP; signing checked against the CloudStack documentation example) |

Not in Phase 4: inventory synchronisation, provisioning, live CloudStack test suite (needs a lab, Q-09).

## Phase 5 — infrastructure discovery and inventory (2026-11-28)

| Area | Delivered |
|---|---|
| Contracts | `InventoryKind` (13 kinds + region), `InventoryItemData`/`InventoryPage`, `DiscoversInfrastructure` (paged), `DiscoversResources` split off (Phase 12), `ConnectionDirectory` |
| CloudStack | Documented list commands per kind, state normalisation, paging by `count`, synthetic region, template/ISO merge across zones; limiter paces instead of failing |
| Inventory module | `inventory_items` (ADR-0021), `inventory_sync_runs` (one running per connection, DB-enforced; abandoned runs recovered), `inventory_sync_states` (last success, failures, next retry) |
| Synchronisation | Repeatable upsert by provider id; parents resolved within the run; missing → removed after 3 complete runs, restored on return; kinds not read completely are never reconciled; provider loss stops the run with retry (1 / 5 / 15 min); scheduled hourly + manual |
| Admin | Inventory (filter by connection, kind, status, missing/removed; detail with provider details), Synchronisation runs (per-kind results), connection list: Sync inventory, Inventory link, last synced; `inventory.view` / `inventory.sync` |
| Tests | 174 backend (25 new) incl. CloudStack discovery against mocked HTTP |

Not in Phase 5: customer resources (VMs, volumes, IPs) — Phase 12; manual reconciliation actions (findings resolve themselves on the next complete run).

## Phase 6 — customer and reseller management (2026-11-28)

| Area | Delivered |
|---|---|
| Customers | Profile (type, legal name, own reference — never a CloudBill id, contact data, internal notes), status active / suspended (reason) / closed (final), contacts with one primary, reseller ownership; licence limit `customers` |
| Resellers | Records (one level), status, customers assignment; no financial attributes |
| Access | Reseller memberships + roles (team = reseller); Authorizer: direct membership or owning active reseller; suspended = read-only, closed = unreachable; tokens limited |
| Provider accounts | `provider_accounts` (Inventory): discovered account → customer, one customer per account, one account per customer and connection |
| History | Every customer/reseller change audited on the subject (`customer.*`, `reseller.*`), shown as History |
| Portal API | `PATCH /customers/{id}`, contacts CRUD, `GET /customers/{id}/members`, `GET /resellers`, `/resellers/{id}`; `/me` lists reseller memberships |
| Admin | Customers (profile, ownership, suspend/reactivate/close, Contacts, Users, Provider accounts, History, view page), Resellers (Customers, Users, History), Portal users → Reseller access; `resellers.view` / `resellers.manage` |
| Tests | 203 backend (29 new) |

Not in Phase 6: customer/reseller self-service user invitations (needs email, Phase 17/21), CloudBill customer link (Phase 14).
Layer change: Licensing moved to layer 1 (it depends on Shared only; Customers uses its gate).

## Phase 7 — infrastructure catalog and technical offerings (2026-11-28)

| Area | Delivered |
|---|---|
| Catalog module (layer 5) | `locations` (one discovered zone each, same connection, DB-enforced), `technical_offerings` (compute: vCPU/RAM/root disk; storage: size; public IP; network; VPC; status draft/published/retired; CloudBill service/offering codes), `offering_availabilities` (location + provider item of the location's connection) |
| Validation | Per availability, against its connection: location active, connection enabled, capability supported (new `network.vpc`), zone present, provider item of the right kind/zone, present and available, spec match (or customizable); re-run on change and after every inventory sync (`InventorySynchronized` event) |
| Advertising | Published offerings only at active locations with a valid availability on a connection that accepts work; `GET /api/v1/catalog/locations`, `/catalog/offerings` (no prices, no provider internals) |
| Admin | Locations (connection → zone), Technical offerings (category-specific spec, CloudBill codes, publish/retire, Availability tab with provider item, validation results, re-check); `catalog.view` / `catalog.manage` |
| Tests | 219 backend (16 new) |

CloudStack offerings validate as "does not support compute.instances" until the Phase 8 adapter implements compute
(by design: never advertise what cannot be provisioned). Images/templates per location arrive with Phase 8.

## Phase 8 — compute management (2026-11-28)

| Area | Delivered |
|---|---|
| Operation framework (P-1, ADR-0022) | Operations module: `operations` + `operation_events`, one active operation per resource (partial unique index → 409), states pending/submitted/in_progress/verifying/succeeded/failed, DB lease per worker, retries only before the provider accepted (3 attempts, rate-limit aware), provider job polling, 30 min timeout → verification against the resource, unknown outcome → verify (never resubmit), sweeper every minute, audit `operation.requested/succeeded/failed` |
| Resources | `resources` table (Inventory): VMs per connection with zone, owner from the explicit provider account mapping (re-assigned on map/unmap), lifecycle/management/billing (`pending_decision`) states, missing → deleted after 3 complete syncs; discovered during inventory sync when the connection supports `discovery.resources` |
| Contracts | `ManagesCompute` gains `describeInstance`, `recoverInstance`; provisioning split into `ProvisionsInstances` / `compute.provision` (Phase 10, catalog compute check uses it); new `compute.recover`; `ResourceState` gains `transitioning`, `destroyed` |
| CloudStack | VM discovery and lifecycle (see PROVIDER_ADAPTERS.md §6) |
| Compute | Start, stop (force), reboot, resize (published catalog size at the machine's location; stopped-only on CloudStack), destroy (recoverable), recover; state, connection and capability checks before queueing |
| Portal API | `GET /compute/instances`, `/compute/instances/{id}`, `/{id}/operations`, `/{id}/sizes`, `POST /{id}/actions` (202 + operation, `Idempotency-Key`), `GET /operations/{id}` (state + history). Portal permissions `compute.view`, `compute.operate` (start/stop/reboot), `compute.manage` (resize/destroy/recover), `operations.view` added to customer and reseller roles |
| Admin | Compute → Virtual machines (state, owner, provider details, actions, operations tab) and Operations (job, attempts, error, request, history); staff `compute.view` / `compute.manage` |
| Tests | 232 backend (13 new): ownership and isolation, missing/removal, idempotent replay, provider job tracking, duplicate refusal, unknown outcome verification, retries and rejection, permissions/state/constraint checks, resize/destroy/recover, cross-tenant, Filament, sweeper, CloudStack mapping and commands |

Not in Phase 8: provisioning (10), console access, image/template per location (10), portal screens (UI design input
pending, P-4), live CloudStack lab (Q-09). CloudStack offerings now validate as "does not support compute.provision".

## Phase 9 — storage and networking (2026-11-28)

| Area | Delivered |
|---|---|
| Resource actions (ADR-0023) | Registry in Operations: per action capability, allowed states (with constraints), structural availability, portal/staff permission, input and ownership checks; only supported actions are listed or accepted. Compute moved onto it. |
| Resources | New types `storage.backup`, `network.vpc`, `network.interface`; state `available`; parent links (volume → VM, snapshot → volume, backup → VM, tier → VPC, IP → network/VPC, rule → IP, NIC → VM) on the same connection; owners inherited for rules and NICs; created resources recorded on the operation (`result_resource_id`) |
| Storage | Attach (own machine, same location), detach, grow, delete (detached data volumes), delete snapshots, back up (machines with a backup offering), restore (stopped machine); staff: create volume, take snapshot |
| Networking | Firewall rules on own public IPs (protocol/ports/CIDRs validated; not on VPC IPs where the provider uses ACLs), add/remove NICs on own networks (default NIC protected), delete networks/VPCs, release IPs (not source NAT); staff: create VPC, network (incl. VPC tier), allocate public IP |
| CloudStack | All of the above (see PROVIDER_ADAPTERS.md §6); backups only when `listBackupOfferings` has an offering |
| Portal API | `GET /resources` (`type`, `parent_id`), `/resources/{id}` (with `actions`), `POST /resources/{id}/actions` (202, `Idempotency-Key`), `/resources/{id}/operations`; instances also list `actions`. Permissions `storage.view/manage`, `network.view/manage` (portal and staff) |
| Admin | Compute → Storage & networking (type filter, owner, parent, provider details, actions, operations; Create volume / VPC / network / Allocate public IP) |
| Tests | 245 backend (13 new) |

Not in Phase 9: customer self-service creation (Phase 10 orders), network ACLs, port forwarding / static NAT / load
balancers, backup schedules and backup offering assignment, portal screens (UI input pending), live CloudStack lab (Q-09).
Catalog storage/network/VPC/public IP offerings on CloudStack now validate as supported (capabilities exist).

## Phase 10 — provisioning and order orchestration (2026-11-28)

| Area | Delivered |
|---|---|
| Orders (ADR-0024) | Orchestration module: `orders` + `order_events`; one resource per order; checks at placement and again before provisioning (customer eligibility, permission, location → connection + zone, offering published and valid, capability, zone usable, provider account mapped, licence limit, parameters); statuses received / awaiting_preauthorization / provisioning / completed / failed / rejected / cancelled; lease, sweeper, audit |
| Provisioners | compute (image + optional own network; hostname from the order), storage (custom or fixed size), network (incl. VPC tier), vpc (CIDR), public_ip (own network or VPC), each one tracked create operation |
| Retry & compensation | Retries before provider acceptance; unknown outcomes matched to exactly one new resource in the customer's account (never resubmitted); retry of failed orders (after unknown outcome: staff only); preauthorisation released on failure/cancel; lost events settled by the sweeper; resources appearing later linked to their order |
| Billing hooks | Billing module (contract only, provisional): policies none / register / preauthorize (price/credit check) / existing_subscription per tenant (default none) with per-offering override; registrations one per resource via outbox; pending while no billing engine is connected, re-queued hourly; provisioning never waits for or is undone by registration |
| Catalog | Images (offered templates, ready in the zone), offering billing workflow fields, `GET /catalog/images?location=` |
| CloudStack | `deployVirtualMachine`; `compute.provision` supported, so compute offerings now validate |
| Portal API | `POST /orders` (202, `Idempotency-Key`), `GET /orders`, `/orders/{id}` (status, billing, operation, resource, history), `POST /orders/{id}/cancel`, `/retry`; permissions `orders.view`, `orders.create` (owners/admins), staff `orders.view`, `orders.manage`, `billing.manage` |
| Admin | Compute → Orders (history, billing registration, retry/cancel, Place order for customer, Billing workflow defaults), Catalog → Images, offering billing workflow; Phase 9 direct create forms replaced by staff orders |
| Tests | 257 backend (12 new); all pass except the health check needing a running Redis (environment) |

Not in Phase 10: CloudBill calls (Phase 14), multi-item orders, quotas beyond the licence limit, SSH keys / user data /
passwords for machines, wallet holds (Q-10), portal screens (UI input pending), live CloudStack lab (Q-09).

## Phase 10A — design system, portal foundation and account basics (2026-11-28)

| Area | Delivered |
|---|---|
| Design system (ADR-0026) | shadcn-vue on Reka UI with its default theme, base colour Neutral, unmodified (Q-31); sidebar-07 block as the layout; `@lucide/vue`, `vue-sonner` toasts, `vue-i18n` (English), `@vueuse/core` colour mode; Filament neutral unless a brand colour is configured |
| Theme runtime (ADR-0027) | `GET /portal/config` → `theme` (`primary`, `default_mode`) validated server-side and again in the browser (`#rrggbb` only); optional installation colour `CLOUD_PLATFORM_BRAND_PRIMARY_COLOR` (empty = Neutral) |
| Shells and components | App shell (sidebar with customer switcher, Create menu, theme toggle, user menu, verify-email and error banners), auth shell; `StatusBadge`, `PageHeader`, `EmptyState`, `ErrorState`, `TableSkeleton`, `KeyValueList`, `ResourceActions` (only backend-listed actions, inputs, confirmations, type-the-name for destroy/delete, idempotent), `OperationTracker` |
| Portal screens | Dashboard, virtual machines (list, detail with volumes/NICs/history, actions, resize), volumes/snapshots/backups, networking (networks, VPCs, IPs, firewall rules), any resource detail with children and history, create flow for all five categories, orders (list, detail with live status, retry/cancel), account (profile, time zone, password, organisation, contacts, team) |
| Account basics (C-1, C-3) | Password reset, staff invitations (set your password; Provider Admin "Send invitation", invite on create), email verification, profile (name, locale, timezone), password change; tenant-scoped single-use tokens (`portal_user_tokens`); `email_verified_at`, `locale`, `timezone` on portal users |
| Mail foundation (ADR-0029) | Branded layout (brand name/logo/credit), `TransactionalMail` through the outbox with encrypted payloads, `email_deliveries` log, links on the tenant's verified domain (`PortalUrls`) |
| Tests | 265 backend (5 new account tests + brand), 21 frontend (StatusBadge, ResourceActions, theme guard, reset/invitation view, login, guard); production build 142 KB gzip initial JS; Chromium smoke run of every screen in light, dark and mobile |

Not in 10A: command search (⌘K), development component gallery, charts (Phase 13), tenant branding admin (16), portal
MFA and onboarding (14A), cursor pagination in tables (lists are capped server-side).

## Phase 11 — resource lifecycle and automation (2026-11-29)

| Area | Delivered |
|---|---|
| Lifecycle (ADR-0030) | Lifecycle module: activate, deactivate, suspend (machines powered off, remembering power state), restore (starts only machines that were running), terminate (destroy/delete/release by type); `lifecycle_requests` requested → pending → completed/failed, one open per resource; resource state changes only on the provider's confirmation; optional scheduled execution with cancel |
| Safeguards | Validated transitions; terminate needs the exact name and a reason; delete protection (customers and staff) blocks destroy/delete/release/remove and termination; customers cannot act on suspended, terminated or released resources; automation hooks may veto |
| History | `resource_events`: observed provider changes and disappearances from synchronisation, lifecycle steps, drift, schedule runs, protection changes, provisioning; portal Activity tab and Provider Admin History tab |
| Drift & reconciliation | After every synchronisation (and `cloud-platform:lifecycle:detect-drift`): running-while-suspended (auto powered off, configurable), present-after-termination, missing-while-managed; drifts clear when resolved; Provider Admin → Drift with acknowledge |
| Schedules | start/stop/reboot/backup on cron + time zone (≥ 15 min), creator's permission checked, each occurrence claimed once, skipped when not possible; portal Schedules tab, Provider Admin tab; `cloud-platform:lifecycle:run` every minute |
| Quotas | Per customer and category, enforced by the order planner (orders in progress count); `GET /customers/{id}/quotas`; Provider Admin → Customer → Quotas |
| Admin | Lifecycle buttons on machines and resources (valid transitions only), bulk suspend/restore, service/management/protection columns |
| API | `GET /resources/{id}/history`, `PUT /resources/{id}/protection`, schedules CRUD; resources/instances expose `service_state`, `managed`, `termination_protection` |
| Tests | 276 backend (11 new), 26 frontend |

Not in Phase 11: CloudBill policy evaluation (by design; enforcement executes directives in 15), lifecycle policies such
as auto-delete after N days (left out until a provider asks; schedules and hooks cover automation), customer-initiated
termination of the account.

## Phase 13 — usage collection and normalisation (2026-11-30)

| Area | Delivered |
|---|---|
| Usage module (ADR-0031) | `usage_collection_runs` (batches with counts and failed days, one running per connection), `usage_collection_states` (final watermark, backoff), `usage_raw_records` (provider originals, stored once), `usage_records` (normalised, versioned), `usage_gaps` |
| Normalisation | Canonical meters and lossless units (hour, GiB-hour, byte, count), decimal strings via bcmath, dimensions (offering, template, cpu, memory), resource and customer association, deterministic event ids |
| Reliability | Duplicates dropped; corrections as new versions superseding (and keeping) the previous; lookback re-reads late data; days final only after the settle period; failed days stop the watermark and are retried with backoff; malformed quantities kept out |
| Reconciliation | Late resource association, delivery readiness following billing decisions (delivered untouched), gap detection for machines without allocated hours on settled days |
| Billing readiness | `delivery_status` pending / held / not_billable / delivered / failed; `UsageFeed` for Phase 14 (pending, mark delivered/failed); no monetary values anywhere |
| CloudStack | Usage Server (`listUsageRecords`) mapping; capability from `listUsageTypes` |
| Portal | Usage tab on machines and resources (daily totals per meter, shadcn-vue bar chart); `GET /resources/{id}/usage` |
| Admin | Usage → Collection runs (Collect now), Usage records (versions, readiness, provider original) |
| Tests | 287 backend (11 new), 28 frontend |

Not in Phase 13: usage alerts/thresholds (moved to Phase 17 with notifications), delivery to CloudBill (Phase 14),
customer-wide usage summaries across resources (Phase 16 UX pass).

## Phase 14 — CloudBill integration (2026-11-30)

| Area | Delivered |
|---|---|
| Contract inspection | CloudBill integration contract v1 + live OpenAPI; live check against running CloudBill with a temporary key (revoked): health, resource types, register + replay, suspend, refused event, usage batch with rejection, inventory sync, terminate, lookups — all as documented |
| Contracts (ADR-0032) | Generic `BillingProvider` (register, lifecycle events, usage, reconcile, resource types, health, webhooks) and `BillingDirectory` (customers, billing accounts, offerings); Billing moved to layer 6 |
| CloudBill adapter | HTTP client (bearer key, Idempotency-Key, X-Request-Id, RFC 9457 → try-later / refused), registration with adopt-on-conflict, events, usage batches, inventory syncs, preauthorisation (price/credit check), health |
| Configuration | Per-tenant address, encrypted key and webhook secret, meter codes; remote and bundled identical (`deploy/compose.cloudbill-bundled.yml`) |
| Mappings | Explicit customer links (link verified / create with external id), billing account for credit checks, offering check, resource ↔ billable resource |
| Sync | State-based resource sync every 10 min (suspended / resumed / terminated with real time), usage delivery with corrections as deltas, daily reconciliation and health |
| Failure handling | Provisioned resources never undone; registration waits (with reason) for link/connection, retried; refusals marked failed / out_of_sync and shown; outages heal from state |
| Webhooks | `POST /webhooks/cloudbill`: signature over raw body, rotation, 5-min window, inbox dedupe, stale-version guard, tenant from host |
| Admin | Billing → Resource sync (connection, health, webhooks, meter codes, sync/reconcile now, retry), Reconciliations, Usage deliveries; customer Billing actions; offering "Check in CloudBill" |
| Tests | 310 backend (23 new: adapter contract, sync, usage, webhooks, links, admin), 28 frontend |

Not in Phase 14: subscriptions (Q-17, CloudBill row 11), wallet holds (Q-10), `updated` events for plan changes,
enforcement execution (Phase 15), portal billing views (Phase 16).

## Phase 15 — billing enforcement execution (2026-11-30)

| Area | Delivered |
|---|---|
| Reception (ADR-0033) | Signed webhooks hand over the directive id only; polling every minute; directive always read from CloudBill and acted on only while open |
| Security | Signature + 5-minute window + inbox replay protection (ADR-0032); mapping only through billing registrations and customer links; terminate only when allowed by the installation and approved in CloudBill; restrict/lift_restriction rejected as unsupported |
| Idempotency | One row per directive, attempts claimed on CloudBill's retry_count, one target per resource (DB-enforced) |
| Execution | suspend / resume / terminate as lifecycle requests (source `policy`): tracked operations, provider confirmation, history, audit; resume only undoes billing's own suspensions |
| Acknowledgement | accepted → in_progress → completed / failed / rejected from real outcomes; partial failures listed; final acknowledgement retried until delivered; billing_state updated so the state sync does not repeat it |
| Admin | Billing → Enforcement (directives, per-resource outcome, "Check billing now") |
| Tests | 321 backend (11 new), 28 frontend |

Not in Phase 15: restriction (needs an order block per customer), CloudBill's `adapter` execution mode, customer
notifications about suspension (Phase 17).

## Phase 16 — customer portal and white-label experience (2026-11-30)

| Area | Delivered |
|---|---|
| Branding (ADR-0034) | `tenant_branding`, `tenant_assets`; shadcn base colour, contrast-checked primary (OKLCH tokens, dark variant), radius, self-hosted font, theme mode + switch, login block login-01…04, headline/text, logos (light/dark), favicon, login image, navigation and dashboard order/visibility, support and legal; Provider Admin → Portal branding |
| Runtime | `/portal/config` with ETag/304, validated tokens applied as one style element, pre-paint cache, favicon and title, `%VITE_APP_NAME%` in index.html (no hard-coded brand) |
| Domains | Caddy on-demand TLS for verified tenant domains (`/internal/tls-ask`) |
| Portal | Configurable sidebar (tenant order × permissions), service catalog, billing (invoices, PDFs, wallet — verbatim from CloudBill), team (invite, roles, remove), notifications (bell + page), support page, dashboard widgets (resources, usage, orders, billing, support), legal footer, branded sign-in |
| API | Members store/update/destroy, notifications, customer billing + invoice PDF, customer usage summary, portal assets |
| Security | Images re-encoded (no SVG), tokens re-validated client-side, https-only links, assets per host, owner rules and last-owner guard, `billing.view` / `branding.manage` permissions, hiding ≠ authorising |
| Tests | 333 backend (14 new), 33 frontend (4 new); browser check of branded sign-in in light/dark |

Not in Phase 16: per-locale texts and label renaming (Q-37), secondary/accent colours, catalog prices (quote per
offering), reseller branding (Q-36), email branding (Phase 17), ticketing (Phase 18).

## Phase 17 — customer notifications and email templates (2026-11-30)

| Area | Delivered |
|---|---|
| Notifications module (ADR-0035) | Layer 4; `CustomerNotifier` (portal + email per preference), `TemplatedMail`; in-portal notifications moved here |
| Templates | Welcome, verification, password reset, provisioning success/failure, lifecycle, usage alert, ticket created/replied/resolved, announcement; tenant subject/HTML/sender/on-off; reset to default; live sandboxed preview; test email |
| Security | `{{ variable }}` only from approved lists, escaped values, allow-list HTML sanitiser on save and send, no code or expressions, sender domain check, account emails always on |
| Delivery | Rendered at queue time, encrypted in the outbox, retried; `email_deliveries` with category/customer/sender/status/attempts/error; admin history with "Send again" |
| Preferences | Per user and category (portal/email), portal Account → Notifications |
| Usage alerts | Monthly thresholds per meter (portal), evaluated after collection, once per month |
| Announcements | Staff drafts sent once to all or selected customers |
| CloudBill boundary | No financial templates; `notification.requested` relayed unchanged in tenant branding for linked accounts |
| Tests | 343 backend (10 new), 34 frontend (1 new) |

Not in Phase 17: per-locale templates (Q-37), SMS/push channels, ticket emails being sent (Phase 18).

## Phase 18 — native ticketing and customer support (2026-11-30)

| Area | Delivered |
|---|---|
| Helpdesk module (ADR-0036) | Departments, categories with routing, SLA policies, business hours, tickets, public/internal messages, attachments, linked resources, ticket history, knowledge base |
| Customers (portal) | Open tickets (category, priority, description, resources, attachments), list active/closed, conversation, reply with attachments, resolve, reopen within the window, help centre search and articles |
| Staff (Provider Admin) | Ticket list (filters: status, priority, department, mine, SLA missed; badge), workspace: customer info, conversation with internal notes marked, history, reply, internal note, assign department/agent, priority/status, linked resources, resolve; attachment downloads |
| SLA | Response/resolution targets per priority and department, business-hours calendar, breach marking, escalation, auto-close, SLA report |
| Security | Customer-scoped visibility, internal notes and staff events never serialised to customers (tested), attachments by content type allow-list, size/count limits, scanner hook, authorised private downloads |
| Notifications | ticket.created/replied/resolved to customers (portal + email per preference); department and assignee emails for new tickets, replies, reopen, SLA misses |
| Tests | 354 backend (11 new), 36 frontend (2 new) |

Not in Phase 18: email-to-ticket (Q-24), SLA pause while awaiting the customer, holidays, canned replies, ticket webhooks (Phase 20).

## Phase 19 — administration, monitoring and operations (2026-11-30)

| Area | Delivered |
|---|---|
| Dashboard (ADR-0037) | System status and maintenance facts, "Needs attention" with explanations and links, per-connection health table |
| Operations screens | Queues and failed jobs (safe retry / discard), outbox (send again), inbound webhooks (process again), audit log (filters, masked changes), operational report per area and period |
| Notifications | Staff notification bell; each new failure (connections, operations, syncs, usage, billing, enforcement, outbox, webhooks, jobs) once |
| Safety | Redactor on all errors and audit data; payloads never shown; tenant-scoped reads; retries only where idempotent, audited |
| Existing screens | Connections, inventory and sync history, customers, resellers, resources, orders, operations, usage, billing sync, enforcement, email deliveries (Phases 3–18) |
| Tests | 362 backend (8 new), 36 frontend |

Not in Phase 19: import batch monitoring (Phase 12 deferred), external alert channels and metrics export.

## Phase 20 — API, integrations and security enhancements (2026-11-30)

| Area | Delivered |
|---|---|
| API (ADR-0038) | Public API reference and integration guide (API_GUIDE.md); customer-scoped API keys (permissions ⊆ user's, expiry, revoke, hashed, shown once, `cpk_` prefix); per-key rate limit; request log per key; `API-Version` header and versioning policy |
| Webhooks | Webhooks module: endpoints per customer, event subscriptions (exact, group, all), HMAC-signed deliveries with timestamp and event id, retries over 24 h, auto-disable, delivery history, redeliver, test, secret rotation, SSRF protection; staff delivery overview |
| Security | Portal MFA (TOTP + recovery codes), MFA sign-in step, session tracking and revocation (portal and staff), sensitive-action confirmation, SSO foundation (contract, identity links, state-checked callback), `security.*` audit events, permission review |
| Cloud AI readiness (P-6) | Operation webhooks, scoped keys, confirmation step |
| Tests | 373 backend (11 new), 39 frontend (3 new) |

Not in Phase 20: concrete SSO providers and their per-tenant settings, staff API keys, delegated identity token
exchange for Cloud AI.
