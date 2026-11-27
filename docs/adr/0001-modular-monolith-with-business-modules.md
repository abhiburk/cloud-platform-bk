# ADR-0001: Modular monolith with business modules

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

The product spans many domains (connections, inventory, provisioning, billing integration, support). Microservices would multiply deployment and consistency problems for a self-hosted product (C §4.1).

## Decision

One Laravel application in `backend/`, code grouped under `app/Modules/<Module>` with explicit contracts, events and actions; adapters under `app/Adapters`; shared kernel in `app/Support`. Module dependency rules are enforced by Pest architecture tests. Module list: [module-boundaries.md](../architecture/module-boundaries.md).

## Consequences

Simple deployment and transactions across modules; boundaries rely on discipline + architecture tests rather than process isolation. A module can later be extracted because it only talks through contracts.
