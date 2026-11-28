# JEEV CLOUD — POST-PHASE-10 PRODUCT, UX & ARCHITECTURE GAP REVIEW

## Objective

The first 10 development phases of JEEV Cloud have been completed.

Before proceeding with the remaining phases, conduct a comprehensive review of the existing implementation, architecture, documentation, and original 25-phase roadmap.

The objective is to identify missing product requirements and architectural decisions, particularly around:

1. Frontend design system and UI/UX standards.
2. White-label customer portal and tenant-specific branding.
3. Customer self-service signup and onboarding.
4. Prepaid/postpaid billing selection.
5. Payment gateway and payment-method onboarding.
6. Customer, reseller, and provider experiences.
7. Email branding and notification configuration.
8. Installation and initial configuration.
9. Other capabilities required for a commercially deployable CMP.

This is initially an **audit, planning, and roadmap-update task**, not permission to rewrite completed phases.

## 1. Mandatory repository inspection

Before making recommendations:

- Read the root `CLAUDE.md`.
- Read the existing 25-phase development prompt document.
- Inspect all completed phases and their actual code.
- Review existing frontend structure, installed packages, layouts, components, styles, routes, and API integrations.
- Review database migrations and existing tenant, customer, provider, and billing-related models.
- Review existing documentation, architecture decisions, and project status.
- Distinguish implemented features from partially implemented, planned, or missing features.

Do not assume that a feature is complete simply because it appears in the roadmap.

## 2. Frontend design system and UI/UX architecture

Establish a professional, consistent design system suitable for a commercial cloud management platform.

### Preferred frontend approach

Evaluate and adopt the following, provided they are compatible with the existing project:

- Vue 3.
- TypeScript.
- Tailwind CSS.
- shadcn-vue components.
- Reka UI primitives used by shadcn-vue.
- Lucide icons through lucide-vue-next.
- Consistent charting and data-table components.

Do not use React shadcn/ui in a Vue application.

Inspect existing package versions and build configuration before choosing compatible dependencies. Do not upgrade or replace the existing frontend stack unnecessarily.

### Design system requirements

Define and document:

- Design principles and visual direction.
- Typography and font scale.
- Color system and semantic color tokens.
- Spacing and layout conventions.
- Border, radius, elevation, and shadow conventions.
- Buttons, inputs, forms, dialogs, dropdowns, tabs, cards, tables, badges, alerts, and notifications.
- Navigation and sidebar standards.
- Dashboard cards, charts, resource tables, and filters.
- Loading, skeleton, empty, success, warning, and error states.
- Responsive behavior for desktop, tablet, and mobile.
- Accessibility and keyboard navigation.
- Light and dark themes.
- Reusable component conventions and folder structure.

The result should feel like a polished infrastructure/SaaS management product, not a generic CRUD application.

### Distinct application experiences

Define separate UX patterns for:

1. Provider administration panel.
2. Customer-facing cloud portal.
3. Customer signup and onboarding.
4. Reseller portal.
5. Support/ticketing experience.

Do not force every interface into an identical layout.

Provider administration should prioritize infrastructure operations, monitoring, inventory, jobs, integrations, and operational visibility.

The customer portal should prioritize cloud resources, service catalog, orders, usage, account management, billing information, and support.

The provider admin panel may continue using Filament where appropriate. Do not unnecessarily replace Filament with Vue components.

## 3. White-label design and tenant branding

Review whether the existing implementation supports complete tenant-specific branding.

Plan a centralized, configuration-driven theming architecture.

Requirements:

- Provider logo.
- Favicon.
- Primary and secondary brand colors.
- Semantic color overrides.
- Typography and font configuration.
- Light/dark theme preferences.
- Login and registration page branding.
- Sidebar and navigation branding.
- Custom portal domain and subdomain.
- Provider contact and support information.
- Footer, legal links, and policy links.
- Branded email templates.
- Optional dashboard and navigation configuration.

Use CSS variables/design tokens so branding can change without modifying component source code.

Support safe runtime theme resolution based on the authenticated installation/tenant and validated domain mapping.

Do not allow arbitrary CSS or JavaScript execution through branding settings.

Avoid building a drag-and-drop page builder unless the audit establishes a genuine requirement.

## 4. Customer self-service registration and onboarding

Add a complete self-service onboarding experience.

The provider should be able to configure:

- Open registration.
- Invitation-only registration.
- Manual approval.
- Automatic activation.
- Email and mobile verification.
- Optional or mandatory KYC.
- Required customer profile and organization information.
- Allowed countries and currencies.
- Terms and policy acceptance.

Proposed customer journey:

1. Visit the provider's branded portal.
2. Register an account.
3. Verify email/mobile.
4. Enter personal or organization details.
5. Complete required verification.
6. Select an available billing model, if permitted.
7. Complete payment setup when required.
8. Wait for approval if configured.
9. Access the customer dashboard.
10. Browse services and order cloud resources.

Support individual and business customers where appropriate.

Do not assume every provider will enable open registration.

## 5. Prepaid and postpaid selection

The customer may select prepaid or postpaid only when the provider enables both and permits customer selection.

Support provider policies such as:

- Prepaid only.
- Postpaid only.
- Both models available.
- Provider-assigned billing model.
- Customer-selectable billing model.
- Postpaid available only after approval or credit assessment.

