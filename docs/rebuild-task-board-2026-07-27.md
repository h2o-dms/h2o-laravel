# Two-Developer Rebuild Execution Board

Date: 2026-07-27
Last updated: 2026-07-30

This board turns the Laravel + Inertia + Vue rebuild into a practical two-developer delivery plan.

Implementation update, 2026-07-30:

- Inertia Laravel 3 and Vue 3 are installed
- Vite compiles Vue single-file components and Inertia pages
- the existing dealer and backoffice authentication flows render through
  Inertia without replacing legacy password compatibility
- separate dealer and backoffice layouts and provisional dashboards exist
- frontend build, PHP tests, Composer audit, and npm audit pass

It is based on the current legacy analysis, the migrated database, the normalized Laravel schema, and the confirmed rebuild direction:

- full rebuild, not a line-by-line port
- Laravel backend
- Inertia + Vue frontend
- dealer-scoped application
- backoffice included
- legacy credentials must keep working
- permissions will be finalized from the updated spreadsheet
- sales profitability must follow the vehicle page business logic and recalculate from real dependencies
- non-essential CMS-like legacy areas do not need to be rebuilt
- accepted business decisions are recorded in
  `docs/domain-decisions-2026-07-29.md`
- the active external website feed is documented in
  `docs/legacy-api-contract-2026-07-30.md`
- all current reports, PDFs, and forms are first-release requirements
- real-time dealer chat is a first-release requirement
- the current Dashboard and Dashboard 2.0 remain separate in the first release
- Profit & Loss is a first-release requirement
- issued invoices are immutable and corrected through credit notes
- the active legacy read-only API remains on the legacy application until the
  Laravel rebuild is approximately 90% complete

## Recommended split

Do not split by module on day one.

For the first phase, split by system responsibility:

- Dev 1: platform, data, auth, tenancy, permissions, imports, financial projections, integrations foundation
- Dev 2: Inertia shell, Vue UI system, route surface, app screens, admin screens, workflow UX

After the foundation is stable, shift into bounded domains without breaking ownership:

- Dev 1 stays primary on domain rules, persistence, actions, events, calculators, import mapping
- Dev 2 stays primary on user flows, screens, forms, grids, filters, and admin tooling UX

## Ownership rules

Use these rules to avoid early collisions:

1. Dev 1 owns migrations, importer changes, model contracts, policies, and dealer scoping in the first two sprints.
2. Dev 2 owns Inertia layouts, navigation, shared Vue components, page composition, and interaction patterns in the first two sprints.
3. No module work starts until route names, policies, and dealer scope conventions are written down.
4. UI work should consume request/response contracts from Laravel resources or DTO-like transformers, not raw ad hoc payloads.
5. Permission checks must live in policies/gates or dedicated services, never inline in Vue.
6. Sales profitability logic must have one canonical backend service. Screens only display it.

## First 36 tasks

The list below is intentionally ordered.

### Shared foundation

| # | Task | Owner | Depends on | Output |
| --- | --- | --- | --- | --- |
| 1 | Clean repo noise, fix `.gitignore`, and define what should never be committed from the Laravel workspace | Shared | none | stable working tree |
| 2 | Freeze naming conventions for routes, controllers, actions, policies, events, and Vue pages | Shared | 1 | short engineering convention note |
| 3 | Convert the legacy inventory into bounded contexts: Auth, Admin, Users, Vehicles, Sales, Quotes, Job Cards, Parts, Costs, Reports, Integrations | Shared | 2 | context map |
| 4 | Mark out-of-scope legacy areas that will not be rebuilt now, such as menu/layout/CMS-style structures | Shared | 3 | explicit exclusion list |

### Dev 1 track: backend and data foundation

