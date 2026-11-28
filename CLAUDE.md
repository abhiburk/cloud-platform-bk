# CLAUDE.md — Cloud Platform

## 1. Project Overview

You are working on **Cloud Platform**, an independent, self-hosted, white-label, multi-provider Cloud Management Platform (CMP).

The platform is designed for:

- Independent cloud infrastructure providers.
- Hosting companies.
- Managed Service Providers (MSPs).
- Smaller and medium-sized data centers.
- Businesses operating their own cloud infrastructure.

The platform enables cloud providers to manage infrastructure, customers, resources, service offerings, provisioning, usage collection, customer experience and billing integration through one unified system.

The initial infrastructure integration is Apache CloudStack.

**Important:** CloudStack is our first infrastructure adapter, not the core domain of the application. The architecture must support multiple provider types and multiple independent connections from the beginning.

This is an independent commercial product. Do not assume access to proprietary code, documentation, intellectual property or internal systems from any previous employer.

---

## 2. Product Vision

Build a commercially viable cloud management platform that a cloud provider can install on its own infrastructure and operate under its own brand.

A provider should eventually be able to:

1. Install Cloud Platform on its own server infrastructure.
2. Activate its commercial license.
3. Configure its organization and branding.
4. Connect multiple cloud infrastructure environments.
5. Manage customers, resellers and infrastructure.
6. Discover and import existing resources.
7. Publish technical services and offerings.
8. Allow customers to order and manage cloud resources.
9. Integrate with CloudBill for billing.
10. Handle customer support tickets and communication.
11. Monitor infrastructure and operational activities.
12. Upgrade and maintain the platform independently.

The product must prioritize reliability, security, extensibility, operational simplicity and maintainability.

Do not attempt to implement the entire product in one development phase.

---

## 3. Technology Stack

Follow this technology direction unless an architectural review identifies a strong reason to change it.

| Component | Technology |
|---|---|
| Backend | PHP 8.4+ |
| Framework | Laravel 13 |
| Database | PostgreSQL |
| Cache and queues | Redis |
| Provider administration | Filament 5 |
| Customer portal | Vue 3 + TypeScript |
| API | Versioned REST API |
| API prefix | `/api/v1` |
| Testing | Pest |
| Deployment | Docker Compose |
| Code quality | Appropriate PHP and frontend static analysis and formatting tools |

### Application structure

- Provider administration must use Filament.
- Customer-facing portal must be a separate Vue 3 + TypeScript application.
- Customer portal must communicate with the backend through REST APIs.
- Do not use Inertia as the primary application architecture.
- Keep backend and frontend responsibilities clearly separated.

### Naming and brand

Products are sold under the **Jeev** brand: **Jeev Cloud** (this product), **Jeev Bill** (CloudBill), **Jeev AI**
(Cloud AI). They are installed on clients' premises and white-labelled, so (ADR-0025):

- Code, files, config keys, commands, env vars, prefixes, permissions, API paths, headers, error codes and docs use
  the **generic code names**: Cloud Platform (`cloud-platform`), CloudBill, Cloud AI. "Jeev" appears only as the
  default brand values in config.
- The product name people see is **configuration**: `APP_NAME` (default "Jeev Cloud"), logo/favicon and the
  "Powered by Jeev" credit, read through `Modules\Shared\Infrastructure\Brand\Brand`; tenants override it for their
  portal and emails (Phase 16). Never hard-code a product name in user-facing text.
- Nothing technical may derive from `APP_NAME`.

The Vue application is the **Customer Portal**. "Cloud Compute Portal" (used in the Cloud AI section) and
"customer portal" refer to the same application. The Filament application is the **Provider Admin**.

### Repository layout

One git repository, two applications (approved 2026-11-27, ADR-0002):

```
cloud-platform/
├── CLAUDE.md      # these rules
├── docs/          # flat UPPER_SNAKE.md docs + docs/adr/, like CloudBill (docs/README.md is the index)
├── backend/       # Laravel: modules/ (CloudBill structure), /api/v1, Filament Provider Admin, queues, scheduler
├── frontend/      # Vue 3 + TypeScript Customer Portal (talks to backend only via /api/v1)
└── deploy/        # Docker Compose and deployment assets
```

