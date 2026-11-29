# Module boundaries [Recommended, ADR-0001]

## Rules

Layout: `backend/modules/<Module>/{Domain,Application,Contracts,Infrastructure,Http,Console,Database}` — see
[CODING_STANDARDS.md](CODING_STANDARDS.md) §1. Public surface of a module: `Contracts/` and `Domain/Events/` only.

1. A module owns its tables. Other modules read them only through the owner's actions, queries or read-only
   Eloquent relations the owner exposes. No module writes another module's tables.
2. Cross-module communication: call the owner's action/service, or react to its domain events. Integration work
   (provider, CloudBill, email, outbound webhooks) goes through the outbox and queues.
3. Modules never import another module's `Infrastructure/` (where adapters live). They depend on contracts in
   `Modules\ProviderConnections\Contracts` and `Modules\Billing\Contracts`; adapters implement them.
4. Filament resources and API controllers are thin: validation (Form Request), authorisation (Policy), call an
   action, return a resource.
5. Dependencies point downward in the table below. A cycle is a design error.

## Layers (enforced)

`tests/Architecture/ModuleBoundariesTest.php` enforces this table: a module may use only strictly lower layers, and only
their `Contracts/` and `Domain/Events/` (Shared is fully public). Keep it in sync with `config/modules.php`.

| Layer | Modules |
|---|---|
| 0 | Shared |
| 1 | Platform, Licensing |
| 2 | Customers |
| 3 | Identity, ProviderConnections |
| 4 | Inventory, Notifications |
| 5 | Catalog, Operations, Usage, Helpdesk |
| 6 | Compute, Storage, Networking, Billing (reads usage), Webhooks |
| 7 | Orchestration, Lifecycle, Onboarding |

Identity sits above Customers because memberships reference customers; Customers checks access through Laravel's
Gate and its own `CustomerAccess` contract, which Identity implements. Later modules are added to the table when built.

## Modules