| # | Task | Owner | Depends on | Output |
| --- | --- | --- | --- | --- |
| 5 | Finalize Laravel user provider against legacy password hashes and current transplanted user data | Dev 1 | 2 | login-compatible auth backend |
| 6 | Separate dealer-user and backoffice admin authentication flows and guards | Dev 1 | 5 | distinct login areas |
| 7 | Implement `DealerContext` resolver and middleware for current dealer resolution | Dev 1 | 3, 6 | dealer context service |
| 8 | Define dealer-owned model scoping conventions and apply global/local query guards where needed | Dev 1 | 7 | tenancy baseline |
| 9 | Build permission domain skeleton: roles, permissions, user access resolution, and policy wiring | Dev 1 | 6, 7 | RBAC foundation |
| 10 | Create a temporary permission seed from current known roles while waiting for the updated spreadsheet | Dev 1 | 9 | interim RBAC data |
| 11 | Validate and harden the existing importer so a fresh Laravel database can be created from migrations and fully repopulated from legacy data | Dev 1 | 7, 8 | repeatable import command and reconciliation report |
| 12 | Maintain the import normalization registry: `0 => NULL`, deletion of unusable dealer orphans, status normalization, and canonical duplicate-sale selection | Dev 1 | 11 | deterministic cleanup and import-history reports |
| 13 | Implement canonical `SalesProfitabilityCalculator` using each sale's stored VAT rate and separate actual versus finance-subsidy-inclusive profit | Dev 1 | 11, 12 | single source of truth for profit metrics |
| 14 | Add recalculation actions/events/listeners for changes in sales, vehicles, applied costs, job cards, and job card lines | Dev 1 | 13 | automatic financial refresh |
| 15 | Define audit logging for high-risk domain changes: login, impersonation, sale recalculation, import, plan changes, and admin edits | Dev 1 | 6, 9 | audit trail baseline |

### Dev 2 track: app shell and workflow UX foundation

| # | Task | Owner | Depends on | Output |
| --- | --- | --- | --- | --- |
| 16 | Build the main Inertia app shell with top-level navigation, sidebar, flash messaging, and page layout primitives | Dev 2 | 2, 3 | app shell |
| 17 | Build the backoffice/admin shell separately from the dealer app shell | Dev 2 | 16 | admin shell |
| 18 | Build login, logout, password reset, and access-denied pages using the real Laravel auth routes | Dev 2 | 5, 6, 16 | auth UI |
| 19 | Turn the legacy page and AJAX inventory into explicit route families for app and admin sections | Dev 2 | 3, 16, 17 | route map draft |
| 20 | Create shared Vue building blocks for tables, filters, pagination, forms, tabs, drawers, confirmation modals, and permission-aware actions | Dev 2 | 16 | UI kit for the rebuild |
| 21 | Create the protected current Dashboard shell and reserve a separate Dashboard 2.0 route/page; both consume shared projections | Dev 2 | 7, 16, 18 | post-login landing page and separate dashboard surfaces |
| 22 | Rebuild users list and user edit flows on top of the new auth and permission contracts | Dev 2 | 9, 20, 21 | first full CRUD slice |
| 23 | Rebuild dealer profile/settings screens, including subscription state visibility and integration placeholders | Dev 2 | 7, 17, 20 | dealer settings UI |
| 24 | Create the first Vehicles index/detail shell with room for stock, costs, sales, and service side panels | Dev 2 | 19, 20, 21 | vehicle foundation screens |
| 25 | Create the Sales detail shell that displays canonical profitability output from the backend without re-implementing formulas in Vue | Dev 2 | 13, 20, 24 | sales profitability UI |

### Shared domain convergence

| # | Task | Owner | Depends on | Output |
| --- | --- | --- | --- | --- |
| 26 | Normalize the Quotes domain contract, including `quotes` and `quote_lines`, with support for `stock`, `part`, `cost`, and `freetype` line behavior | Shared | 11, 19 | quote domain contract |
| 27 | Normalize the Job Cards contract: three statuses, global work categories, dealer pipelines, line source polymorphism, and versioned historical-line classification | Shared | 11, 19 | job card domain contract |
| 28 | Implement admin impersonation with audit logging and explicit guard boundaries | Shared | 6, 15, 17 | support/admin feature |
| 29 | Define plan/subscription middleware and feature-access strategy even if billing is not fully rebuilt yet | Shared | 9, 23 | plan access baseline |
| 30 | Create test harnesses and fixtures for auth, dealer scope, permissions, importer, and sales-profitability recalculation | Shared | 9, 11, 13, 14 | confidence baseline |

### First-release expansion