The CMP must not independently calculate wallet balances, credit limits, invoice totals, pricing, or financial eligibility.

CloudBill remains the financial source of truth.

The CMP should request or retrieve the relevant billing configuration and eligibility through the agreed CloudBill integration contract.

Do not invent CloudBill API endpoints or response fields.

## 6. Payment gateway onboarding

Maintain a clear separation between provider merchant configuration and customer payment-method setup.

### Provider responsibilities

The cloud provider configures its supported payment gateway and merchant account.

Support an extensible gateway integration architecture for providers such as Razorpay, Stripe, PayPal, and other approved gateways, subject to actual integration support.

Gateway credentials must be encrypted and protected.

### Customer responsibilities

Customers should be able to:

- Add or verify an available payment method.
- Complete hosted checkout.
- Make prepaid wallet top-ups where supported.
- Complete required payment verification.
- View payment setup status.

Customers must not be asked to configure the provider's merchant credentials.

Payments must flow to the cloud provider's merchant account.

CloudBill owns financial payment records, wallet operations, invoices, refunds, and reconciliation according to its supported capabilities.

Do not store raw card details or sensitive payment credentials in the CMP.

## 7. Customer and reseller experience

Audit the portal for:

- Customer dashboard.
- Resource overview and resource details.
- Service catalog.
- Orders and provisioning status.
- Usage information.
- Account and organization settings.
- Customer user management and permissions.
- API keys where supported.
- Notifications and preferences.
- Support tickets and knowledge base.
- Billing information exposed through the CloudBill integration.

Resellers should have their own appropriate dashboard, customer visibility, permissions, resource overview, and reporting.

Keep financial margins, commissions, and financial accounting under CloudBill ownership.

## 8. Email branding and notifications

Plan tenant-specific email branding and template management.

Include:

- Provider logo and colors.
- Sender name and configured sender address.
- Subject and email content.
- Approved dynamic template variables.
- Template preview and test delivery.
- Enable/disable settings.
- Delivery status, retries, and failure tracking.

Never execute arbitrary PHP or JavaScript from templates.

Coordinate financial email ownership with CloudBill. Do not duplicate CloudBill's financial notification engine.

## 9. Installation and initial configuration

Review whether the installer and deployment process can configure:

- Provider name and organization.
- Portal domain and HTTPS.
- Logo and initial theme.
- Registration and approval policy.
- Supported billing models.
- CloudBill connection mode and credentials.
- Payment gateway configuration where supported.
- Email delivery settings.
- Initial administrator.

Preserve the distinction between CMP and CloudBill installations, databases, migrations, credentials, and release lifecycles.

## 10. Additional product gap assessment

Identify other missing capabilities that could prevent JEEV Cloud from being commercially usable.

Consider:

- Customer account security, MFA, and session management.
- Audit logs.
- Customer notifications and preferences.
- API documentation, keys, and rate limits.
- Webhook management.
- Resource usage alerts and quotas.
- Status page and maintenance notifications.
- Monitoring and operational health.
- Reports and exports.
- Localization and timezone support.
- Customer onboarding guidance.
- Backup, restore, and upgrade experience.
- Accessibility and performance.
- Provider integration failure handling.
- Security and tenant isolation.

Only recommend features with a clear product or operational purpose. Avoid unnecessary complexity and feature bloat.

## 11. Roadmap and implementation planning

After the audit:

1. Prepare a gap analysis of completed phases.
2. Identify requirements already implemented.
3. Identify partially implemented requirements.
4. Identify missing requirements.
5. Identify architectural changes that must happen before later features.
6. Map each missing requirement to an existing upcoming phase wherever possible.
7. Recommend new supplementary phases only when necessary.
8. Identify whether any completed phase needs a small corrective change.
9. Estimate dependencies and implementation order.
10. Update the master roadmap and phase prompts accordingly.

Do not renumber the original 25 phases unnecessarily.

Do not reimplement completed phases simply to match the new plan.

If a completed phase has an architectural gap, propose the smallest safe correction and explain why it is needed.

Prioritize establishing the design system and theming foundation before substantial customer portal UI implementation.

## 12. Required deliverables

Produce:

- `PRODUCT_GAP_ANALYSIS.md`
- `FRONTEND_DESIGN_SYSTEM.md`
- `WHITE_LABEL_AND_TENANT_BRANDING.md`
- `CUSTOMER_ONBOARDING_AND_PAYMENT_FLOW.md`
- Updated master roadmap.
- Updated remaining phase-wise Claude Code prompts.
- Architecture decisions and dependencies.
- List of unresolved questions and assumptions.

Keep existing project documentation consistent.

## 13. Execution restrictions

This task is initially review and planning only.

- Do not rewrite completed phases.
- Do not perform broad refactoring.
- Do not replace existing frontend packages without justification.
- Do not invent CloudBill contracts.
- Do not implement future roadmap phases prematurely.
- Do not introduce duplicate financial ownership.
- Do not compromise tenant isolation or security.

Present the audit, proposed changes, deliverables, and recommended implementation sequence for approval.

Wait for explicit approval before implementing any corrective changes or starting the next development phase.

## Final instruction

The goal is to evolve JEEV Cloud into a polished, professional, white-label, self-service-capable cloud management product that can be installed and operated by independent cloud providers.

Preserve the existing architecture and completed work wherever possible. Improve the roadmap based on actual repository evidence, not assumptions.