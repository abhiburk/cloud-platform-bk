# ADR-0001: Modular monolith with business modules

- Status: Accepted (2026-11-28); module layout amended by [ADR-0020](0020-module-layout-aligned-with-cloudbill.md)
- Date: 2026-11-27

## Context

The product spans many domains (connections, inventory, provisioning, billing integration, support). Microservices would multiply deployment and consistency problems for a self-hosted product (C §4.1).

## Decision

One Laravel application in `backend/`, code grouped under `modules/<Module>` (namespace `Modules\\`) with explicit contracts, events and application services; adapters in the owning module's `Infrastructure/`; shared kernel in `modules/Shared` (layout per ADR-0020). Module dependency rules are enforced by Pest architecture tests. Module list: [MODULE_BOUNDARIES.md](../MODULE_BOUNDARIES.md).

## Consequences

Simple deployment and transactions across modules; boundaries rely on discipline + architecture tests rather than process isolation. A module can later be extracted because it only talks through contracts.