| # | Task | Owner | Depends on | Output |
| --- | --- | --- | --- | --- |
| 31 | Build the conversation domain with unique two-user direct chats, dealer-scoped participants, attachments, mentions, unread state, and authorized downloads | Dev 1 | 7, 8, 15 | chat persistence and authorization |
| 32 | Add Laravel Reverb, Echo, queued message events, channel authorization, reconnect catch-up, and notification delivery | Dev 1 | 31 | production-ready real-time backend |
| 33 | Build the Vue conversation list, thread, composer, upload, unread, presence, edit, and delete experiences | Dev 2 | 20, 31, 32 | real-time chat UI |
| 34 | Inventory every legacy report, PDF, form, and Profit & Loss output; capture a named fixture and approved reference output for each | Shared | 3, 11 | mandatory output catalogue |
| 35 | Split mandatory outputs into implementation families and add content/total assertions plus visual regression coverage | Shared | 30, 34 | output migration workstreams |
| 36 | Implement adapters and operational monitoring for Xero, Motorcheck, email, and the existing parts server API | Dev 1 | 15, 23 | phase-one integration layer |

## API transition gate

Do not start the legacy website API replacement during the foundation or
normal module sprints.

When the Laravel rebuild reaches approximately 90%:

1. identify the external company's technical contact and current source IPs
2. capture fresh sanitized request/response samples
3. confirm polling frequency, consumed fields, image source, and all filters
4. implement and contract-test the compatibility endpoint
5. run the legacy and Laravel feeds in an agreed overlap window
6. coordinate credential rotation and final cutover

The existing contract analysis remains a reference, but this gate is not a
current development dependency.

## Best execution order by sprint

### Sprint 0: stabilization

- Tasks 1 to 4

Goal:

- remove repository noise
- align language and structure
- decide what is being rebuilt and what is intentionally dropped

### Sprint 1: foundation

- Dev 1: Tasks 5 to 10
- Dev 2: Tasks 16 to 20

Goal:

- users can log in
- app/admin shells exist
- route and authorization architecture is set

### Sprint 2: data and business correctness

- Dev 1: Tasks 11 to 15
- Dev 2: Tasks 21 to 25

Goal:

- importer is reliable
- dealer scoping is real
- sales profitability is canonical
- first real workflows exist in UI

### Sprint 3: domain convergence

- Tasks 26 to 30

Goal:

- both tracks meet in real modules
- rules are not duplicated between backend and frontend
- test coverage starts protecting the rebuild

### Sprint 4 and onward: release-complete domains

- Tasks 31 to 36, split into smaller tickets after their contracts are
  reviewed

Goal:

- real-time chat is operational and dealer-isolated
- mandatory outputs are tracked and protected by fixtures
- phase-one integrations run through observable queued adapters

## What should not be split between both devs yet

Avoid dual ownership on these areas until the foundation settles:

- migrations
- importer mapping
- policy architecture
- dealer scoping rules
- sales profitability formulas
- shared Vue component conventions
- route naming conventions

If both developers touch those areas at the same time, the rebuild will slow down instead of speeding up.

## Suggested board columns

If you put this into GitHub Projects, Jira, Trello, or Notion, use these columns:

1. Backlog
2. Ready
3. Dev 1 In Progress
4. Dev 2 In Progress
5. Review
6. Blocked by Business
7. Done

## Suggested PR strategy

- one branch per task or tightly related pair of tasks
- small PRs for foundation work
- Dev 1 reviews tenancy/auth/import/domain-rule changes
- Dev 2 reviews Inertia/Vue/layout/workflow changes
- any PR that changes domain contracts should include example payloads or screen impact notes

## Current business dependencies

These items should be tracked separately because they can block correct implementation:

- updated permissions spreadsheet
- final subscription/plan matrix
- approved profitability examples and final VEMC meaning
- approved samples for every mandatory report, PDF, and form
- parts inventory valuation method
- Dashboard and Dashboard 2.0 KPI lists
- scheduler manual-time-edit rules
- timezone, active-period lock, custom-field, APR ownership, and duplicate
  part-code decisions listed in the domain decision log

## Recommended first handoff

If both developers start immediately, the cleanest split is:

- Dev 1 starts on Tasks 5, 6, and 7
- Dev 2 starts on Tasks 16, 17, and 18

Then both sync before starting Tasks 8, 9, 19, and 20.

That gives you a working login surface and an application shell very early, while the real backend foundation is being set correctly underneath.