| # | Module | Owns | Depends on | Phase |
|---|---|---|---|---|
| 0 | **Shared** (`modules/Shared`, the shared kernel) | Idempotency keys, outbox, inbox, audit log, correlation id, API error format, encryption helpers | — | 1 |
| 1 | **Platform** | Installation, tenant, tenant domains, tenant context (host resolution) | Shared | 2 |
| 2 | **Identity** | Staff users, portal users, **memberships** (portal user ↔ customer), roles and permissions (spatie/laravel-permission), API tokens, MFA, the permission gate | Platform, Licensing (contract), Customers (contracts) | 2 |
| 3 | **Licensing** | `Entitlements` gate (Phase 2: development/unlicensed implementations); activation, cached entitlements, usage reports in Phase 22 | Shared | 2, 22 |
| 4 | **ProviderConnections** | Connections, encrypted credentials, capabilities, health, regions, zones, adapter registry, adapter contracts | Platform, Licensing | 3 |
| 5 | **Inventory** | Resources (all types), provider accounts, sync runs, drift | ProviderConnections | 5 |
| 6 | **Customers** | Customers (profile, status, contacts), resellers and ownership; contracts `CustomerAccess`, `CustomerDirectory`, `CustomerScoped`/`ResellerScoped`, `CustomerRef`/`ResellerRef` | Shared, Licensing | 2, 6 |
| 7 | **Catalog** | Locations (customer-facing, one discovered zone each), technical offerings (spec + CloudBill codes, no prices), availability per location with the provider item and validation; advertised catalog API | Inventory (contracts, `InventorySynchronized`), ProviderConnections (contracts) | 7 |
| 8 | **Operations** | Tracked asynchronous operations (state machine, provider job, lease, retries, verification, sweeper, history), handler registry (ADR-0022) | Inventory, ProviderConnections (contracts) | 8 |
| 8 | **Compute** | VM actions as operations (start/stop/reboot/resize/destroy/recover), portal compute API, resize sizes | Operations, Inventory, Catalog, ProviderConnections (contracts) | 8 |
| 9 | **Storage** / **Networking** | Actions and staff creation for volumes, snapshots, backups / networks, VPCs, NICs, public IPs, firewall rules, registered on the Operations resource-action registry (ADR-0023) | Operations, Inventory, Catalog, ProviderConnections (contracts) | 9 |
| 10 | **Orchestration** | Orders (validation, connection/zone selection, status, retry/cancel), provisioning through registered provisioners, billing hooks (ADR-0024) | Operations, Catalog, Customers, Inventory, Billing (contracts), Licensing | 10 |
| 11 | **Lifecycle** | Service lifecycle requests (activate, deactivate, suspend, restore, terminate), delete protection, drift detection and reconciliation, scheduled operations, lifecycle hooks (ADR-0030); billing enforcement execution (ADR-0033) | Operations, Inventory, Customers, Billing (contracts) | 11, 15 |
| 12 | **Import** | Discovery candidates, adoption batches, ownership verification, billing decision per resource | Inventory, Customers, Billing contract | 12 |
| 13 | **Usage** | Collection runs per connection, provider originals, normalised versioned usage (canonical meters/units), deduplication, corrections, gaps, delivery readiness and `UsageFeed` (ADR-0031) | ProviderConnections, Inventory (contracts) | 13 |
| 14 | **Billing** | `BillingProvider`/`BillingDirectory` contracts, billing policies and settings, registrations via outbox (Phase 10); CloudBill adapter, connection, customer links, state-based resource sync, usage delivery, reconciliation, signed webhooks (Phase 14, ADR-0032); enforcement execution (15) | Inventory, Usage, Customers, Platform (contracts), Shared | 10, 14, 15 |
| 15 | **Branding** | Brand settings, assets, portal configuration, navigation/dashboard config | Platform | 16 |
| 16 | **Notifications** | Email templates, sender config, delivery log, in-app notifications | Platform, Branding | 17 |
| 17 | **Helpdesk** (ticketing and knowledge base) | Tickets, messages, attachments, departments, SLA, KB | Customers, Inventory, Notifications | 18 |
| 18 | **Operations** | Health dashboards, job/queue status, system checks, maintenance mode | all (read only) | 19 |
| 19 | **Webhooks** (outbound) | Customer webhook endpoints, subscriptions, deliveries | Shared kernel (outbox) | 20 |
| 20 | **Onboarding** | Self-service sign-up and onboarding journey (derived progress), onboarding settings, terms acceptances; the pending-customer allow-list (ADR-0039) | Identity, Customers, Billing, Platform (contracts) | 14A |

Adapters live in the owning module's `Infrastructure/` layer, as CloudBill keeps its payment gateways inside Payments:
`modules/ProviderConnections/Infrastructure/CloudStack` (phase 4), `modules/Billing/Infrastructure/CloudBill` (phase 14).
Other modules reach them only through those modules' `Contracts/`.

## Ownership boundary with CloudBill [Confirmed]

| Concept | Cloud Platform | CloudBill |
|---|---|---|
| Customer | Operational customer (who may log in, own resources) | Financial customer + billing accounts |
| Offering | Technical offering (template, CPU, RAM, disk, zone) | Service offering + prices per currency/cycle |
| Resource | The real resource and its state | Billable resource (opaque reference to ours) |
| Usage | Measured facts (hours, GB, IOPS) | Rated charges |
| Enforcement | Executes on infrastructure, acknowledges | Decides policy, issues directives |
| Money | Displays what CloudBill returns, verbatim | Everything |

## Where things are explicitly *not*

- No price, tax, discount or currency logic in any module. `Catalog` stores a link to a CloudBill offering code, not a price.
- No CloudStack type in any module. `Inventory` stores `provider_type`-neutral data plus adapter-owned `provider_attributes` (JSONB, display/diagnostics only).
- No licence-server HTTP call outside `Licensing`.
- No CloudBill HTTP call outside `modules/Billing/Infrastructure/CloudBill`.
