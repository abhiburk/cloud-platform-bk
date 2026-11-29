# ADR-0035: Customer notifications and tenant email templates

- Status: Accepted (2026-11-30)
- Refines: ADR-0029 (transactional mail), [ADR-0034](0034-customer-portal-experience.md)

## Decision

- **Notifications module** (layer 4) owns in-portal notifications, email templates, preferences and announcements.
  Other modules use Shared contracts: `CustomerNotifier` (portal + email per preference) and `TemplatedMail`.
  Recipients come from Identity's `CustomerRecipients`, branding from Platform's `TenantBrand`.
- **Template catalogue** (`TemplateCatalog`): welcome/invitation, verification, password reset, provisioning success
  and failure, resource lifecycle, usage alert, ticket created/replied/resolved (used by Phase 18), announcement. Each
  has approved variables and a built-in default; tenants override subject, HTML body, sender name/email and on/off
  (account and security emails cannot be disabled). No financial templates: CloudBill owns those.
- **Safe rendering**: the only syntax is `{{ variable }}` from the template's approved list (anything else —
  expressions, filters, `{% %}`, `{!! !!}`, PHP — is refused on save); values are always HTML-escaped (subjects plain,
  one line); HTML passes Symfony's allow-list sanitiser on save and again on send (no script, style, event handlers,
  forms, iframes; links http/https/mailto; images https). The layout is ours; tenant content sits inside it. Previews
  render in a sandboxed iframe.
- **Sender**: per template; the address must be on the installation's mail domain or a verified tenant domain
  (SPF/DMARC); reply-to is the tenant's support address. Brand (logo, colour, legal line, support) from tenant branding.
- **Delivery**: rendered at queue time, encrypted in the outbox (one-time links), sent by the relay with retries;
  `email_deliveries` records template, category, customer, sender, status, attempts, last error; Provider Admin lists
  them and re-sends failed ones. In-portal notifications keep read/unread per user.
- **Preferences** per portal user and category (account, orders, lifecycle, usage, support, announcements) for portal
  and email; default on; account always on.
- **Usage alerts**: monthly threshold per customer and meter; evaluated after each usage collection; alerted once per
  month (claimed atomically); technical quantities only.
- **Announcements**: staff draft, then send (once, atomically) to all active or selected customers.
- **CloudBill boundary**: CloudBill renders and owns invoice, payment and dunning notices. With its `integration_event`
  channel it emits `notification.requested`; the CMP (subscribed via webhooks) delivers email notices unchanged, as
  escaped plain text in the tenant's layout, and only for billing accounts linked to a CMP customer.

## Consequences

The legacy Blade mail views are gone; every customer email goes through templates. Ticket templates exist before
tickets (Phase 18 sends them). Per-locale template versions wait for more portal languages (Q-37).
