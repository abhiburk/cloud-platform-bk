# Phase tracking

Updated only when work is actually complete (C §22 step 7). Status: ⬜ not started · 🟡 in progress · 🔵 in review ·
✅ done.

| Phase | Scope | Status | Notes |
|---|---|---|---|
| 0 | Architecture and technical design | ✅ done | Approved 2026-11-28: ADRs 0001–0019 accepted, [open questions](../product/open-questions.md) decided (Q-04 → spatie/laravel-permission), roadmap refinements P-1…P-7 approved. No application code. |
| 1 | Project foundation | 🔵 in review | Implemented 2026-11-28 (see Phase 1 section). Done when CI is green on GitHub and the owner accepts. |
| 2 | Tenancy, identity and access control | ⬜ | |
| 3 | Multi-provider connection framework | ⬜ | |
| 4 | Apache CloudStack adapter and API client | ⬜ | Needs lab CloudStack (Q-09) |
| 5 | Infrastructure discovery and inventory | ⬜ | |
| 6 | Customer and reseller management | ⬜ | |
| 7 | Infrastructure catalog and technical offerings | ⬜ | |
| 8 | Compute management | ⬜ | Starts with the operation framework (P-1) |
| 9 | Storage and networking | ⬜ | |
| 10 | Provisioning and order orchestration | ⬜ | |
| 11 | Resource lifecycle and automation | ⬜ | |
| 12 | Existing resource import and migration | ⬜ | |
| 13 | Usage collection and normalization | ⬜ | |
| 14 | CloudBill integration | ⬜ | CloudBill dependencies Q-16, Q-17, Q-10 |
| 15 | Billing enforcement execution | ⬜ | |
| 16 | Customer portal and white-label experience | ⬜ | |
| 17 | Customer notifications and email templates | ⬜ | |
| 18 | Native ticketing and customer support | ⬜ | |
| 19 | Administration, monitoring and operations | ⬜ | |
| 20 | API, integrations and security enhancements | ⬜ | Includes Cloud AI readiness items |
| 21 | Reseller capabilities expansion | ⬜ | |
| 22 | CMP licensing management | ⬜ | Q-01 |
| 23 | Installation, deployment and upgrade system | ⬜ | |
| 24 | Commercial and production readiness | ⬜ | |

## Phase 0 deliverables

| Deliverable | File | Status |
|---|---|---|
| Product vision | product/product-vision.md | approved |
| Product requirements | product/product-requirements.md | approved |
| Development roadmap | product/development-roadmap.md | approved, refinements applied |
| Open questions | product/open-questions.md | approved |
| System architecture + diagrams | architecture/system-architecture.md | approved |
| Module boundaries | architecture/module-boundaries.md | approved |
| Tenancy | architecture/tenancy-architecture.md | approved |
| Provider adapters | architecture/provider-adapter-architecture.md | approved |
| Resources, provisioning, import | architecture/resource-lifecycle-and-import.md | approved |
| CloudBill integration | architecture/cloudbill-integration.md | approved |
| Commercial capabilities | architecture/commercial-capabilities.md | approved |
| Database design (conceptual) | architecture/database-design.md | approved |
| API standards | architecture/api-standards.md | approved |
| Security | architecture/security-architecture.md | approved |
| Reliability | architecture/reliability-architecture.md | approved |
| Deployment | architecture/deployment-architecture.md | approved |
| Coding standards | development/coding-standards.md | approved |
| Testing strategy | development/testing-strategy.md | approved |
| ADRs 0001–0019 | adr/ | accepted |

## Phase 1 — project foundation (2026-11-28)

| Area | Delivered |
|---|---|
| Backend | Laravel 13.44, PHP ^8.4.1; PostgreSQL (UTC sessions), Redis (DBs 3–5); module loader for `app/Modules/*/routes/api_v1.php` and console commands |
| Shared kernel (P-2) | RFC 9457 errors, `X-Request-Id`, idempotency middleware, outbox + relay + delivery job, webhook inbox, append-only audit log with secret redaction |
| API | `/api/v1` index, JSON-only errors, rate limit, Sanctum (tokens; SPA guard set in Phase 2), CORS off (same origin), Scramble docs at `/docs/api` |
| Provider Admin | Filament 5 at `/admin`, `staff` guard, `staff_users`, `cloud:staff:create`, login audited |
| Queues / scheduler | Horizon with the queues from reliability-architecture §3; scheduler heartbeat, outbox relay, Horizon snapshot, failed-job pruning |
| Health | `/up` liveness; `/ready` checks database, Redis, Horizon, scheduler heartbeat (503 when any fails) |
| Portal | Vue 3.5 + TS 5.9 + Vite 8 + Router 5 + Tailwind 4; typed client from OpenAPI, problem handling, central error banner, layout, 404 |
| Quality | Pest 5 (+ arch tests), Larastan level max, Pint; Vitest, ESLint + oxlint, Prettier, vue-tsc |
| Deploy (P-7) | `deploy/` Dockerfile (app, web targets), Caddy, Compose for staging/production |
| CI | GitHub Actions: backend, frontend, Docker build + smoke test |

Deliberately left for Phase 2: tenants and `tenant_id` on kernel tables, portal users and the Sanctum SPA guard,
MFA, roles (spatie/laravel-permission), password reset.
