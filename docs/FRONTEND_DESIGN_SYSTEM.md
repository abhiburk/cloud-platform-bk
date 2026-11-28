# Frontend design system

Status: **approved by the owner** (2026-11-28). Implemented in Phase 10A. Decision
record: ADR-0026. Applies to the Customer Portal (Vue). The Provider Admin stays Filament (§9).

The visual direction in §2 is a starting proposal: the owner gives design input before 10A builds screens
(`CLAUDE.md` §17). Everything a tenant may rebrand is a token (§3), so the default look can change without touching
components.

## 1. Stack

| Concern | Choice | Why |
|---|---|---|
| Components | **shadcn-vue** (copied into `src/components/ui`, owned by us) on **Reka UI** primitives | Decided (Q-20); accessible primitives, no runtime library lock-in |
| Styling | **Tailwind CSS 4** with CSS variables (`@theme`) | Already installed; tokens are plain CSS variables, so branding is runtime data |
| Icons | **@lucide/vue** | shadcn-vue's icon set; tree-shaken |
| Tables | **@tanstack/vue-table** (shadcn-vue data-table pattern) | Sorting, filtering, column visibility, server-side pagination with our cursors |
| Charts | **shadcn-vue chart components** (Unovis) — added with the first chart (usage, Phase 13) | Same family as the components; themed by the same tokens |
| Forms | Native forms with shadcn-vue inputs; the API's RFC 9457 `errors[]` are shown per field. vee-validate + zod join when a form needs rich client-side validation | The backend validates everything anyway; no duplicate rules in the browser |
| Utilities | **@vueuse/core** (colour mode, media queries, clipboard) | Small, standard |
| i18n | **vue-i18n** (English first; every string through `t()`) | Localisation without retrofit |
| Fonts | System font stack (shadcn default); curated self-hosted fonts become a branding option (Phase 16) | On-premise installs must not call external CDNs |

Not used: React shadcn/ui, any second component library, CSS-in-JS, Storybook. Versions are checked for compatibility with Vue 3.5 / Vite 8 / Tailwind 4 /
TypeScript 5.9 before installing; nothing in the existing toolchain is replaced.

## 2. Design principles and visual direction

Owner decision (Q-31, revised 2026-11-28): **shadcn-vue's default theme, base colour Neutral, exactly as the library
ships it**, and the **sidebar-07 block** as the application layout (collapsible-to-icons sidebar with customer
switcher, navigation groups, user menu; header with sidebar trigger and breadcrumb), and the **login-02 block** for
every auth screen (sign in, forgotten password, set/reset password, email confirmation: form column + image column,
`Field` components). Components and tokens stay as
provided; other base colours, primary colours, radius and styles become tenant branding choices (Phase 16).

1. **Operational clarity first.** State (running, provisioning, failed) is always visible, with text and colour,
   never colour alone. Long-running work shows its operation and history.
2. **Calm and dense where it matters.** Neutral surfaces, one brand colour for primary actions, compact tables for
   fleets, generous spacing on forms and onboarding.
3. **Truthful UI.** Only actions the backend lists in `actions` are shown; prices and balances come from CloudBill
   and are never computed in the browser.
4. **Brand as tokens.** Components use semantic tokens only; a tenant's brand changes values, never markup.
5. **Accessible by default.** WCAG 2.2 AA: contrast, focus, keyboard, screen-reader labels, reduced motion.

## 3. Tokens

Semantic tokens are CSS variables in OKLCH. Components use utility classes mapped to them (`bg-primary`,
`text-muted-foreground`) — never raw colours (lint rule).

| Group | Tokens |
|---|---|
| Surfaces | `background`, `foreground`, `card`, `card-foreground`, `popover`, `muted`, `muted-foreground`, `border`, `input`, `ring` |
| Brand | `primary`, `primary-foreground`, `secondary`, `secondary-foreground`, `accent`, `accent-foreground` |
| Status | `success`, `warning`, `destructive`, `info` (+ `-foreground`) |
| Charts | `chart-1` … `chart-5` |
| Sidebar | `sidebar`, `sidebar-foreground`, `sidebar-primary`, `sidebar-accent`, `sidebar-border` |
| Shape | `radius` (default 0.5rem; derived `radius-sm/md/lg`) |
| Type | `font-sans`, `font-mono` |

Light and dark sets are both defined; `.dark` on `<html>` switches. Tenants override only `primary`, `secondary`,
`accent`, `radius`, `font-sans` and the default theme; the rest derive (§ WHITE_LABEL doc §3).

**Resource states → tokens:** running/available → `success`; provisioning/transitioning → `info`; stopped →
`muted`; error/failed → `destructive`; destroyed/deleting/missing → `warning`. One `StatusBadge` component maps
backend states, so the mapping lives in one place.

## 4. Typography, spacing, elevation

| | Convention |
|---|---|
| Type scale | 12 / 14 (body) / 16 / 18 / 20 / 24 / 30; weights 400, 500, 600; tabular numerals for figures and IDs |
| Line length | Prose ≤ 72ch; tables full width |
| Spacing | Tailwind 4-px scale; page padding 24 (desktop) / 16 (mobile); section gap 24; form field gap 16 |
| Radius | From the `radius` token; cards `lg`, inputs/buttons `md`, badges full |
| Elevation | Borders over shadows; `shadow-sm` for cards, `shadow-lg` for dialogs/popovers only |
| Motion | 150–200 ms ease-out; none when `prefers-reduced-motion` |

