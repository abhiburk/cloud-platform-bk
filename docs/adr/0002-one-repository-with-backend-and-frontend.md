# ADR-0002: One repository with `backend/` and `frontend/`

- Status: Accepted (2026-11-27)
- Date: 2026-11-27

## Context

Backend (Laravel + Filament) and Customer Portal (Vue) belong to one product and are released together; API changes and their portal use should land in one commit.

## Decision

Single git repository: `backend/`, `frontend/`, `docs/`, `deploy/`, root `CLAUDE.md`. The frontend never imports backend code; it consumes `/api/v1` through types generated from the OpenAPI document. Locally the backend is linked with `herd link cloud-platform` from `backend/`.

## Consequences

One version, one CI pipeline, atomic changes. Herd needs an explicit link because the Laravel app is not at the repository root.
