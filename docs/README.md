# Cloud Platform — documentation index

Phase 0 output (architecture and technical design). Status: **approved 2026-11-28** — all ADRs accepted, open questions decided, roadmap refinements P-1…P-7 approved.
Root rules: [`../CLAUDE.md`](../CLAUDE.md).

## Labels used in every document

| Label | Meaning |
|---|---|
| **[Confirmed]** | Stated in `CLAUDE.md`, the Phase 0 brief, or the CloudBill contract/OpenAPI document. |
| **[Recommended]** | Our proposed decision. Becomes binding when the ADR is accepted. |
| **[Provisional]** | An assumption we work with until it is verified. Never presented as production behaviour. |
| **[Open]** | A question for the product owner, listed in [open-questions.md](product/open-questions.md). |

## Product

- [product-vision.md](product/product-vision.md) — who it is for, what it does, what it is not.
- [product-requirements.md](product/product-requirements.md) — requirements by capability, with source.
- [development-roadmap.md](product/development-roadmap.md) — 25 phases, dependencies, approved refinements.
- [open-questions.md](product/open-questions.md) — every unresolved decision in one place.

## Architecture

- [system-architecture.md](architecture/system-architecture.md) — context, containers, request paths, Cloud AI readiness.
- [module-boundaries.md](architecture/module-boundaries.md) — modules, ownership, allowed dependencies.
- [tenancy-architecture.md](architecture/tenancy-architecture.md) — installation, tenant, resellers, customers, identities.
- [provider-adapter-architecture.md](architecture/provider-adapter-architecture.md) — connections, capabilities, adapters, CloudStack.
- [resource-lifecycle-and-import.md](architecture/resource-lifecycle-and-import.md) — resources, operations, provisioning, import.
- [cloudbill-integration.md](architecture/cloudbill-integration.md) — mappings, registration, usage, webhooks, enforcement.
- [commercial-capabilities.md](architecture/commercial-capabilities.md) — white-label, email, ticketing, licensing, customer API.
- [database-design.md](architecture/database-design.md) — conceptual ERDs and conventions (not final schemas).
- [api-standards.md](architecture/api-standards.md) — REST conventions for `/api/v1`.
- [security-architecture.md](architecture/security-architecture.md) — isolation, credentials, authz, webhooks, audit.
- [reliability-architecture.md](architecture/reliability-architecture.md) — idempotency, outbox, queues, reconciliation.
- [deployment-architecture.md](architecture/deployment-architecture.md) — Compose, installation, upgrades, backup, monitoring.

## Development

- [coding-standards.md](development/coding-standards.md)
- [testing-strategy.md](development/testing-strategy.md)
- [phase-tracking.md](development/phase-tracking.md)

## Decisions

- [adr/](adr/README.md) — Architectural Decision Records.

## External references

- CloudBill handoff: `~/Herd/cloud-bill/docs/CLOUD_PLATFORM_HANDOFF.md`
- CloudBill contract: `~/Herd/cloud-bill/docs/INTEGRATION_CONTRACT_V1.md`, `API_STANDARDS.md`
- CloudBill OpenAPI (source of truth): `http://cloud-bill.test/docs/api` (JSON `/docs/api.json`, 240 paths, inspected 2026-11-27)