- `frontend/` never imports backend code; its API types are generated from the backend's OpenAPI document.
- Local development: Laravel Herd + DBngin (PostgreSQL, Redis), no Docker locally (same as CloudBill). Herd serves
  only top-level folders, so link the backend with `herd link cloud-platform` from inside `backend/`; the portal
  runs on the Vite dev server and proxies `/api` to the backend.
- Docker Compose is for staging and production.

Do not introduce additional frameworks or infrastructure dependencies without justification.

Verify actual framework and package compatibility before selecting or installing dependencies.

---

## 4. Core Architectural Principles

### 4.1 Modular monolith

Start with a modular monolith.

Organize the application into clear business modules with explicit responsibilities and boundaries.

Do not introduce microservices prematurely.

Modules should be independently understandable and maintainable without unnecessary abstraction.

### 4.2 Provider independence

The core application must not depend directly on CloudStack-specific models or APIs.

Use provider adapters and explicit interfaces.

The application should support future integrations such as:

- Apache CloudStack
- OpenStack
- VMware
- Proxmox

Only Apache CloudStack is initially in scope for implementation.

Do not implement future adapters without approval.

### 4.3 API-first architecture

Backend business functionality must be accessible through documented REST APIs where appropriate.

Use:

- Versioned endpoints.
- Form Requests for validation.
- API Resources or consistent response transformers.
- Policies and authorization checks.
- Standardized error responses.
- Appropriate HTTP status codes.
- API authentication and permission controls.

Never place essential business rules exclusively in frontend components.

### 4.4 Configuration over hardcoding

Tenant-specific branding, settings, domains, email configuration, enabled features and portal preferences must be configurable.

Avoid hardcoding provider-specific information throughout the application.

### 4.5 Reliability by design

Critical workflows must account for:

- Duplicate requests.
- Provider API failures.
- Queue failures.
- Network interruptions.
- Partial success.
- Retry operations.
- Reconciliation.
- Asynchronous execution.

Use database constraints and transactions as appropriate.

Do not rely exclusively on Redis locks for financial or critical duplicate prevention.

---

## 5. Domain Ownership and Boundaries

The CMP and CloudBill are independent applications.

Their repositories, databases, credentials, migrations, queues and release lifecycles must remain separate.

### 5.1 Cloud Platform owns

- Provider installation and tenant configuration.
- Provider connections and infrastructure inventory.
- Infrastructure adapters.
- Operational customers and customer users.
- Reseller operational hierarchy.
- Roles and permissions.
- Technical service catalog.
- Provisioning and resource lifecycle.
- Resource import and adoption.
- Usage collection and normalization.
- Customer portal.
- White-label configuration.
- Customer support and ticketing.
- Operational notifications and email templates.
- Infrastructure enforcement execution.
- Provider administration and audit logs.
- CMP product licensing client.

### 5.2 CloudBill owns

CloudBill is a separate billing product. It lives in `~/Herd/cloud-bill` (local URL `http://cloud-bill.test`).

Before any integration work, read `~/Herd/cloud-bill/docs/CLOUD_PLATFORM_HANDOFF.md`, then the documents it lists
(start with `INTEGRATION_CONTRACT_V1.md` and `API_STANDARDS.md`). The OpenAPI document at
`http://cloud-bill.test/docs/api` (JSON: `/docs/api.json`) is the source of truth for endpoints and payloads.
Our integration design is in `docs/CLOUDBILL_INTEGRATION.md`.

It owns:

- Financial customer records and billing profiles.
- Financial service catalog and offerings.
- Pricing and billing cycles.
- Subscriptions.
- Usage rating.
- Wallets and credit limits.
- Accounting ledger.
- Invoices.
- Payments and refunds.
- Taxes and discounts.
- Financial enforcement policies.
- Billing reconciliation.

### 5.3 Strict separation rules

Never:

- Access CloudBill's database directly.
- Create CMP-specific models inside CloudBill.
- Duplicate CloudBill financial calculations.
- Calculate invoice totals in CMP.
- Calculate usage charges in CMP.
- Manage CloudBill wallets or accounting ledgers in CMP.
- Assume CMP and CloudBill customer IDs are identical.
- Assume their tenant identities are identical.

CMP must communicate with CloudBill through its supported API and webhook contracts.

### 5.4 Customer identity mapping

Keep these concepts separate:

1. CMP provider tenant.
2. CMP operational customer.
3. CloudBill billing customer.
4. Infrastructure provider account.
5. Infrastructure resource.

Maintain explicit mappings between systems.

Never infer identity relationships from matching IDs.

---

## 6. Multi-Provider Architecture

A single CMP tenant must support multiple independent provider connections.

For example, a provider may configure:

- CloudStack Mumbai.
- CloudStack Pune.
- CloudStack Nagpur.
- An OpenStack environment in the future.

Each connection must have:

- Provider type.
- Connection name.
- API endpoint.
- Secure credentials.
- Connection status.
- Configuration.
- Capability information.
- Synchronization status.
- Health information.

### Important rules

- Multiple connections of the same provider type must be supported.
- Every resource must retain its originating provider connection.
- Regions and zones must belong to the correct connection.
- Provider failures must be isolated per connection.
- Provisioning and synchronization must identify the correct connection.
- Provider-specific capabilities must be exposed explicitly.
- Never assume every provider supports identical operations.

Use capability-aware adapter contracts rather than forcing all providers into a lowest-common-denominator implementation.

---

## 7. Tenancy and Deployment Model

The initial commercial model is self-hosted deployment on customer-owned infrastructure.

Recommended initial deployment assumption:

- One provider organization per self-hosted installation.
- Tenant-aware application architecture.
- Explicit authorization and tenant boundaries.
- Future SaaS multi-tenancy should remain architecturally possible.

Do not build a complex SaaS control plane unless a phase explicitly requires it.

Never trust an arbitrary `tenant_id` supplied by the frontend or an API caller.

Tenant context must come from authenticated identity and trusted installation configuration.

All tenant-owned data must be appropriately scoped and protected.

---

## 8. White-Label Customer Portal

The customer portal must eventually support provider-specific branding.

Prepare the architecture for:

- Custom domains and subdomains.
- Logos and favicons.
- Brand colors.
- Theme configuration.
- Branded authentication pages.
- Configurable navigation.
- Portal sections and dashboard configuration.
- Company contact information.
- Legal and support links.
- Tenant-specific email branding.

Branding must be loaded dynamically using trusted tenant/domain resolution.

Do not create a separate frontend codebase for each customer.

Initially use configuration-driven customization. Do not build a drag-and-drop page builder unless separately approved.

---

## 9. Infrastructure and Resource Management

The platform will manage infrastructure domains including:

- Compute and virtual machines.
- CPU and memory configurations.
- Storage volumes and disks.
- Snapshots and backups.
- Networks and network interfaces.
- Public IP addresses.
- VPCs.
- Firewall and security capabilities.
- Images and templates.
- Regions and zones.
- Infrastructure offerings.

Use provider adapters for infrastructure operations.

Track resource lifecycle and asynchronous operations.

Do not assume all provider operations are synchronous.

Every important operation must have a clear state, result, error and audit history.

---

## 10. Existing Resource Import and Adoption

The platform must support importing existing infrastructure resources.

Distinguish between:

1. Discovery: Finding existing infrastructure.
2. Import/adoption: Bringing selected resources under CMP management.
3. Billing registration: Registering eligible resources with CloudBill.
4. Non-billable management: Managing resources without charging through CloudBill.
5. Existing billing association: Linking resources to existing billing records.

Import workflows must support:

- Customer mapping.
- Resource ownership verification.
- Existing resource state.
- Batch processing.
- Error tracking.
- Retry.
- Reconciliation.
- Duplicate prevention.

Never automatically start billing for imported resources without an explicit billing decision.

Never create duplicate CloudBill subscriptions or resource registrations.

---

## 11. CloudBill Integration Rules

CloudBill is an independent billing engine.

CMP integration must use a dedicated adapter and a generic billing-provider interface.

The integration must eventually support:

- Remote standalone CloudBill.
- Bundled CloudBill deployment on customer-owned infrastructure.

Both deployment models must use the same supported API and webhook contracts.

### Provisioning workflow

The general resource provisioning sequence is:

1. Customer requests a resource.
2. CMP validates the request.
3. CMP provisions through the correct provider connection.
4. CMP records the actual resource.
5. CMP registers the resource with CloudBill when required.
6. CMP stores the external mapping.
7. CMP reconciles synchronization status.

