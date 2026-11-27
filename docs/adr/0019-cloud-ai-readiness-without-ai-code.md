# ADR-0019: Cloud AI readiness without AI code

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

Cloud AI is a separate future product embedded in the portal UI and calling our API (CLAUDE.md, Cloud AI section).

## Decision

No AI code here. We provide: complete OpenAPI, operation tracking, outbound events, confirmation step for sensitive actions, correlation ids, and (Phase 20) a service credential with delegated user context so every Cloud AI call is authorised as the real user. Tenant/customer/user ids from the AI are never trusted.

## Consequences

Generic features that also serve ordinary API clients; Cloud AI plan stays in its own repository.
