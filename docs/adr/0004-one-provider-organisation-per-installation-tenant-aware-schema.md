# ADR-0004: One provider organisation per installation, tenant-aware schema

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

C §7: self-hosted, one organisation per install, SaaS should remain possible; tenant context only from identity/trusted config.

## Decision

`tenants` table with one row in v1; `tenant_id` NOT NULL on every tenant-owned table; `TenantContext` set from authenticated identity, verified host, webhook endpoint or job payload; global scopes fail closed; composite FKs on critical relations. No RLS, no per-tenant databases in v1.

## Consequences

Small constant cost now; avoids a retrofit for SaaS. Tests must cover isolation even with one tenant.