Billing preauthorization must be configurable, not universally imposed on all provisioning operations.

### Failure handling

If infrastructure provisioning succeeds but CloudBill registration fails:

- Preserve the successfully provisioned infrastructure resource.
- Record billing synchronization as pending or failed.
- Preserve resource mappings.
- Retry safely.
- Expose the operational issue.
- Reconcile when service is restored.

Never falsely report that successful infrastructure provisioning failed just because CloudBill was unavailable.

### Usage

CMP collects and normalizes technical usage facts.

CloudBill calculates financial charges.

Do not calculate prices, taxes, currency conversions or invoice amounts inside CMP.

### Enforcement

CloudBill evaluates billing policies.

CMP executes authenticated infrastructure actions through the correct provider adapter.

Acknowledge actual operation outcomes, not merely request acceptance.

### API contract protection

Do not invent CloudBill production endpoints, payload fields or response structures.

Use the actual CloudBill API specification when available.

Until then, document assumptions explicitly and use clearly labelled provisional contracts and test doubles.

Never present provisional contracts as production integration.

---

## 12. CMP Licensing

Our commercial licensing system is separate from CloudBill.

CloudBill handles our customers' billing. CMP licensing handles our own product entitlements.

The licensing architecture should support:

- License activation.
- Installation registration.
- Trial licenses.
- Subscription expiry.
- Renewal status.
- Feature entitlements.
- Provider connection limits.
- Resource limits.
- User limits.
- License upgrades and downgrades.
- Grace periods.
- License usage reporting.
- Suspension and reactivation.

License validation must be centralized.

Do not scatter direct license-server calls throughout business logic.

Temporary license-server unavailability must not stop existing customer workloads.

Support a configurable grace-period and cached-entitlement strategy.

Do not implement the complete licensing server inside the CMP application unless explicitly approved. The commercial licensing control plane and CMP licensing client must have clearly defined boundaries.

---

## 13. Customer Support and Communication

The long-term product includes native customer support.

Ticketing should eventually support:

- Ticket creation.
- Categories and priorities.
- Status lifecycle.
- Customer-agent replies.
- Attachments.
- Assignment.
- Departments.
- Internal notes.
- SLA configuration.
- Escalation.
- Notifications.
- Resource association.
- Reporting.
- Knowledge base.

The email template system should support:

- Tenant-specific templates.
- Subject and HTML customization.
- Approved dynamic variables.
- Sender name and email.
- SMTP or supported delivery provider configuration.
- Preview and test email.
- Enable/disable controls.
- Delivery tracking and retries.

Never execute arbitrary application code through user-customized templates.

Financial communications remain under CloudBill's ownership. Coordinate branding and delivery through supported integration capabilities without duplicating billing responsibilities.

---

## 14. Security Requirements

Security is a fundamental requirement, not a final-phase activity.

Always consider:

- Authentication.
- Authorization.
- Tenant isolation.
- Customer-level access restrictions.
- Role-based permissions.
- API authentication.
- Rate limiting.
- Secure credential storage.
- Encryption of sensitive credentials.
- CSRF and XSS protection.
- SQL injection prevention.
- Input validation.
- Webhook signature verification.
- Replay protection.
- Audit logging.
- Secure file uploads.
- Secret management.
- Dependency security.

Never expose provider API credentials to the customer portal.

Never rely on frontend visibility restrictions as authorization.

All sensitive operations must be authorized by the backend.

---

## 15. Database and Data Modeling Standards

Use PostgreSQL.

Follow these conventions unless an approved architecture decision says otherwise:

- UUID primary keys.
- TIMESTAMPTZ for timestamps.
- Proper foreign keys.
- Appropriate unique constraints.
- Appropriate indexes.
- Explicit tenant ownership.
- JSONB only for genuinely flexible metadata.
- Consistent naming.
- Referential integrity.
- Transactional updates for critical workflows.

Do not use JSONB as a replacement for proper relational modeling.

Use database constraints to protect important business invariants.

Avoid unnecessary polymorphic relationships and generic abstractions that obscure ownership or integrity.

Every new migration must be reviewed for:

- Data integrity.
- Tenant isolation.
- Indexing.
- Foreign key behavior.
- Rollback implications.

---

## 16. Backend Coding Standards

Follow Laravel conventions and SOLID principles.

