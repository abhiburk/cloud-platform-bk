# Coding standards

Extends `CLAUDE.md` §16–17. Tools and versions are verified for compatibility in Phase 1 before installing.

## 1. Backend (`backend/`)

**Stack** [Confirmed + verified in CloudBill on 2026-11-27]: PHP 8.4+, Laravel 13 (CloudBill runs 13.43), Filament 5
(5.12), Horizon 5, Scramble, Pest 5, Larastan 3, Pint. Same choices as CloudBill so both teams share habits.

**Layout**

```
backend/
  modules/<Module>/                  namespace Modules\<Module>\ (same convention as CloudBill, ADR-0020)
    <Module>ServiceProvider.php      extends Shared ModuleServiceProvider; listed in config/modules.php
    Domain/                          Models (Eloquent, internal), Enums, Events (public), Exceptions, value objects
    Application/                     use cases / services, listeners
    Contracts/                       interfaces other modules depend on (public)
    Infrastructure/                  implementations: adapters (CloudStack, CloudBill client), queries, jobs
    Http/                            Controllers (thin), Requests (Form Requests), Resources, routes/api_v1.php
    Console/                         <Name>Command.php
    Database/Migrations/             the module's own migrations
  modules/Shared/                    shared kernel: errors, request id, idempotency, outbox, inbox, audit, health
  app/                               glue only: Providers, Filament (Provider Admin)
  config/cloud-platform.php           product settings; config/modules.php lists module providers
  database/migrations/               framework tables only (queues, tokens)
  tests/Architecture, tests/Feature/<Module>, tests/Unit/<Module>
```

**Rules**
- Controllers: authorise → validate (Form Request) → call one Action → return Resource. Nothing else.
- Actions own transactions; side effects to other systems only via outbox.
- No repository layer over Eloquent (C §16). Query scopes and small query classes where a query is reused.
- Enums for every finite state; state changes through one method per aggregate that checks the transition.
- Money: never. If a value comes from CloudBill, keep the string and currency as received.
- Dates: `CarbonImmutable`, UTC; convert only at the edge.
- `declare(strict_types=1)` in all files; typed properties, params, returns.
- Exceptions: domain exceptions mapped to API problem codes in one handler.
- Naming: tables plural snake_case; module names singular nouns or established plurals as listed in module-boundaries.
- Comments explain why, not what.

**Quality gates**: `pint --test`, `phpstan` (Larastan, level fixed in Phase 1 — target max practical, start ≥ 6),
Pest, OpenAPI coverage test, architecture tests (Pest `arch()`, `tests/Architecture`): a module's Application,
Infrastructure, Http, Console and Domain models are used only by that module, `app/` glue and tests; Shared depends
on no business module; no `env()` outside config; no `dd/dump`.

## 2. Frontend (`frontend/`) [Recommended, versions verified in Phase 1]

**Stack**: Vue 3 (Composition API, `<script setup lang="ts">`), TypeScript `strict`, Vite, Vue Router, Pinia only for
truly global state (session, branding), `openapi-typescript` (+ a thin typed fetch client) generated from the backend
OpenAPI document, Vitest + Vue Test Utils, Playwright for end-to-end, ESLint (flat config, `eslint-plugin-vue`,
`typescript-eslint`) + Prettier, `vue-tsc` type check. **UI: shadcn-vue only** (Q-20) — Tailwind CSS with
CSS-variable theme tokens and Reka UI primitives; components live in `src/components/ui` (added with the shadcn-vue
CLI) and are the only building blocks for screens. No other component library. Screen designs are agreed with the
owner before building them (UI design phase).

**Layout**

```
frontend/src/
  api/          generated types + client wrapper (error → typed problem, X-Request-Id, Idempotency-Key)
  app/          bootstrap, router, branding loader, session
  components/   shared UI (Button, DataTable, EmptyState, OperationStatus, ConfirmDialog …)
  features/<area>/   compute, storage, network, billing, tickets, account — views + feature components + composables
  i18n/
```

**Rules**
- No business rules in the frontend: it shows what the API allows (capabilities, permissions returned by the API) and
  sends requests; the backend decides.
- Every API call through the client wrapper; centralised error handling; loading, empty and error states for every
  view.
- Every mutating call sends an `Idempotency-Key` generated per user intent (not per retry).
- No hardcoded brand: colours, names, logos, links from `portal/config`.
- Accessibility: semantic HTML, labels, keyboard navigation, focus management in dialogs, colour contrast checked.
- Components < ~250 lines; split by responsibility.
- No `v-html` except sanitised KB content.

## 3. Git and reviews

- Conventional commits (`feat(compute): …`); one phase = one branch; PR per meaningful step.
- Commit/push only when the owner asks (working agreement).
- Every PR: tests, docs updated, ADR if architecture changed, OpenAPI updated.
