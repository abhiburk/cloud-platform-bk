# ADR-0028: Onboarding in the CMP, money in CloudBill

- Status: Accepted (2026-11-28, owner)
- Refines: C §5, [ADR-0010](0010-billing-through-a-billingprovider-contract-with-a-cloudbill-adapter.md), [ADR-0011](0011-configurable-billing-preauthorisation.md), Q-05

## Decision

- The CMP owns the self-service journey: registration policy (closed / invitation / open; automatic or manual
  activation), verification, profile, KYC review, terms acceptance, the *requested* billing model and staff
  approval. Customers are `pending` until activated.
- CloudBill owns the *assigned* payment model, currency, credit limit, wallet, payment providers and merchant
  credentials, payment methods (gateway references only) and every payment. The CMP stores no gateway
  credentials and no card data; it starts CloudBill payment requests or hosted links and renders CloudBill's
  `next_action`.
- Billing accounts are created in CloudBill on activation through the outbox (Phase 14 machinery).
- Built in supplementary Phase 14A; payment-method setup waits for CloudBill to confirm a hosted flow (Q-33).

Details: [CUSTOMER_ONBOARDING_AND_PAYMENT_FLOW.md](../CUSTOMER_ONBOARDING_AND_PAYMENT_FLOW.md).