Use:

- Thin controllers.
- Form Requests.
- Policies and Gates.
- Service classes where business orchestration requires them.
- Domain objects where they add clarity.
- Enums for fixed business states.
- Events and listeners where useful.
- Queued jobs for asynchronous operations.
- Explicit interfaces at integration boundaries.
- API Resources or consistent transformers.

Avoid:

- Business logic in controllers.
- Huge service classes.
- Excessive abstractions.
- Unnecessary repository patterns.
- Duplicate validation.
- Hidden side effects.
- Direct provider API calls scattered throughout the application.

Use Laravel-native functionality where it is appropriate.

Do not add architectural complexity without a clear business or technical benefit.

---

## 17. Frontend Coding Standards

Use Vue 3 and TypeScript.

Follow:

- Composition API.
- Reusable components.
- Typed API clients.
- Clear component responsibilities.
- Centralized API error handling.
- Consistent loading and empty states.
- Accessible UI patterns.
- Responsive layouts.
- Clear state management.
- Tenant-aware branding configuration.

UI components: **shadcn-vue only** (Tailwind + Reka UI underneath; components in `frontend/src/components/ui`).
No other component library. Before designing or restyling screens, collect the owner's input on the design.

Avoid:

- Business rules duplicated from the backend.
- Direct database access.
- Hardcoded tenant branding.
- Unnecessary global state.
- Large components with unrelated responsibilities.
- Untyped API payloads.

Customer-facing operations must always respect backend authorization.

---

## 18. Asynchronous Operations and Reliability

Infrastructure operations, synchronization, usage delivery, notifications and billing integration may involve external systems.

Use background jobs where appropriate.

Important workflows must support:

- Idempotency.
- Retry.
- Failure tracking.
- Execution status.
- Reconciliation.
- Audit history.
- Timeout handling.
- Partial success.
- Duplicate prevention.

Use transactional outbox patterns where reliable event delivery is required.

Never assume queue execution is guaranteed exactly once.

Do not acknowledge an external operation as completed before its actual outcome is known.

---

## 19. Testing Requirements

Use Pest.

Write tests appropriate to the affected functionality.

Include:

### Unit tests

- Domain logic.
- State transitions.
- Validation rules.
- Provider capability behavior.
- Mapping logic.

### Feature/API tests

- API responses.
- Authentication.
- Authorization.
- Customer access.
- Tenant boundaries.

### Integration tests

- Provider adapter contracts.
- Mocked provider API communication.
- CloudBill contract tests.
- Webhook verification.
- Queue workflows.

### Reliability tests

- Duplicate requests.
- Idempotency.
- Retry behavior.
- Partial failures.
- Reconciliation.
- Connection-specific failures.

### Security tests

- Unauthorized access.
- Cross-tenant access.
- Customer resource isolation.
- Credential exposure.
- Webhook replay and signature validation.

Do not weaken or remove existing tests just to make an implementation pass.

Never claim tests passed unless they were actually executed.

---

## 20. Deployment and Installation Requirements

The platform is intended to be self-hosted.

The long-term deployment experience should include:

- Docker Compose deployment.
- Environment validation.
- Database setup.
- Redis and queue configuration.
- Initial administrator creation.
- License activation.
- Initial system configuration.
- Provider connection setup.
- CloudBill configuration.
- Domain and HTTPS guidance.
- Safe upgrades.
- Backup and restore.
- Rollback procedures.
- Troubleshooting documentation.

Installation should eventually be possible by a technically capable customer team without requiring our engineers to perform every step.

Do not build a complex installer prematurely. Design the deployment architecture first and implement the installation experience in its designated phase.

CMP and CloudBill must remain independently deployable applications even when a bundled installation is provided.

---

## 21. Development Roadmap

Follow the approved 25-phase master roadmap.

