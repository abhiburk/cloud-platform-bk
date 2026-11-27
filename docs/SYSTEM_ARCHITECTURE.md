# System architecture

## 1. Context [Confirmed]

```mermaid
flowchart LR
  subgraph people[People]
    Staff[Provider staff]
    Cust[Customer users]
    Res[Reseller staff]
  end
  subgraph cmp[Cloud Platform installation]
    Admin[Provider Admin<br/>Filament]
    Portal[Customer Portal<br/>Vue 3 + TS]
    API[Backend /api/v1<br/>Laravel modular monolith]
    Workers[Queue workers + scheduler]
    DB[(PostgreSQL)]
    Redis[(Redis)]
  end
  Staff --> Admin
  Cust --> Portal
  Res --> Portal
  Portal -->|REST, same origin| API
  Admin --> API
  API --> DB
  API --> Redis
  Workers --> DB
  Workers --> Redis
  Workers -->|adapter| CS1[CloudStack Mumbai]
  Workers -->|adapter| CS2[CloudStack Pune]
  Workers -->|adapter| CSn[Future: OpenStack / Proxmox]
  Workers -->|REST + Idempotency-Key| CB[CloudBill<br/>remote or bundled]
  CB -->|signed webhooks| API
  Workers -->|activate / refresh| LIC[Licensing control plane]
  AI[Cloud AI - future] -.->|authenticated API| API
  AI -.-> CB
  Portal -.->|embedded chat| AI
```

Separate systems, separate databases. Cloud Platform never reads CloudBill's database and CloudBill never knows our
model names ([CloudBill handoff §1](../../cloud-bill/docs/CLOUD_PLATFORM_HANDOFF.md)).

## 2. Containers (one installation) [Recommended, ADR-0017]

| Container | Runs | Notes |
|---|---|---|
| `web` | Reverse proxy; serves the built portal (`frontend/dist`) and proxies `/api`, `/admin`, `/webhooks` to `app` | Same origin for portal and API → cookie auth, no CORS (ADR-0003). TLS for custom domains. |
| `app` | PHP-FPM, Laravel (`backend/`) | API, Filament Provider Admin, webhook receivers. |
| `worker` | Laravel Horizon | All provider, CloudBill, email and webhook work. Never in the request path. |
| `scheduler` | `php artisan schedule:work` | Syncs, reconciliation, outbox sweeps, licence refresh. |
| `postgres` | PostgreSQL | System of record. |
| `redis` | Redis | Queues, cache, rate limits. Never the only guard against duplicates. |

Local development: Herd + DBngin, no Docker (same as CloudBill).

## 3. Backend shape [Recommended, ADR-0001]

A **modular monolith**: one Laravel app in `backend/`, code grouped by business module under `backend/modules/`,
namespace `Modules\` — the same structure as CloudBill (ADR-0020). Modules expose contracts and domain events; their
models, services and infrastructure are internal. Full list and dependency rules: [MODULE_BOUNDARIES.md](MODULE_BOUNDARIES.md).

```
backend/
  modules/<Module>/                  namespace Modules\<Module>\ (same convention as CloudBill, ADR-0020)
    <Module>ServiceProvider.php      extends Shared ModuleServiceProvider; listed in config/modules.php
    Domain/                          Models (Eloquent, internal), Enums, Events (public), Exceptions, value objects
    Application/                     use cases / services, listeners
    Contracts/                       interfaces other modules depend on (public)
    Infrastructure/                  implementations: adapters (CloudStack, CloudBill client), queries, jobs
    Http/                            Controllers (thin), Requests (Form Requests), Resources, routes/api_v1.php
    Console/                         <Name>Command.php
    Database/Migrations/             the module's own migrations
  modules/Shared/                    shared kernel: errors, request id, idempotency, outbox, inbox, audit, health
  app/                               glue only: Providers, Filament (Provider Admin)
  config/cloud-platform.php           product settings; config/modules.php lists module providers
  database/migrations/               framework tables only (queues, tokens)
  tests/Architecture, tests/Feature/<Module>, tests/Unit/<Module>
