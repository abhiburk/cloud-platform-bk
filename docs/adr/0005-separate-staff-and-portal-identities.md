# ADR-0005: Separate staff and portal identities

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

Provider staff and customer users have different UIs, lifecycles, MFA rules and permission models.

## Decision

`staff_users` (`staff` guard, tenant-wide roles, mandatory MFA) and `portal_users` (`portal` guard, roles via memberships per customer/reseller). Roles and permissions use **`spatie/laravel-permission`** (owner decision 2026-11-28, Q-04; v8.5 supports Laravel 13) with one guard per identity (`staff`, `portal`). Customer- and reseller-scoped portal roles use the package's **teams** mode, the team being the membership scope; the exact team-key design (customer vs reseller scope) is fixed in Phase 2.

## Consequences

A customer account can never be escalated to staff by a flag. Someone who is both needs two accounts (acceptable).