| Phase | Scope |
|---|---|
| 0 | Architecture and technical design |
| 1 | Project foundation |
| 2 | Tenancy, identity and access control |
| 3 | Multi-provider connection framework |
| 4 | Apache CloudStack adapter and API client |
| 5 | Infrastructure discovery and inventory |
| 6 | Customer and reseller management |
| 7 | Infrastructure catalog and technical offerings |
| 8 | Compute management |
| 9 | Storage and networking |
| 10 | Provisioning and order orchestration |
| 11 | Resource lifecycle and automation |
| 12 | Existing resource import and migration |
| 13 | Usage collection and normalization |
| 14 | CloudBill integration |
| 15 | Billing enforcement execution |
| 16 | Customer portal and white-label experience |
| 17 | Customer notifications and email templates |
| 18 | Native ticketing and customer support |
| 19 | Administration, monitoring and operations |
| 20 | API, integrations and security enhancements |
| 21 | Reseller capabilities expansion |
| 22 | CMP licensing management |
| 23 | Installation, deployment and upgrade system |
| 24 | Commercial and production readiness |

This roadmap is the current planning baseline.

Approved refinements (2026-11-28, details in `docs/DEVELOPMENT_ROADMAP.md` §2):

- **P-1** Phase 8 starts by building the operation framework (moved from Phase 10); Phase 10 adds orders and workflows on top.
- **P-2** Phase 1 includes the shared reliability kernel: idempotency keys, outbox/inbox + relay, audit log, request id.
- **P-3** Phase 3 introduces the `Entitlements` gate with a clearly labelled, config-gated development licence; Phase 22 replaces it.
- **P-4** The portal grows incrementally: toolchain in Phase 1, login and branding bootstrap in Phase 2, basic screens with each feature phase; Phase 16 is the full UX and white-label pass.
- **P-5** Phase 14 starts by confirming open CloudBill contract points (Q-10, Q-16, Q-17) against the running CloudBill.
- **P-6** Cloud AI readiness (delegated identity, operation webhooks, confirmation tokens) is part of Phase 20.
- **P-7** Minimal Docker Compose in Phase 1 for staging only; the installer stays in Phase 23.

## 21a. Approved architecture decisions

Phase 0 was approved on 2026-11-28. The ADRs in `docs/adr/` (0001–0019) are **accepted and binding**; changing one
requires a new ADR. Start any phase from `docs/README.md`. The decisions that most often matter:

- Modular monolith with the **same structure as CloudBill** (ADR-0001, ADR-0020): `backend/modules/<Module>` (namespace `Modules\`) with `Domain`, `Application`, `Contracts`, `Infrastructure`, `Http`, `Console`, `Database/Migrations`; shared kernel `modules/Shared`; adapters in the owning module's `Infrastructure/`; `app/` is glue only. Docs are flat `docs/UPPER_SNAKE.md` + `docs/adr/`, like CloudBill.
- Same-origin portal: the portal and `/api` share the tenant's domain; portal auth uses Sanctum SPA cookies; API clients use personal access tokens (ADR-0003).
- One tenant per installation, but `tenant_id` on every tenant-owned table; composite FKs; scopes fail closed (ADR-0004).
- Separate `staff_users` and `portal_users`. **All roles and permissions use `spatie/laravel-permission`**, with one guard per identity and teams mode for customer/reseller-scoped roles (ADR-0005, Q-04).
- Every infrastructure change is a tracked operation (ADR-0008). External effects go through the outbox; inbound webhooks go through the inbox (ADR-0009).
- CloudBill is reached only through the billing contract and the CloudBill adapter. The CMP UUID is the opaque reference sent to CloudBill (ADR-0007, ADR-0010).
- API conventions match CloudBill's: RFC 9457 errors, cursor pagination, `Idempotency-Key`, `X-Request-Id`, and OpenAPI generated by Scramble (ADR-0018).
- Open questions are decided in `docs/OPEN_QUESTIONS.md` (the recommendations were accepted; Q-04 was decided as spatie).

Do not independently reorder, merge, skip or expand phases without explaining the reason and obtaining approval.

A phase may be refined when its dependencies become clearer.

---

## 22. Mandatory Claude Code Development Workflow

For every requested phase, follow this workflow.

### Step 1 — Inspect

Before implementation:

- Read this CLAUDE.md.
- Read relevant documentation.
- Inspect the existing repository.
- Inspect completed phases.
- Identify existing functionality.
- Identify dependencies and limitations.

Never assume the repository is empty or that a feature is missing without inspecting it.

### Step 2 — Analyze

Identify:

- Current architecture.
- Relevant modules.
- Required database changes.
- API changes.
- Security considerations.
- Testing requirements.
- Dependencies on other phases.

### Step 3 — Present an implementation plan

Before modifying files, provide a concise plan covering:

- Scope.
- Files/modules affected.
- Database changes.
- API changes.
- Tests.
- Risks and assumptions.

Wait for approval if the task requires an architectural decision or materially expands the requested scope.

### Step 4 — Implement only the approved scope

- Implement only the requested phase or task.
- Follow established conventions.
- Avoid unrelated refactoring.
- Do not implement future phases prematurely.
- Do not introduce placeholder business functionality.
- Do not create fake production integrations.
- Preserve existing working functionality.

### Step 5 — Test

Run relevant:

- Pest tests.
- Static analysis.
- Formatting tools.
- Frontend checks.
- Integration tests where available.

Fix failures introduced by the changes.

Clearly distinguish pre-existing failures from newly introduced failures.

### Step 6 — Review

Review:

- Authorization.
- Tenant isolation.
- Data integrity.
- Error handling.
- Idempotency.
- Logging.
- Security.
- Performance.
- Documentation.

### Step 7 — Document

Update relevant documentation.

Record significant architectural decisions in ADRs.

Update phase tracking only when work is actually complete.

### Step 8 — Report

At completion, provide:

1. Implemented functionality.
2. Important files and modules.
3. Database changes.
4. API changes.
5. Tests executed and actual results.
6. Known limitations.
7. Assumptions and outstanding decisions.
8. Security and reliability considerations.
9. Recommended next step.

Never claim implementation is complete when only a skeleton, interface or placeholder exists.

---

## 23. Phase 0 Special Instructions

Phase 0 is architecture-only.

Do not implement application features during Phase 0.

First inspect the repository and any existing documentation.

Then evaluate the complete product requirements and 25-phase roadmap.

Produce:

- Product architecture.
- System architecture diagram.
- Module boundaries.
- Tenancy and installation architecture.
- Multi-provider adapter architecture.
- Provider connection and resource ownership model.
- CloudBill integration architecture.
- Customer and billing identity mapping.
- Resource lifecycle and provisioning workflows.
- Resource import/adoption workflow.
- White-label architecture.
- Licensing architecture.
- Ticketing and communication architecture.
- Conceptual database design.
- API standards.
- Security architecture.
- Reliability and event-processing architecture.
- Deployment architecture.
- Phase dependency analysis.
- Architectural Decision Records (ADRs).
- Updated development roadmap.

Create or refine supporting documentation under `docs/`.

Clearly distinguish:

- Confirmed product requirements.
- Recommended architectural decisions.
- Unresolved questions.
- Provisional assumptions.

Do not invent CloudBill API contracts.

Do not prematurely finalize database schemas when requirements are still unresolved.

At the end of Phase 0, present the architecture and unresolved decisions for review before Phase 1 implementation begins.

---

## 24. Non-Negotiable Rules

1. CloudStack must never become the core application domain.
2. Multiple provider connections must be supported architecturally.
3. CMP and CloudBill must remain independent applications.
4. CMP must never own CloudBill financial calculations.
5. CMP must not access CloudBill's database.
6. Customer and billing identities must be mapped explicitly.
7. Existing resource import must prevent duplicate billing.
8. Provisioning and billing synchronization must recover independently.
9. Tenant boundaries must be enforced on the backend.
10. Provider credentials must remain secure.
11. License-server failures must not interrupt existing infrastructure workloads.
12. Customer portal branding must be configurable.
13. Critical operations must be auditable and retry-safe.
14. API contracts must not be invented.
15. Tests must reflect real implemented behavior.
16. Future phases must not be implemented without approval.
17. Do not claim success without verification.
18. Do not introduce unnecessary complexity.
19. Do not sacrifice security or data integrity for development speed.
20. Prefer maintainable, production-oriented implementations over quick hacks.

---

## 25. Final Development Philosophy

Build Cloud Platform as a long-term commercial product, not a one-off integration project.

Prioritize:

- Clear architecture.
- Strong domain boundaries.
- Provider independence.
- Customer isolation.
- Financial integration correctness.
- Operational reliability.
- Secure infrastructure management.
- Maintainable code.
- Good customer experience.
- Simple installation and upgrades.

Implement progressively, validate continuously and keep the product roadmap aligned with actual customer needs.

When uncertain, inspect the codebase, explain the trade-offs and recommend a solution before making major architectural changes.

# FUTURE FINAL ARCHITECTURAL DECISION for Cloud AI as an Independent Product

We have finalized an important architectural decision. This is future planning and we want to make sure that existing development
is done with consideration of the Cloud AI in our plan. We are not developing it until our Cloud Platform is finished.

Cloud AI must be developed as a completely separate, independently deployable product, following the same product philosophy and architectural independence as our CloudBill Engine.

It must NOT be implemented inside the Cloud Compute Portal or embedded directly into Cloud Platform or CloudBill.

## 1. Product Architecture

We will have three independent backend products:

1. Cloud Platform – Cloud infrastructure and resource management.
2. CloudBill Engine – Independent billing and subscription management.
3. Cloud AI – Independent AI agent and orchestration platform.

The Cloud Compute Portal remains the customer-facing application.

The end customer interacts with Cloud AI through an AI chat interface embedded in the Cloud Compute Portal.

The portal communicates with Cloud AI through authenticated APIs.

Cloud AI communicates with Cloud Platform and CloudBill through their respective APIs.

## 2. Customer Access

Customers will NOT have a separate Cloud AI dashboard or direct AI product login.

They will access the AI assistant exclusively through the Cloud Compute Portal.

Similarly, customers will NOT have direct access to the standalone CloudBill product.

Cloud AI is independently developed and deployed, but its customer-facing experience is embedded in the Cloud Compute Portal.

## 3. Cloud AI Technology

We have access to Laravel AI SDK and want to use it as our preferred framework.

Official documentation:
https://laravel.com/docs/ai

Cloud AI should be a separate Laravel application with its own:

- Repository and codebase.
- Database and migrations.
- API architecture.
- Agent orchestration.
- Tool and function management.
- Conversation management.
- LLM provider configuration.
- Authentication and authorization.
- Audit logs and usage tracking.
- Deployment and configuration.

Keep LLM providers configurable and avoid vendor lock-in.

## 4. Integration Architecture

Cloud Compute Portal
        |
        | Authenticated API
        v
Cloud AI (Independent Product)
        |
        |---------------------------|
        |                           |
        v                           v
Cloud Platform API             CloudBill API
        |                           |
        v                           v
Infrastructure Operations      Billing Operations

Cloud AI must not directly access the databases of Cloud Platform or CloudBill.

All interactions must go through authorized APIs.

## 5. Security Requirements

- Establish secure portal-to-AI authentication.
- Support tenant-aware and user-aware context.
- Use trusted identity propagation rather than trusting arbitrary tenant IDs supplied by the LLM.
- Enforce existing RBAC and resource-level permissions.
- Ensure Cloud AI cannot bypass Cloud Platform or CloudBill business rules.
- Maintain centralized correlation IDs and auditable operation history.
- Require explicit customer confirmation for sensitive operations.
- Use scoped service credentials and secure token management.

Cloud AI must verify that the authenticated user is authorized to perform every requested operation.

## 6. Independence and Reusability

Cloud AI must not be tightly coupled to one Cloud Platform deployment or one CloudBill installation.

Design it to support:

- Multiple Cloud Platform instances.
- Multiple CloudBill instances where appropriate.
- Tenant-specific configuration.
- Independent upgrades and deployments.
- White-label integrations.
- Future integration with other infrastructure and billing products.

The product should eventually be licensable independently, just like CloudBill.

## 7. Planning Instructions

Do not start implementing Cloud AI now.

First, review the existing Cloud Platform or CloudBill architecture and identify:

- APIs required for Cloud AI integration.
- Authentication and authorization requirements.
- Events and webhooks needed.
- Asynchronous operation tracking requirements.
- Missing API contracts.
- Integration boundaries and dependencies.

Incorporate only the necessary AI-readiness requirements into the existing product development roadmap.

Do not move AI orchestration or AI-specific business logic into the existing Cloud Platform or CloudBill codebases.

The actual Cloud AI product will have its own separate development plan, CLAUDE.md and implementation phases.

Preserve all existing finalized architectural decisions unless a necessary conflict is identified.

First provide recommendations and wait for approval before modifying existing plans or code.

**Final objective:** Build three independent products that work together seamlessly, with Cloud AI serving as the intelligent orchestration layer and the Cloud Compute Portal serving as the single customer-facing interface.