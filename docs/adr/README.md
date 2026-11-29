# Architectural Decision Records

Format: Context → Decision → Consequences. Status `Proposed` until the owner approves; then `Accepted`. Superseding needs a new ADR.

| ADR | Title | Status |
|---|---|---|
| [0001](0001-modular-monolith-with-business-modules.md) | Modular monolith with business modules | Accepted (2026-11-28) |
| [0002](0002-one-repository-with-backend-and-frontend.md) | One repository with `backend/` and `frontend/` | Accepted (2026-11-27) |
| [0003](0003-filament-provider-admin-and-same-origin-vue-customer-portal.md) | Filament Provider Admin and same-origin Vue Customer Portal | Accepted (2026-11-28) |
| [0004](0004-one-provider-organisation-per-installation-tenant-aware-schema.md) | One provider organisation per installation, tenant-aware schema | Accepted (2026-11-28) |
| [0005](0005-separate-staff-and-portal-identities.md) | Separate staff and portal identities | Accepted (2026-11-28) |
| [0006](0006-capability-aware-provider-adapters-bound-per-connection.md) | Capability-aware provider adapters bound per connection | Accepted (2026-11-28) |
| [0007](0007-resource-identity-and-three-independent-state-axes.md) | Resource identity and three independent state axes | Accepted (2026-11-28) |
| [0008](0008-operations-as-tracked-asynchronous-state-machines.md) | Operations as tracked asynchronous state machines | Accepted (2026-11-28) |
| [0009](0009-transactional-outbox-and-webhook-inbox.md) | Transactional outbox and webhook inbox | Accepted (2026-11-28) |
| [0010](0010-billing-through-a-billingprovider-contract-with-a-cloudbill-adapter.md) | Billing through a BillingProvider contract with a CloudBill adapter | Accepted (2026-11-28) |
| [0011](0011-configurable-billing-preauthorisation.md) | Configurable billing preauthorisation | Accepted (2026-11-28) |
| [0012](0012-discovery-adoption-and-billing-decision-are-separate-steps.md) | Discovery, adoption and billing decision are separate steps | Accepted (2026-11-28) |
| [0013](0013-usage-normalised-with-deterministic-event-ids.md) | Usage normalised with deterministic event ids | Accepted (2026-11-28) |
| [0014](0014-white-label-through-verified-domain-resolution-and-runtime-configuration.md) | White-label through verified-domain resolution and runtime configuration | Accepted (2026-11-28) |
| [0015](0015-sandboxed-email-templates-no-blade.md) | Sandboxed email templates, no Blade | Accepted (2026-11-28) |
| [0016](0016-licensing-client-with-signed-entitlements-and-grace-period.md) | Licensing client with signed entitlements and grace period | Accepted (2026-11-28) |
| [0017](0017-docker-compose-for-deployments-herd-locally.md) | Docker Compose for deployments, Herd locally | Accepted (2026-11-28) |
| [0018](0018-api-conventions-aligned-with-cloudbill-openapi-via-scramble.md) | API conventions aligned with CloudBill; OpenAPI via Scramble | Accepted (2026-11-28) |
| [0019](0019-cloud-ai-readiness-without-ai-code.md) | Cloud AI readiness without AI code | Accepted (2026-11-28) |
| [0020](0020-module-layout-aligned-with-cloudbill.md) | Module layout aligned with CloudBill | Accepted (2026-11-28) |
| [0021](0021-generic-infrastructure-inventory.md) | Generic infrastructure inventory per connection | Accepted (2026-11-28) |
| [0022](0022-tracked-operations-and-compute-resources.md) | Tracked operations and compute resources | Accepted (2026-11-28) |
| [0023](0023-resource-action-registry-and-staff-only-billable-creation.md) | Resource action registry and staff-only billable creation | Accepted (2026-11-28) |
| [0024](0024-orders-provisioning-and-billing-hooks.md) | Orders, provisioning orchestration and billing hooks | Accepted (2026-11-28) |
| [0025](0025-generic-code-names-configurable-brand.md) | Generic code names, configurable product brand | Accepted (2026-11-28) |
| [0026](0026-portal-design-system-shadcn-vue.md) | Portal design system on shadcn-vue | Accepted (2026-11-28) |
| [0027](0027-tenant-theme-as-validated-tokens.md) | Tenant theme as validated design tokens | Accepted (2026-11-28) |
| [0028](0028-onboarding-in-cmp-money-in-cloudbill.md) | Onboarding in the CMP, money in CloudBill | Accepted (2026-11-28) |
| [0029](0029-cmp-sends-all-customer-email.md) | The CMP sends all customer email with the tenant's branding | Accepted (2026-11-28) |
| [0030](0030-service-lifecycle-drift-and-schedules.md) | Service lifecycle, drift detection and scheduled operations | Accepted (2026-11-29) |
| [0031](0031-usage-collection-and-normalisation.md) | Usage collection and normalisation | Accepted (2026-11-30) |
| [0032](0032-cloudbill-adapter-and-state-based-billing-sync.md) | CloudBill adapter and state-based billing synchronisation | Accepted (2026-11-30) |
| [0033](0033-billing-enforcement-execution.md) | Billing enforcement execution | Accepted (2026-11-30) |
| [0034](0034-customer-portal-experience.md) | Customer portal experience and tenant branding administration | Accepted (2026-11-30) |
| [0035](0035-notifications-and-email-templates.md) | Customer notifications and tenant email templates | Accepted (2026-11-30) |
| [0036](0036-native-helpdesk.md) | Native helpdesk (tickets, SLA, knowledge base) | Accepted (2026-11-30) |
| [0037](0037-operations-monitoring.md) | Provider Admin operations monitoring | Accepted (2026-11-30) |
| [0038](0038-api-keys-webhooks-and-account-security.md) | API keys, customer webhooks and account security | Accepted (2026-11-30) |
| [0039](0039-self-service-onboarding.md) | Self-service onboarding with billing-decided readiness | Accepted (2026-12-01) |