```

## 4. Two user interfaces, one backend [Confirmed + Recommended, ADR-0003]

| | Provider Admin | Customer Portal |
|---|---|---|
| Tech | Filament 5 inside `backend/` | Vue 3 + TypeScript SPA in `frontend/` |
| Users | Provider staff (`staff_users`) | Customer and reseller users (`portal_users`) |
| Auth | Laravel session, `staff` guard, MFA required | Sanctum SPA cookie session, `portal` guard, MFA optional per tenant |
| Business logic | Calls module actions directly (same process) | Calls `/api/v1` only |
| Branding | Provider's own, light | Fully tenant-branded at runtime |

Both paths end in the **same module actions and policies**, so a rule is enforced once whichever UI is used.

## 5. Main request paths

**Synchronous read** (portal lists VMs): Portal → `GET /api/v1/compute/instances` → tenant + customer scope from
session → policy → Inventory read model in PostgreSQL. No provider call in the request path; data is as fresh as the
last sync/operation.

**Asynchronous change** (customer starts a VM):

```mermaid
sequenceDiagram
  participant P as Portal
  participant A as API
  participant DB as PostgreSQL
  participant W as Worker
  participant CS as CloudStack (connection X)
  P->>A: POST /api/v1/compute/instances/{id}/start (Idempotency-Key)
  A->>A: authz + validation + capability check
  A->>DB: create Operation(pending) + outbox row, one transaction
  A-->>P: 202 {operation}
  W->>DB: claim operation
  W->>CS: startVirtualMachine (adapter, connection X)
  CS-->>W: jobid
  W->>DB: operation in_progress (provider_job_ref)
  loop until final or timeout
    W->>CS: queryAsyncJobResult
  end
  W->>DB: operation succeeded, resource state running, outbox: billing event
  P->>A: GET /api/v1/operations/{id} (poll; push later)
```

**Inbound webhook** (CloudBill enforcement): `POST /webhooks/cloudbill` → verify signature over raw body → insert into
inbox (unique event id) → `2xx` → worker executes via adapter → acknowledge to CloudBill. Details:
[CLOUDBILL_INTEGRATION.md](CLOUDBILL_INTEGRATION.md).

## 6. Cross-cutting

| Concern | Where |
|---|---|
| Tenancy | [MULTI_TENANCY.md](MULTI_TENANCY.md) |
| Provider adapters | [PROVIDER_ADAPTERS.md](PROVIDER_ADAPTERS.md) |
| Resources, operations, import | [RESOURCE_LIFECYCLE.md](RESOURCE_LIFECYCLE.md) |
| Billing | [CLOUDBILL_INTEGRATION.md](CLOUDBILL_INTEGRATION.md) |
| White-label, email, tickets, licensing, customer API | [COMMERCIAL_CAPABILITIES.md](COMMERCIAL_CAPABILITIES.md) |
| Security | [SECURITY.md](SECURITY.md) |
| Reliability | [RELIABILITY.md](RELIABILITY.md) |
| Deployment, monitoring | [PRODUCTION_DEPLOYMENT.md](PRODUCTION_DEPLOYMENT.md) |

## 7. Cloud AI readiness [Confirmed constraint, Recommended content, ADR-0019]

Cloud AI is a separate product. Nothing AI-specific goes into this repository. What we build so Cloud AI can use us
safely later, all of it useful for normal API clients too:

| Need | What Cloud Platform provides | Phase |
|---|---|---|
| Act on behalf of a user | Service credential for Cloud AI + **delegated user context** (token exchange or signed assertion naming the portal user); every call authorised as that user, same policies | 20 |
| Know what it can do | Complete OpenAPI document; capability info per resource/connection in API responses | 1+, 3 |
| Track async work | Every change returns an `operation`; `GET /operations/{id}`; operation events via webhooks | 10, 20 |
| React to events | Outbound webhooks (`resource.*`, `operation.*`, `ticket.*`) | 20 |
| Safety | Sensitive actions (delete, resize, release IP) support a confirmation step; idempotency keys on all creates | 10, 20 |
| Audit | Correlation id (`X-Request-Id`) carried into jobs, provider calls, CloudBill calls; actor recorded as "Cloud AI on behalf of user X" | 1, 20 |

Never accepted from Cloud AI (or anyone): a tenant id, customer id or user id that is not derived from the verified
credential.
