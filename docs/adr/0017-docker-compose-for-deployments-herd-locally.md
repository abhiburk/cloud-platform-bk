# ADR-0017: Docker Compose for deployments, Herd locally

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

C §3, §20: Compose deployment; CloudBill's working agreement: no Docker locally.

## Decision

Services `web` (proxy + portal), `app`, `worker` (Horizon), `scheduler`, `postgres`, `redis`; bundled CloudBill as a separate Compose project with its own DB. Local dev with Herd + DBngin. Minimal Compose in Phase 1, full installer in Phase 23.

## Consequences

Two ways to run the app; CI builds images to keep production parity.