## 5. Components (shadcn-vue, plus our compositions)

**Base (shadcn-vue):** Button, Input, Textarea, Select, Combobox, Checkbox, Radio Group, Switch, Label, Form,
Dialog, Alert Dialog (confirmations), Sheet, Dropdown Menu, Popover, Tooltip, Tabs, Card, Badge, Alert, Sonner
(toasts), Skeleton, Table, Pagination, Breadcrumb, Avatar, Separator, Sidebar, Command (search), Progress, Chart.

**Ours (`src/components/app`):**

| Component | Purpose |
|---|---|
| `PageHeader` | Title, description, primary action, breadcrumbs |
| `StatusBadge` | Backend state → label + token (§3) |
| `DataTable` | TanStack table with server cursor pagination, filters, column toggles, empty/loading/error rows |
| `ResourceActions` | Renders exactly the `actions` the API returns; confirmations for destructive ones; follows the returned operation |
| `OperationTracker` | Live status of an operation/order (poll `GET /operations/{id}`), history timeline |
| `EmptyState` | Icon, sentence, primary action ("Order your first machine") |
| `ErrorState` | Problem details (`title`, `detail`, request id to quote to support) |
| `StatCard` | Dashboard figure with trend; never computes money |
| `KeyValueList` | Detail panes |
| `ConfirmDangerous` | Type-the-name confirmation for destroy/delete |
| `BrandLogo` | Tenant logo with fallback to the name |

## 6. States

| State | Pattern |
|---|---|
| Loading | Skeletons shaped like the content (no spinners for page loads); buttons show a spinner and stay disabled while submitting |
| Empty | `EmptyState` with the next step; first-run checklist on the dashboard |
| Success | Toast for completed requests; operations show "Requested" then live status — never "done" before the backend says so |
| Warning | Inline `Alert` (e.g. billing pending, connection degraded) |
| Error | Field errors from `errors[]`; page errors via `ErrorState`; global network/API errors via the existing `ErrorBanner` (kept) |
| Permission | Actions the user may not run are not rendered; direct navigation shows a clear 403/404 page |

## 7. Layout and navigation

- **App shell:** collapsible left sidebar (sections from the portal config, ADR-0014), top bar with customer
  switcher (users with several memberships), command search (⌘K), notifications, user menu; content max-width
  1280 for forms, full width for tables.
- **Breakpoints:** mobile < 768 (sidebar becomes a sheet, tables become cards for the main columns), tablet
  768–1279 (sidebar collapsed to icons), desktop ≥ 1280.
- **Routing:** `/` dashboard, `/compute`, `/storage`, `/network`, `/orders`, `/catalog`, `/usage`, `/billing`,
  `/support`, `/account` (profile, organisation, members, API keys, security), `/reseller/*` for reseller users.

## 8. Application experiences

| Experience | Shell | Priorities |
|---|---|---|
| **Customer portal** | App shell | Resources and their state, ordering from the catalog, orders/operations, usage, billing views (from CloudBill), support, account and team |
| **Sign-up and onboarding** | Focused shell: logo, stepper, one task per screen, no sidebar | Progress, saving partial progress, clear waiting states ("Your account is being reviewed") |
| **Reseller area** | App shell with a reseller switcher and a "Customers" section | Customer list and status, customer resources (read/operate per role), reports; no margins or commissions (CloudBill) |
| **Support** | Inside the portal; ticket list + conversation view | Linked resources, status, SLA indicators (Phase 18) |
| **Provider Admin** | Filament | Operations: connections, inventory, jobs/operations, orders, customers, integrations, health |

## 9. Provider Admin (Filament)

Filament stays. It gets the **installation brand** (ADR-0025) and a custom Filament theme built from the same
default token values (primary colour, radius, font) so both applications look like one product. No Vue inside
Filament, no rebuild of admin screens in Vue.

## 10. Accessibility and performance

- WCAG 2.2 AA; axe checks in component tests; every interactive element reachable and visible by keyboard; focus
  returned after dialogs; `aria-live` for operation status updates.
- Performance budget: initial JS ≤ 200 KB gzip, route-level code splitting, LCP < 2.5 s on the dashboard over a
  typical provider network; no external requests (fonts, icons, analytics) from on-premise installs.

## 11. Folder structure

```
frontend/src/
├── components/ui/        # shadcn-vue components (generated, then owned)
├── components/app/       # our compositions (§5)
├── features/<area>/      # compute, storage, network, orders, catalog, account, onboarding, reseller…
│   ├── views/ components/ composables/ api.ts
├── layouts/              # AppShell, AuthShell, OnboardingShell
├── theme/                # tokens.css, applyTheme.ts (portal config → CSS variables), fonts
├── i18n/                 # en.json …
├── api/                  # generated schema + client (unchanged)
└── app/                  # session, config, errors (existing)
```

Conventions: one feature folder per backend area; components `PascalCase.vue`; composables `useX.ts`; no direct
`fetch` outside `api/`; every view has loading, empty and error states and a component test.
