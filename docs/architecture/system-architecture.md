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
model names ([CloudBill handoff §1](../../../cloud-bill/docs/CLOUD_PLATFORM_HANDOFF.md)).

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

A **modular monolith**: one Laravel app in `backend/`, code grouped by business module under `app/Modules/`.
Modules expose application services/actions, events and contracts; they never reach into each other's tables. Full
list and dependency rules: [module-boundaries.md](module-boundaries.md).

```
backend/app/
├── Modules/<Module>/        # Models, Actions, Http (controllers, requests, resources), Policies, Jobs, Events, Contracts
├── Adapters/Providers/CloudStack/   # infrastructure adapter, outside the core modules
├── Adapters/Billing/CloudBill/      # billing adapter, outside the core modules
├── Filament/                # Provider Admin panel(s); thin, calls module actions
└── Support/                 # shared kernel: idempotency, outbox/inbox, audit, correlation ids, API errors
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
[cloudbill-integration.md](cloudbill-integration.md).

## 6. Cross-cutting

| Concern | Where |
|---|---|
| Tenancy | [tenancy-architecture.md](tenancy-architecture.md) |
| Provider adapters | [provider-adapter-architecture.md](provider-adapter-architecture.md) |
| Resources, operations, import | [resource-lifecycle-and-import.md](resource-lifecycle-and-import.md) |
| Billing | [cloudbill-integration.md](cloudbill-integration.md) |
| White-label, email, tickets, licensing, customer API | [commercial-capabilities.md](commercial-capabilities.md) |
| Security | [security-architecture.md](security-architecture.md) |
| Reliability | [reliability-architecture.md](reliability-architecture.md) |
| Deployment, monitoring | [deployment-architecture.md](deployment-architecture.md) |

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
