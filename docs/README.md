# Cloud Platform — documentation index

Product brand: **Jeev Cloud** by default, white-label per installation and tenant. These documents use the code
names Cloud Platform, CloudBill and Cloud AI on purpose (ADR-0025).

Phase 0 output (architecture and technical design). Status: **approved 2026-11-28** — all ADRs accepted, open questions decided, roadmap refinements P-1…P-7 approved.
Root rules: [`../CLAUDE.md`](../CLAUDE.md).

## Labels used in every document

| Label | Meaning |
|---|---|
| **[Confirmed]** | Stated in `CLAUDE.md`, the Phase 0 brief, or the CloudBill contract/OpenAPI document. |
| **[Recommended]** | Our proposed decision. Becomes binding when the ADR is accepted. |
| **[Provisional]** | An assumption we work with until it is verified. Never presented as production behaviour. |
| **[Open]** | A question for the product owner, listed in [OPEN_QUESTIONS.md](OPEN_QUESTIONS.md). |

## Product

- [PRODUCT_OVERVIEW.md](PRODUCT_OVERVIEW.md) — who it is for, what it does, what it is not.
- [PRODUCT_REQUIREMENTS.md](PRODUCT_REQUIREMENTS.md) — requirements by capability, with source.
- [DEVELOPMENT_ROADMAP.md](DEVELOPMENT_ROADMAP.md) — 25 phases, dependencies, approved refinements.
- [OPEN_QUESTIONS.md](OPEN_QUESTIONS.md) — every unresolved decision in one place.
- [PRODUCT_GAP_ANALYSIS.md](PRODUCT_GAP_ANALYSIS.md) — post-Phase-10 audit: implemented, partial, missing (proposed).
- [PHASE_PROMPTS.md](PHASE_PROMPTS.md) — prompts for every remaining phase, incl. 10A and 14A (proposed).
- [FRONTEND_DESIGN_SYSTEM.md](FRONTEND_DESIGN_SYSTEM.md) — portal design system (proposed).
- [WHITE_LABEL_AND_TENANT_BRANDING.md](WHITE_LABEL_AND_TENANT_BRANDING.md) — branding levels, theme runtime (proposed).
- [CUSTOMER_ONBOARDING_AND_PAYMENT_FLOW.md](CUSTOMER_ONBOARDING_AND_PAYMENT_FLOW.md) — self-service journey, billing model, payments (proposed).

## Architecture

- [SYSTEM_ARCHITECTURE.md](SYSTEM_ARCHITECTURE.md) — context, containers, request paths, Cloud AI readiness.
- [MODULE_BOUNDARIES.md](MODULE_BOUNDARIES.md) — modules, ownership, allowed dependencies.
- [MULTI_TENANCY.md](MULTI_TENANCY.md) — installation, tenant, resellers, customers, identities.
- [PROVIDER_ADAPTERS.md](PROVIDER_ADAPTERS.md) — connections, capabilities, adapters, CloudStack.
- [RESOURCE_LIFECYCLE.md](RESOURCE_LIFECYCLE.md) — resources, operations, provisioning, import.
- [CLOUDBILL_INTEGRATION.md](CLOUDBILL_INTEGRATION.md) — mappings, registration, usage, webhooks, enforcement.
- [COMMERCIAL_CAPABILITIES.md](COMMERCIAL_CAPABILITIES.md) — white-label, email, ticketing, licensing, customer API.
- [DATABASE_DESIGN.md](DATABASE_DESIGN.md) — conceptual ERDs and conventions (not final schemas).
- [API_STANDARDS.md](API_STANDARDS.md) — REST conventions for `/api/v1`.
- [SECURITY.md](SECURITY.md) — isolation, credentials, authz, webhooks, audit.
- [RELIABILITY.md](RELIABILITY.md) — idempotency, outbox, queues, reconciliation.
- [PRODUCTION_DEPLOYMENT.md](PRODUCTION_DEPLOYMENT.md) — Compose, installation, upgrades, backup, monitoring.

## Development

- [CODING_STANDARDS.md](CODING_STANDARDS.md)
- [TESTING_STRATEGY.md](TESTING_STRATEGY.md)
- [PHASE_TRACKING.md](PHASE_TRACKING.md)

## Decisions

- [adr/](adr/README.md) — Architectural Decision Records.

## External references

- CloudBill handoff: `~/Herd/cloud-bill/docs/CLOUD_PLATFORM_HANDOFF.md`
- CloudBill contract: `~/Herd/cloud-bill/docs/INTEGRATION_CONTRACT_V1.md`, `API_STANDARDS.md`
- CloudBill OpenAPI (source of truth): `http://cloud-bill.test/docs/api` (JSON `/docs/api.json`, 240 paths, inspected 2026-11-27)
