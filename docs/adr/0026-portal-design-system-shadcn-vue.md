# ADR-0026: Portal design system on shadcn-vue

- Status: Accepted (2026-11-28, owner)
- Refines: Q-20, [ADR-0014](0014-white-label-through-verified-domain-resolution-and-runtime-configuration.md)

## Context

shadcn-vue was decided for all portal UI but never installed; the portal has three views. Phases 6–10 have no screens.

## Decision

Build the design system first (Phase 10A): shadcn-vue on Reka UI, Tailwind 4 semantic tokens (OKLCH, light/dark),
@lucide/vue, TanStack Vue Table, shadcn-vue charts, vee-validate + zod, @vueuse/core, vue-i18n, self-hosted fonts.
Our compositions (`PageHeader`, `StatusBadge`, `DataTable`, `ResourceActions`, `OperationTracker`, state components)
live in `src/components/app`. Separate shells for app, auth and onboarding. Provider Admin stays Filament with a
matching theme. Details: [FRONTEND_DESIGN_SYSTEM.md](../FRONTEND_DESIGN_SYSTEM.md).

**Revision (owner, 2026-11-28):** default theme is shadcn-vue's own, base colour Neutral, unmodified; layout is the
sidebar-07 block; auth screens use the login-02 block. The DigitalOcean-style token set was dropped. Status badges use shadcn's outline Badge with a
coloured dot. Theme variations are branding settings (Phase 16, ADR-0027).

## Consequences

From 10A on, each phase ships its portal screens again (P-4). Dependencies are added only after a compatibility
check against Vue 3.5, Vite 8, Tailwind 4 and TypeScript 5.9.
