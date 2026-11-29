# White label and tenant branding

Status: **approved by the owner** (2026-11-28); **implemented in Phase 16** (ADR-0034) except per-locale texts/label renaming (Q-37), secondary/accent colours and email branding (Phase 17). Builds on ADR-0014 (verified domains, runtime config)
and ADR-0025 (installation brand, generic code names). Decision record: ADR-0027. Theme runtime in Phase 10A,
branding administration in Phase 16, branded email in Phase 17.

## 1. Brand levels

| Level | Who sets it | Applies to | Exists |
|---|---|---|---|
| **Installation** | The client operating the installation (`.env` now, installer/Provider Admin in Phase 23) | Provider Admin, API docs, system texts, fallback for tenants | ✅ ADR-0025 |
| **Tenant** | Provider staff with `branding.manage` | The tenant's portal (all its domains), sign-up/onboarding, customer emails | Phase 16 |
| **Reseller** (later) | Reseller admins, if the provider allows it | Portal for that reseller's customers on the reseller's own domain | Open question Q-36 |

Resolution order for anything shown to a customer: reseller (if enabled and the customer belongs to one) → tenant →
installation → built-in defaults. The vendor credit ("Powered by Jeev") is installation-level only and removable
only with the `white_label` entitlement (Phase 22).

## 2. What a tenant can brand

| Item | Rules |
|---|---|
| Portal name, short name | Text, ≤ 60 / 20 chars |
| Logo (light and dark), favicon, login illustration | Uploaded raster images (PNG, JPEG, WebP, ICO), re-encoded server-side, size limits; **no SVG** (XSS) |
| Base colour | One of shadcn's base colours (Neutral default, Stone, Zinc, Gray, Slate), switching the whole token set as shadcn defines it |
| Primary, secondary, accent colours | Hex input → stored as OKLCH; foreground colours derived; **WCAG AA contrast enforced** on save (refused, with the failing pair shown) |
| Radius | One of none / small / medium / large |
| Font | From a curated, self-hosted list (e.g. Inter, IBM Plex Sans, Source Sans 3, Noto Sans); no font URLs |
| Theme | Light, dark, or follow the system; whether users may switch |
| Login and sign-up pages | Choice among shadcn-vue's login block variants (login-02 default), headline, sub-text, side image, per locale |
| Navigation | Show/hide and order of known sections; rename labels per locale; no custom pages or links in nav (legal links go to the footer) |
| Dashboard | Toggle and order known widgets |
| Support and contact | Support email, phone, hours, support URL, status page URL |
| Legal | Terms, privacy, acceptable-use URLs (or hosted versions used by onboarding, see onboarding doc §5), company legal name and address in the footer |
| Email branding | Logo, colours, sender name and address, footer text (Phase 17) |

Not allowed: custom CSS, custom JavaScript, HTML snippets, tracking scripts, arbitrary iframes. A provider that needs
analytics gets a vetted integration later, not script injection.

## 3. Theme runtime

1. `GET /api/v1/portal/config` (public, by verified host; already exists) grows a `theme` object: token values for
   light and dark, font id, radius, default theme, plus logo/favicon URLs, navigation, links and texts. Response is
   cached with `ETag`, invalidated when branding changes.
2. The portal applies tokens before first paint: `index.html` contains a tiny inline script **from the build** (not
   from tenant data) that reads a cached copy from `localStorage`, then `applyTheme()` sets CSS variables on
   `<html>` from the fresh response. Token values are validated server-side (`oklch(...)` pattern only), so they
   cannot carry CSS injection.
3. Derived tokens (hover, foreground, ring, chart colours, sidebar) are computed **server-side** when branding is
   saved, so every client renders the same palette and contrast was checked once.
4. Fonts are self-hosted; the config carries a font **id**, the portal maps ids to bundled `@font-face` files.
5. Unknown host → 404 (unchanged). Branding never depends on anything the browser sends except the verified host.

## 4. Data model (Phase 16)

`tenant_branding` (one row per tenant, typed columns, like `billing_settings`): names, colours (OKLCH), radius,
font id, theme mode, user switching, texts per locale (JSONB — genuinely flexible), support and legal fields,
navigation and widget configuration (JSONB, validated against the known lists), asset references, `version`.
Assets in `tenant_assets` (kind, path, mime, size, sha256) on the private disk, served through a signed, cacheable
route. Every change audited.

## 5. Domains and TLS

Already: `tenant_domains` with verification. Phase 16 adds the Caddy on-demand TLS "ask" endpoint (only verified
hostnames get certificates), primary-domain selection, and portal/sign-up URLs per domain.

## 6. Provider Admin

Installation brand only (ADR-0025) plus the matching Filament theme. The Branding screen (Phase 16): live preview of
the portal login and dashboard in light/dark, contrast warnings, asset upload, publish.

## 7. Email

Tenant branding feeds the email layout (logo, colours, footer, legal links) and sender identity (Phase 17). All
customer email — including CloudBill's financial notices relayed through its `integration_event` channel
(ADR-0029, to confirm in Phase 14) — uses the tenant's branding, so customers never see the vendor's or
CloudBill's brand unless the provider wants it.

## 8. Tests that guard it

Contrast refusal; SVG and oversized uploads refused; config only for verified hosts; tokens outside the allowed
pattern refused; another tenant's assets never served; no tenant string reaches `index.html` unescaped; branding
change invalidates the ETag.
