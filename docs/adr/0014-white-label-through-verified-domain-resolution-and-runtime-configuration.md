# ADR-0014: White-label through verified-domain resolution and runtime configuration

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

C §8: one frontend codebase, provider branding loaded dynamically and trustworthily.

## Decision

`tenant_domains` with ownership verification; Host → tenant on every request; public `GET /api/v1/portal/config` returns brand tokens, assets, nav/dashboard configuration; theming via CSS variables; on-demand TLS only for verified hosts; raster assets only.

## Consequences

No per-customer builds; branding limited to configured sections (no page builder).
