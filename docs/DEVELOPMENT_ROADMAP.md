# Development roadmap

The approved 25-phase roadmap (C §21) is the baseline. Below: what each phase delivers, what it depends on, and
**refinements P-1…P-7, approved by the owner on 2026-11-28**.

## 1. Phases and dependencies

| # | Phase | Delivers (summary) | Hard dependencies |
|---|---|---|---|
| 0 | Architecture and technical design | This document set, ADRs | — |
| 1 | Project foundation | `backend/` Laravel 13 + Filament 5 + Horizon + Scramble + Pest/Pint/Larastan; `frontend/` Vue 3 + TS + Vite + lint/test + typed client generation; module loader; shared kernel (problem errors, request id, idempotency keys, outbox/inbox tables + relay, audit log); `.env.testing`; CI; minimal `deploy/` Compose | 0 |
| 2 | Tenancy, identity and access | Installation/tenant/domains, host resolution, staff + portal users, roles/permissions, MFA, Sanctum SPA + tokens, policies, isolation test harness | 1 |
| 3 | Multi-provider connection framework | Connections, encrypted credentials, adapter registry and contracts, capabilities, health checks, circuit breaker, regions/zones model | 2 |
| 4 | CloudStack adapter and API client | Signed client, async job polling, topology, accounts, error mapping, contract test suite, fixtures | 3 |
| 5 | Discovery and inventory | Resources model, sync runs and findings, drift handling, provider accounts | 4 |
| 6 | Customer and reseller management | Customers, resellers (v1 shape), memberships, customer ↔ provider account mapping | 2 (5 for account mapping) |
| 7 | Catalog and technical offerings | Locations, technical offerings, availability per zone, templates; billing link field (validated in 14) | 5 |
| 8 | Compute management | **Operation framework first (P-1)**: operation model, state machine, worker, sweeper; then VM actions, console access, VM API + basic portal screens (P-4) | 7 |
| 9 | Storage and networking | Volumes, snapshots, backups, networks, NICs, IPs, VPCs, firewall | 8 |
| 10 | Provisioning and order orchestration | Orders, multi-step workflows and preauthorisation hook on top of the Phase 8 operation framework | 8 |
| 11 | Lifecycle and automation | Schedules, policies, bulk actions | 10 |
| 12 | Import and migration | Batches, ownership verification, billing decision (decision recorded; registration executes once 14 exists) | 5, 6, 10 |
| 13 | Usage collection and normalisation | Collection runs, normalised records, meter map, gap detection (delivery executes in 14) | 5 |
| 14 | CloudBill integration | Adapter, typed client, mappings, registration, events, usage delivery, webhooks inbox, preauth modes, reconciliation | 6, 7, 10, 12, 13 + CloudBill Q-16/Q-17 |
| 15 | Enforcement execution | Directive intake, action mapping, operations, acknowledgements, polling fallback | 14 |
| 16 | Customer portal and white-label | Branding, domains/TLS, portal UX for all features, billing views | 2, 8–15 |
| 17 | Notifications and email templates | Sandboxed templates, sender config, delivery log | 2, 16 (branding) |
| 18 | Ticketing and support | Helpdesk module, KB | 6, 17 |
| 19 | Administration, monitoring, operations | Ops screens, alerts, metrics | most |
| 20 | API, integrations, security | Customer tokens UX, outbound webhooks, rate-limit config, Cloud AI readiness | 16 |
| 21 | Reseller expansion | Reseller portal area, limits, offering visibility | 6, 16 |
| 22 | Licensing | Licensing client, entitlements, grace | 2 (+ control plane, Q-01) |
| 23 | Installation, deployment, upgrade | Installer, preflight, backup/restore tooling, upgrade procedure, bundled CloudBill | all functional |
| 24 | Commercial and production readiness | Hardening, load tests, security review, docs, release | all |


```mermaid
flowchart LR
  P0-->P1-->P2-->P3-->P4-->P5
  P2-->P6
  P5-->P7
  P7-->P8-->P10
  P8-->P9
  P10-->P11
  P5-->P12
  P6-->P12
  P10-->P12
  P5-->P13
  P12-->P14
  P13-->P14
  P6-->P14
  P14-->P15
  P15-->P16
  P9-->P16
  P16-->P17-->P18
  P16-->P20
  P16-->P21
  P2-->P22
  P16-->P19
  P19-->P23-->P24
```

## 2. Approved refinements (2026-11-28)

| ID | Proposal | Why |
|---|---|---|
| **P-1** | Build the **operation framework** (operation model, state machine, worker, sweeper) at the start of Phase 8 rather than waiting for Phase 10; Phase 10 then adds orders, workflows and preauthorisation on top. Alternative: swap 8/9 after 10. | Every compute/storage action is an operation; building actions first would mean rework or a throwaway path. |
| **P-2** | Phase 1 includes the **shared reliability kernel** (idempotency keys, outbox/inbox tables + relay, audit log, request id) as infrastructure with no business use yet. | Every later phase needs them; adding them later means retrofitting. Not "future features" — plumbing. |
| **P-3** | Phase 3 introduces the **`Entitlements` contract** with an explicit "development licence" implementation (clearly labelled, config-gated, never usable in production builds); Phase 22 replaces it with the real client. | Connection/user/resource limits are checked from Phase 3 on; one gate from the start avoids scattering checks later. |
| **P-4** | **Portal incremental**: Phase 1 sets up the frontend toolchain, Phase 2 delivers portal login + branding bootstrap, and phases 8–15 each ship their API **and** a basic portal screen; Phase 16 is the full UX and white-label pass. | Otherwise APIs from phases 8–15 have no real consumer for months; e2e flows can't be tested. |
| **P-5** | Phase 14 starts with a **CloudBill contract confirmation step** (Q-16, Q-17, Q-10) against the running CloudBill and, if needed, generic CloudBill API additions done in the CloudBill repo. | Two documented gaps in CloudBill's resource resolution; better found before building on them. |
| **P-6** | Cloud AI readiness work (delegated identity, operation webhooks, confirmation tokens) is explicitly part of **Phase 20**; correlation ids from Phase 1; operation API from Phase 10. | Required by the Cloud AI decision; no AI code. |
| **P-7** | Minimal Docker Compose (`deploy/`) in Phase 1 for staging only; the installation experience stays in Phase 23. | Catch container issues early without building an installer. |

## 3. What does not change

Phase numbering and order. P-1 moves the operation framework from Phase 10 into the start of Phase 8. No future adapters (OpenStack, VMware, Proxmox) and no Cloud
AI implementation without approval.
