# ADR-0034: Customer portal experience and tenant branding administration

- Status: Accepted (2026-11-30)
- Implements: [ADR-0027](0027-tenant-theme-as-validated-design-tokens.md), WHITE_LABEL_AND_TENANT_BRANDING.md (approved)

## Decision

- **Branding** lives in `tenant_branding` / `tenant_assets` (Platform). Values are a closed set validated on save:
  shadcn base colour (neutral, stone, zinc, gray, slate), primary colour (refused below 3:1 against the white page;
  dark-mode variant lightened automatically; stored as derived OKLCH tokens), radius, font id (self-hosted
  Fontsource packages, loaded only when chosen), theme mode and whether users may switch, login block (shadcn-vue
  login-01…04, login-02 default), headline/text, ordered navigation sections and dashboard widgets (show/hide; no
  custom entries), support and legal details (https links only). Images: PNG/JPEG/WebP/ICO only (magic bytes decide
  the decoder; SVG refused), ≤ 2 MB, first frame, metadata stripped, re-encoded, served by content hash on the
  tenant's own host. Provider Admin → Settings → Portal branding (`branding.manage`). Every change audited; the
  version and ETag change with it.
- **Runtime**: `/portal/config` (ETag/304) carries ids and tokens; the portal holds shadcn's registry token sets for
  the five base colours, re-validates every value (`oklch(...)` only) and writes one `<style>`; a build-time inline
  script re-applies the cached theme before first paint. One build for every tenant.
- **Custom domains**: Caddy serves any verified hostname with on-demand TLS; the `ask` endpoint answers only for
  verified domains of active tenants.
- **Customer self-service**: customers manage their own users (`members.manage`): invite by email (they set their
  password), change role, remove; only owners grant or remove ownership; one owner always remains.
- **Notifications**: in-portal, per user (`CustomerNotifier` shared contract, implemented in Identity), only to
  members with the relevant permission: order completed/failed, resource suspended/restored/terminated (staff
  reasons never shown). Email follows in Phase 17.
- **Billing views** (`billing.view`: owner, admin, billing roles): invoices (drafts hidden) and wallet of the linked
  billing account, amounts and currencies verbatim from CloudBill, PDFs only for that account's invoices. No money is
  computed, summed or converted in the CMP or the portal.
- **Navigation hides, never authorises**: hidden sections only leave the menu; every API still checks permissions.

## Consequences

Per-locale texts and label renaming wait for more portal languages (Q-37). Reseller-level branding stays Q-36.
Prices in the catalog wait for a quote endpoint per offering (billing quotes on order).
