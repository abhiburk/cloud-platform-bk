# ADR-0003: Filament Provider Admin and same-origin Vue Customer Portal

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

C §3 requires Filament for provider administration and a separate Vue 3 + TS portal over REST, no Inertia. White-label custom domains must work.

## Decision

Provider Admin = Filament panel inside the backend, calling module actions directly. Customer Portal = static SPA served by the `web` proxy on the tenant's domain, with `/api` proxied to the backend on the **same origin**. Portal auth = Sanctum SPA cookie session (`portal` guard) with CSRF; API clients use Sanctum personal access tokens.

## Consequences

No CORS, no tokens in browser storage, custom domains need no per-domain API host. The SPA cannot be hosted on a CDN on a different origin without revisiting this.
