# ADR-0027: Tenant theme as validated design tokens

- Status: Accepted (2026-11-28, owner)
- Refines: [ADR-0014](0014-white-label-through-verified-domain-resolution-and-runtime-configuration.md), [ADR-0025](0025-generic-code-names-configurable-brand.md)

## Decision

Branding levels installation → tenant → (later) reseller. A tenant brands with a closed set of values: names, raster
assets, three brand colours (contrast-checked, stored as OKLCH, derived tokens computed server-side), radius, a font
from a curated self-hosted list, theme mode, texts, navigation/widget toggles of known items, support and legal
links. Served by `GET /portal/config` (verified host only, ETag) and applied as CSS variables. No custom CSS, JS, HTML
or SVG. Details: [WHITE_LABEL_AND_TENANT_BRANDING.md](../WHITE_LABEL_AND_TENANT_BRANDING.md).

## Consequences

Rebranding never changes code; the theme runtime ships in 10A, branding administration in 16, email branding in 17.
