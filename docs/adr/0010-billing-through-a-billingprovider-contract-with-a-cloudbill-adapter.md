# ADR-0010: Billing through a BillingProvider contract with a CloudBill adapter

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

C §11: dedicated adapter, generic interface, no financial logic in CMP, no invented contracts.

## Decision

Modules depend on billing interfaces; `modules/Billing/Infrastructure/CloudBill` is the only implementation, using a client generated from CloudBill's OpenAPI document. Explicit link tables map customers, billing accounts, subscriptions and resources. Writes via outbox; portal reads pass through with authorisation. Details: [CLOUDBILL_INTEGRATION.md](../CLOUDBILL_INTEGRATION.md).

## Consequences

CloudBill can be remote or bundled with no code difference. CloudBill API gaps are fixed in CloudBill generically.
