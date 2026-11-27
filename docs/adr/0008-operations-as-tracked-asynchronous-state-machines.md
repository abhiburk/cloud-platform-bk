# ADR-0008: Operations as tracked asynchronous state machines

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

Provider operations are often async, can time out after acceptance and must be auditable (C §9, §18).

## Decision

Every infrastructure change is an `operations` row created before any provider call, with states pending → submitted → in_progress → succeeded/failed, plus `verifying` for unknown outcomes resolved by reading provider state. One active mutating operation per resource (partial unique index). Retries are new linked operations. APIs return `202` + operation.

## Consequences

Clear status for users and Cloud AI; more rows and a sweeper job.
