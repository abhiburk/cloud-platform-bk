# ADR-0036: Native helpdesk (tickets, SLA, knowledge base)

- Status: Accepted (2026-11-30)
- Implements: COMMERCIAL_CAPABILITIES.md §3 (approved design); uses ADR-0035 for notifications

## Decision

- **Helpdesk module** (layer 5): departments, categories (routing to a department), SLA policies, business hours,
  tickets, messages, attachments, linked resources, ticket events, knowledge base. Staff in Provider Admin, customers
  in the portal (`support.view` / `support.create` per customer; staff `support.view` / `support.manage` /
  `support.settings`).
- **Status**: `open` → `awaiting_staff` ↔ `awaiting_customer` → `resolved` → `closed`. A staff public reply waits for
  the customer (and records the first response); a customer reply waits for staff; customers may resolve, and reopen
  resolved tickets or closed ones within the tenant's reopen window; resolved tickets close automatically after the
  auto-close window. Closed tickets take no replies.
- **Visibility**: messages are `public` or `internal` (a database check forbids internal customer messages); portal
  responses are built from public messages only, their attachments only, and non-internal events only (assignment,
  department, SLA breaches stay staff-side). Tested.
- **Attachments**: ≤ 5 per message, ≤ 10 MB each, type from the file content (finfo) on an allow-list (images, PDF,
  text/CSV/log, ZIP — no HTML, SVG, executables) matching the extension; optional virus scanner hook (Q-23, off by
  default); private disk; downloads only through authorised routes (customers: public messages of their tickets;
  staff: `support.view`), served as attachments with `nosniff` and a sandboxing CSP.
- **SLA**: first-response and resolution targets per priority, per department or any department; counted in the
  tenant's business hours (time zone, weekdays, daily window) or real time; recalculated when department or priority
  change. A scheduler run every 5 minutes marks breaches once, escalates (priority one step up when the policy says
  so, alert to the department and assignee) and auto-closes. SLA report per priority (targets met, average first
  response).
- **Notifications**: customers via `CustomerNotifier` with the Phase 17 templates (ticket.created/replied/resolved;
  portal and email per preference); staff via tracked email to the department address and the assignee.
- **Knowledge base**: categories and articles (sanitised HTML), visibility public (also signed out) or customers,
  published flag, PostgreSQL full-text search (generated `tsvector`, GIN index).

## Consequences

Email-to-ticket (Q-24), pausing SLA while waiting for the customer, holiday calendars and per-agent queues are later
refinements. Ticket webhooks (`ticket.*`) belong to Phase 20.
