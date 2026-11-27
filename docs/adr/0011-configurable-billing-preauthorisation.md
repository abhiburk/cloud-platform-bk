# ADR-0011: Configurable billing preauthorisation

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

C §11: preauthorisation must be configurable, not universal.

## Decision

Modes per tenant with per-offering override: `none`, `price_check` (`POST /pricing/quotes`), `credit_check` (`GET /billing-accounts/{account}/credit`), `wallet_hold` (holds + capture/release). The CMP acts only on CloudBill's answer. `wallet_hold` stays disabled until Q-10 is answered.

## Consequences

Providers pick their risk level; one more decision point in the order flow.
