# ADR-0015: Sandboxed email templates, no Blade

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

C §13: tenant-customised templates must never execute code.

## Decision

Tenant templates use a sandboxed, escaping-by-default engine (Twig sandbox or Mustache-style, final choice Phase 17) with a per-template variable allow-list validated at save time; branded layout wrapper; delivery through queue with a delivery log and retries.

## Consequences

Templates are less powerful than Blade by design.
