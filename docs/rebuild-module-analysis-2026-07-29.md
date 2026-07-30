# Rebuild Module Analysis - 2026-07-29

Status: planning baseline for the Laravel + Inertia + Vue rebuild.

This document analyses the dealer application page by page, including
visible navigation, hidden pages, detail pages, document routes, background
actions, integrations, and the useful part of the global backoffice.

It supplements:

- `docs/legacy-discovery.md`
- `docs/legacy-analysis-2026-07-23.md`
- `docs/rebuild-readiness-analysis-2026-07-28.md`
- `docs/domain-decisions-2026-07-29.md`
- `docs/rebuild-task-board-2026-07-27.md`
- `docs/legacy-api-contract-2026-07-30.md`

Confirmed decisions in `domain-decisions-2026-07-29.md` take precedence over
observed legacy behavior. The legacy code is evidence of current workflows,
not an instruction to reproduce defects or accidental architecture.

No production secrets or personal data are reproduced here.

## 1. Scope and method

The analysis covered:

- every item currently rendered in the Sales, Service, and Manage menus
- every `plugins/dealer/ajax/manage/*.php` page loader
- the internal links emitted by those pages
- all 330 first-party PHP endpoints under `plugins/dealer/ajax`
- the shared dealer JavaScript that dynamically constructs endpoint paths
- document routes under `/invoice`, `/estimate`, and `/print`
- Xero, Motorcheck, email, parts search, and the old inbound API
- global conversations and universal search
- the useful dealer and system backoffice pages
- subscription checks and plan-dependent feature gates
- current local transformed data counts where they clarify active usage

The inventory deliberately excludes third-party vendor source code.

The visible menu is not the complete product. The legacy application also
contains:

- detail pages that only appear after selecting a record
- side panels loaded by JavaScript
- action-only PHP endpoints
- document renderers
- OAuth callbacks
- globally injected chat and universal search
- pages whose menu links are commented out
- newer prototypes that are reachable only by entering their URL
- older aliases still emitted by internal links

## 2. Executive conclusion

The rebuild should be a modular Laravel monolith, not a page-for-page port of
the PHP file tree.

The dealer product has these real bounded contexts:

1. identity, tenancy, access, and subscription
2. vehicle stock and acquisition
3. leads, quotes, contacts, and vehicle sales
4. service job cards and technician work
5. parts catalog, purchasing, inventory, and sales
6. finance documents, credit notes, and profitability
7. scheduling, attendance, and technician capacity
8. dealer configuration and reusable catalogs
9. reporting, saved views, custom fields, and automations
10. conversations, files, email, and notifications
11. external integrations
12. product backoffice

The target application must use explicit Laravel routes, policies, request
validation, domain services, queued integration work, and transactional
workflows. It must not expose filesystem-shaped URLs or allow direct calls to
action PHP files.

The most important architectural corrections are:

- one canonical route and vocabulary for every concept
- dealer scope enforced by the server on every operational resource
- role and permission checks enforced through policies
- immutable issued financial documents with explicit correction workflows
- inventory movements represented as a ledger
- profitability calculated by one authoritative service
- integration state separated from operational transactions
- global reference data separated from dealer-owned configuration
- exact legacy PDFs/forms reproduced from tested document view models
- current useful behavior preserved while generic CMS infrastructure is
  omitted

## 3. Legacy navigation and request architecture

### 3.1 Visible route shells

The legacy router recognizes these top-level sections:

- `/sales`
- `/service`
- `/manage`
- `/invoice`
- `/estimate`
- `/print`
- `/xero`
- `/api`
- `/dashboard`

For Sales, Service, and Manage, the top-level PHP page is mostly a shell. The
shared JavaScript derives a path such as:

`plugins/dealer/ajax/{section}/{subsection}.php?objId={id}`

The same JavaScript dynamically calls generic paths for:

- search
- side panels
- save
- delete
- archive
- restore
- duplicate checks
- default selection
- reset
- exports

This makes the current route surface implicit. It also means that menu access
and endpoint authorization can disagree.

### 3.2 Target request architecture

The Laravel application should use these route areas:

| Area | Middleware and purpose |
|---|---|
| Dealer web app | `web`, `auth`, active user, active dealer membership |
| Backoffice | `web`, `auth`, backoffice access, optional stronger MFA |
| Documents | `web`, `auth`, policy checks, streamed response |
| Xero OAuth | signed state, authenticated initiation, callback validation |
| Webhooks | dedicated signature middleware, idempotency, no browser session |
| Future external API | versioned API routes and Sanctum when required |
| Realtime broadcasting | private/presence channels with channel policies |

Each state-changing request should be a named controller action backed by a
Form Request and a policy. Examples:

- `vehicles.store`
- `vehicle-sales.book`
- `job-cards.close`
- `part-purchases.receive`
- `part-sales.issue-credit-note`
- `contacts.merge`
- `xero.connections.redirect`
- `documents.download`

Inertia page controllers should return page data. JSON endpoints should only
exist where an interactive component truly needs asynchronous data.

### 3.3 Compatibility URLs

Old browser paths can be redirected during cutover, but must not define the
new domain:

| Legacy path | Canonical target |
|---|---|
| `/sales/vehicles` | `/sales/stock` |
| `/sales/sold-cars` | `/sales/sold` |
| `/sales/purchase` | `/sales/vehicles/create` |
| `/sales/vehicle/{id}` | `/sales/vehicles/{vehicle}` |
| `/sales/book/{id}` | action on the vehicle sale workflow |
| `/sales/sell/{id}` | action on the vehicle sale workflow |
| `/manage/lead/{id}` | `/sales/leads/{lead}` |
| `/manage/lead-manager/{id}` | `/sales/leads/{lead}` |
| `/manage/quote/{id}` | `/sales/quotes/{quote}` |
| `/service/job-card/{id}` | `/service/job-cards/{jobCard}` |
| `/service/credit-parts/{id}` | credit note action under a part sale |
| `/manage/report/{id}` | `/manage/reports/{report}` |

## 4. Cross-cutting domain rules

### 4.1 Tenant ownership

Every dealer-owned record must have an unambiguous `dealer_id`.

Operational users belong to exactly one dealer. Backoffice users do not
become members of every dealer; they enter a separately authorized,
fully-audited impersonation session when support access is needed.

All route-model binding must be dealer-scoped. A valid ID from another dealer
must return 404 or 403 even if the user guesses it.

### 4.2 Roles and permissions

Operational job role and access permissions are separate concepts. The
updated permissions workbook will be the final source of truth.

Observed menu/page mismatches that must not be copied include:

| Page | Menu behavior | Loader behavior |
|---|---|---|
| Lead Manager | includes Accounts | Accounts omitted |
| Costs | Accounts shown | effectively administrator-only |
| Views | Service Manager shown | effectively administrator-only |
| Reports | broader list access | report detail excludes some list roles |
| Technicians | nested under administrator-only menu | content intended for Service Manager |
| Dashboard | administrator menu | explicit page check is commented out |

Every page, action, export, document, and broadcast channel must use the same
policy matrix.

### 4.3 Financial integrity

Legacy stored sale totals are not authoritative. The target must calculate
profitability through one service and persist a versioned projection or
snapshot for fast reporting.

Recalculation must occur after changes to:

- vehicle purchase value and purchase VAT
- sale invoice value and sale VAT
- vehicle-applied costs
- qualifying job-card lines
- part and cost adjustments
- job-card closure or reopening
- vehicle, job-card, or part credit notes
- trade-in and settlement inputs where they affect the agreed formula

The projection update should be queued after the transaction commits, with an
option to calculate synchronously when the UI must show the result
immediately. A scheduled reconciliation command must detect drift.

Finance subsidy remains a separate indicator until the business formula is
confirmed. Historical VAT calculations use the rate recorded on the
transaction, not a fixed divisor.

### 4.4 Financial document lifecycle

Invoices, estimates, quotes, purchase invoices, and credit notes should have:

- explicit type
- dealer-scoped numbering
- issue date
- status
- counterparty snapshot
- line snapshots
- VAT rate, net, VAT, and gross amounts
- original document relationship for credit notes
- issue and void audit events
- immutable rendered snapshot or reproducible versioned template
- integration status separate from document status

Issued invoices are immutable. Financial corrections must be represented by a
credit note and, where required, a replacement invoice. Issued invoice values
must not be silently edited or reopened.

Quotes are the explicit exception: the business allows an issued quote to be
edited. Every change and send must be audited, and a historical email should
retain the exact PDF that was attached where practical.

Document numbers are plain numeric sequences with no annual reset or year
component. Each dealer has an independent counter for each document family.
Allocation must be transactional, concurrency-safe, and never reuse a number.

The current cross-domain Invoices page should remain a read hub. It should
not become one polymorphic write table that obscures the authoritative
vehicle, job-card, part, or overhead transaction.

### 4.5 Files

The rebuild needs one attachment service with:

- private storage keys rather than public raw paths
- original filename
- MIME type
- byte size
- checksum
- uploader
- dealer ownership
- attachment purpose
- timestamps
- authorization on upload, preview, and download
- malware scanning hook

Documents can then be related to vehicles, job cards, conversations, parts
transactions, overheads, or other supported records through explicit
attachment relations.

### 4.6 Audit and idempotency

High-value operations must be transactional and auditable:

- vehicle purchase, booking, sale, return, and credit
- job-card closure and reopening
- stock receipt, consumption, sale, return, and adjustment
- contact merge
- quote acceptance
- invoice issue
- Xero publish/retry
- impersonation
- plan changes

Requests that can be retried by a browser, queue, or webhook need an
idempotency key or a unique business constraint.

## 5. Sales

### 5.1 Current Stock

#### Legacy responsibility

Visible path: `/sales/vehicles`

Current Stock is both the active vehicle list and the entry point to the
largest aggregate in the application.

The list includes:

- active stock only
- dealer-scoped saved views and column selection
- search and multiple filters
- stock list and vehicle category filters
- custom fields
- exports
- stock and value KPIs
- navigation to the vehicle detail

The vehicle detail includes:

- registration, chassis, make, model, derivative, fuel, body, colour, year
- purchase, retail, VAT, stocking, key location, and supplier data
- extras, technical specifications, and exciting features
- stock list and vehicle category
- notes and audit history
- applied costs
- related job cards
- documents and images
- Motorcheck lookup
- Xero state/actions
- booking, sale completion, archive, delete, and vehicle credit
- SIMI, windscreen, VRT, sales sheet, and invoice outputs

Registration and chassis are checked for duplicates only in active stock.
That is consistent with the confirmed rule that a returning trade-in creates
a new stock cycle.

#### Internal links and transitions

| From vehicle | Destination or action |
|---|---|
| Book | legacy `/sales/book/{vehicle}` |
| Complete Sale | legacy `/sales/sell/{vehicle}` |
| Create Job Card | `/service/job-card/0/{registration}` |
| Related Job Card | `/service/job-card/{jobCard}` |
| Customer/Supplier | `/manage/contact/{contact}` |
| SIMI | `/print/vehicle/{vehicle}` |
| Windscreen | `/print/windscreen/{vehicle}` or portrait variant |
| VRT | `/print/vrt17/{report}` where applicable |
| Vehicle invoice | `/invoice/vehicle/{sale}` |
| Sales sheet | `/invoice/sales-sheet/{sale}` |
| Xero | direct AJAX actions and Xero side panel |

#### Target model and routes

Recommended core concepts:

- `vehicles`: one row per acquisition/stock cycle
- `vehicle_specs`
- `vehicle_extras`
- `vehicle_documents`
- `vehicle_notes`
- `vehicle_cost_entries`
- `vehicle_status_history`
- `vehicle_price_history`
- `stock_lists`
- `vehicle_categories`
- `key_positions`
- optional `previous_vehicle_id`

Recommended page routes:

- `sales.stock.index`
- `vehicles.create`
- `vehicles.show`
- `vehicles.edit`
- `vehicles.documents.store`
- `vehicles.archive`
- `vehicles.restore`
- `vehicle-sales.create`
- `vehicle-sales.book`
- `vehicle-sales.complete`
- `vehicle-credit-notes.create`

#### Rebuild requirements

- Do not put every field on the `vehicles` table merely because the legacy
  object is wide.
- Keep registration and chassis unique only among active stock cycles.
- Record all status transitions rather than overwriting history.
- Treat key assignment as a constrained relation to a key position.
- Replace direct Xero operations with queued integration commands.
- Trigger profitability recalculation through domain events.
- Move automation execution out of the vehicle controller.
- Preserve exact required vehicle documents through dedicated document view
  models.
- Keep all monetary values as decimal minor-unit-safe fields, never floats.

### 5.2 Sold Stock

#### Legacy responsibility

Visible path: `/sales/sold-cars`

Sold Stock lists booked and completed vehicle transactions and exposes:

- date and status filters
- salesperson and customer data
- vehicle and invoice values
- payment method and finance details
- profit figures
- saved views and exports
- links back to the vehicle and documents

The booking flow currently writes a sale with legacy status `booked`. The
confirmed target status is `awaiting_invoice`.

Sale completion:

- changes the vehicle to sold
- finalizes customer and sales data
- handles trade-in data
- can move a trade-in vehicle into stock
- records deposits, settlement, warranty, and finance details
- updates Xero and document state
- recalculates stored profitability

#### Target model

Recommended concepts:

- `vehicle_sales`
- `vehicle_sale_status_history`
- `vehicle_sale_deposits`
- `vehicle_sale_trade_ins`
- `vehicle_sale_finance`
- `vehicle_sale_settlements`
- `vehicle_sale_custom_values`
- `vehicle_credit_notes`
- profitability projection/snapshot

A vehicle should have no more than one canonical ordinary live sale for its
stock cycle. Duplicate legacy sales are imported using the accepted
highest-`saleId` rule after credit rows have been separated.

#### Required statuses

Recommended initial state machine:

- `awaiting_invoice`
- `sold`
- `cancelled` only if the business confirms a cancellation workflow
- `credited` or `partially_credited` only if represented by issued credit
  documents

Legacy `booked` is normalized to `awaiting_invoice`.

#### Rebuild requirements

- Build sale completion as one transaction.
- Never recalculate from legacy stored profit columns.
- Keep the physical vehicle stock cycle distinct from trade-in acquisition.
- Store customer, address, tax, and vehicle document snapshots at issue time.
- Keep finance subsidy as a separate metric.
- Issue corrections through vehicle credit notes rather than negative sales.
- Define exactly when a completed sale becomes immutable.

### 5.3 Add a Vehicle

#### Legacy responsibility

Visible path: `/sales/purchase`

This is the acquisition form for:

- vehicle identity
- supplier
- purchase date and price
- purchase VAT
- retail price
- stocking and key assignment
- vehicle metadata
- technical data
- custom fields
- Motorcheck-assisted lookup

The existing flow also enforces plan stock limits and active-period rules.

#### Target flow

Use a dedicated acquisition application service:

1. authorize vehicle creation
2. validate active-stock registration/chassis uniqueness
3. resolve or create the supplier contact
4. create the vehicle stock cycle
5. create purchase/valuation data
6. assign stock list, category, and key position
7. persist custom values
8. write the acquisition audit event
9. dispatch automations after commit
10. optionally queue Motorcheck enrichment

The UI can remain one Inertia form, while the backend keeps the operation
transactional.

#### Rebuild requirements

- Plan limits must be feature/limit records, not string comparisons against
  plan names.
- Active accounting period validation belongs in a reusable financial guard.
- Motorcheck lookup must be optional; manual entry must remain possible.
- Supplier and customer contacts remain the same contact domain with explicit
  roles.

### 5.4 Lead Manager

#### Legacy responsibility

Visible path: `/manage/lead-manager`

Despite its current location, Lead Manager is a Sales module.

The list includes:

- open, closed, and converted leads
- salesperson ownership
- search, views, and exports
- lead notes
- duplicate checks
- links to lead details

The lead detail includes:

- prospect identity and communication data
- assignment
- notes and activity
- vehicles viewed
- stock links plus vehicle snapshots
- quotes
- email
- duplicate, merge, close, and conversion actions
- conversion to a new contact or linkage to an existing contact

Quotes:

- always belong to a lead
- may contain `stock`, `part`, `cost`, or `freetype` lines
- use `line_link_id` only when the selected type references a source record
- render a PDF and can be emailed

#### Internal links

| From lead | Destination |
|---|---|
| Viewed stock vehicle | vehicle detail |
| Existing contact | contact detail |
| Create/view quote | quote editor/detail |
| Quote document | lead quote PDF |
| Convert | contact creation/linking workflow |
| Duplicate result | lead detail |

The legacy still emits both `/manage/lead/{id}` and
`/manage/lead-manager/{id}`. The target must use one canonical lead route.

#### Target model and routes

Recommended concepts:

- `leads`
- `lead_assignments` if ownership history is required
- `lead_notes` or unified activities
- `lead_vehicles`
- `lead_status_history`
- `quotes`
- `quote_lines`

Recommended routes:

- `sales.leads.index`
- `sales.leads.create`
- `sales.leads.show`
- `sales.leads.update`
- `sales.leads.close`
- `sales.leads.convert`
- `sales.leads.merge`
- `sales.leads.vehicles.store`
- `sales.quotes.create`
- `sales.quotes.show`
- `sales.quotes.update`
- `sales.quotes.issue`
- `sales.quotes.email`

#### Rebuild requirements

- Preserve the lead after conversion and link it to the resulting contact.
- Preserve quote and viewed-vehicle history through conversion.
- Use a typed source reference for quote lines; `freetype` has no source ID.
- Do not use a raw polymorphic ID without validating type and dealer.
- Allow an issued quote to be edited without creating a replacement quote.
- Audit quote edits and retain the PDF attached to historical sends where
  practical.
- Confirm lifecycle statuses and expiry behavior before implementing
  acceptance.
- Move Lead Manager to the Sales navigation while preserving a cutover
  redirect from the legacy path.

## 6. Service

### 6.1 Job Cards

#### Legacy responsibility

Visible paths:

- `/service/job-cards`
- `/service/job-card/{id}`

The list includes:

- status, pipeline, global work category, technician, and date filters
- saved views and exports
- archive behavior
- creation of a new job card

Confirmed job-card statuses are:

- `active`
- `awaiting_approval`
- `closed`

Legacy `back order` is normalized to `active`. Stale `cancelled` code branches
must not silently become a target status.

The job-card detail includes:

- customer or stock-vehicle context
- vehicle snapshot and editable service details
- complaints/faults/instructions
- typed lines
- work outstanding and work carried out
- technician assignment
- schedule entries and time records
- global work category
- dealer-owned pipeline
- files
- logs
- estimate and invoice
- email
- Xero
- print forms

Current typed source lines use:

- `part` -> dealer part record
- `cost` -> dealer reusable cost record

Historical labels include Parts, Labour, Sublet, Tyres, valeting, VEMC, and
other classifications documented in `domain-decisions-2026-07-29.md`.

#### Internal links and transitions

| From job card | Destination or action |
|---|---|
| Contact | contact detail |
| Stock vehicle | vehicle detail |
| Schedule | scheduler, optionally prefilled |
| Invoice | `/invoice/job-card/{jobCard}` |
| Estimate | `/estimate/job-card/{jobCard}` |
| Print | `/print/job-card-new/{jobCard}` |
| Technician | assignment/send action |
| Xero | invoice publish/retry |
| Files | upload/delete endpoints |

#### Target model

Recommended concepts:

- `job_cards`
- `job_card_status_history`
- `job_card_lines`
- `job_card_faults`
- `job_card_work_items`
- `job_card_technician_assignments`
- `job_card_documents`
- `job_card_time_entries`
- `job_card_schedule_entries`
- `job_card_pipeline_id`
- `job_card_work_category_id`
- `job_card_credit_notes`

The customer vehicle snapshot should remain valid even when the record is not
dealer stock. A job card may reference a known contact vehicle where one
exists, but issued documents still use snapshots.

#### Rebuild requirements

- Use a state transition service for close/reopen/approval.
- Closing must consume inventory exactly once.
- Inventory and applied-cost effects need idempotency keys.
- Closing and crediting must trigger profitability updates when the job card
  belongs to a stock/sold vehicle.
- Global work categories and dealer pipelines must remain different concepts.
- Enforce authorization on every line, file, timer, and schedule action.
- Do not copy the current list bug that treats global work categories as
  dealer-owned.

### 6.2 Parts

#### Legacy responsibility

Visible path: `/service/parts`

The parts catalog combines:

- current stock
- booked/reserved stock
- movement/history
- part code and description
- bin
- supplier
- cost and retail pricing
- VAT
- depreciation
- Xero mappings
- links to purchases, sales, and job-card consumption

The current code includes runtime schema changes in request paths. Those
must be removed entirely from the rebuilt application.

#### Target model

Recommended concepts:

- `parts`
- `part_supplier_links` if multiple suppliers are required
- `part_price_history`
- `part_inventory_movements`
- `part_purchase_orders`
- `part_purchase_lines`
- `part_sales`
- `part_sale_lines`
- `part_credit_notes`
- `part_credit_note_lines`

The inventory ledger should represent:

- opening import balance
- supplier receipt
- supplier return
- job-card consumption
- retail sale
- customer return
- manual adjustment
- stocktake adjustment

The displayed balance is a projection of movements, not an independently
edited truth.

Quotes do not reserve inventory. Open and awaiting-approval job cards also do
not reserve or reduce stock. Job-card part quantities are consumed only when
the job card is closed.

#### Rebuild requirements

- Decide the valuation method before implementing profitability.
- Decide whether part codes are unique per dealer, supplier, or neither.
- Normalize VAT into rate, net, VAT amount, and gross fields.
- Preserve historical source-line labels separately from normalized type.
- Replace duplicated credit code with shared domain services.
- Wrap the temporary external parts search server in an interface so its
  source can later be replaced without changing the UI.

### 6.3 Buy Parts

#### Legacy responsibility

Visible path: `/service/buy-parts`

The page handles:

- supplier selection
- invoice or supplier credit note
- purchase reference/date
- part search
- optional new part creation during invoice entry
- quantity, price, VAT, and totals
- stock adjustment
- Xero tracking and publishing
- purchase PDF

#### Target flow

Separate draft purchase order, receipt, and supplier document concepts only
if the business uses them independently. At minimum:

1. create a draft purchase
2. add validated part lines
3. issue/post the supplier invoice
4. create inventory receipt movements
5. store document snapshots
6. queue Xero publishing

A supplier credit note must reference the purchase or affected lines and
create reversing inventory movements.

#### Internal links

- supplier contact detail
- part detail
- purchase PDF
- Xero state/retry
- linked job-card/part history where applicable

### 6.4 Sell Parts

#### Legacy responsibility

Visible path: `/service/sell-parts`

The page handles:

- customer selection
- quote or invoice mode
- part lines
- stock availability and tolerated negative quantity
- discounts and VAT
- totals
- Xero
- parts invoice PDF
- customer credit note
- reopening an existing sale in view/credit mode

#### Target flow

Recommended lifecycle:

- `draft`
- `quoted`
- `approved`
- `issued`
- `partially_credited`
- `credited`
- `void` only under an explicit policy

Issuing a sale creates inventory movements. Approving a quote must be
idempotent and must not consume stock twice.

#### Internal links

- customer contact
- part detail
- invoice PDF
- source quote
- credit note
- Xero publish/retry
- invoice hub

#### Rebuild requirements

- Centralize stock availability checks.
- Do not reserve stock for parts quotes.
- Consume job-card parts transactionally and idempotently on closure.
- Define the negative-stock tolerance and who may override it.
- Credit notes must reverse quantities and financial values through ledger
  entries, not mutate the original invoice.

### 6.5 Scheduler

#### Legacy responsibility

Visible path: `/service/schedule`

The scheduler is a technician resource calendar supporting:

- day/resource view
- technician rows
- job search
- schedule creation
- drag, move, and resize
- deletion
- status display
- job faults/instructions preview
- print
- start/stop timing
- opening hours
- breaks
- technician absence
- target hours

`opening_times.group_id` and `target_hours.group_id` are grouping/recurrence
tokens. They are not pipeline category IDs.

One job card may have multiple technicians and multiple schedule entries,
including simultaneous assignments when the operational workflow requires
them.

#### Target model

Recommended concepts:

- `schedule_entries`
- `technician_assignments`
- `time_entries`
- `dealer_opening_hours`
- `dealer_closure_events`
- `technician_absences`
- `technician_target_hours`
- `dealer_break_rules`

Store all timestamps in UTC and render in the dealer timezone once the
timezone rule is confirmed.

#### Rebuild requirements

- Use one schedule API behind the Inertia calendar component.
- Support multiple technician assignments and schedule entries per job card.
- Allow the same technician to have overlapping schedule entries and show the
  overlap clearly without blocking the save.
- Technician PIN is only for technician clocking.
- Manual time changes need permission and audit history.
- Realtime updates are useful for schedule changes but are separate from chat.
- Printing should use a dedicated schedule document route.

## 7. Manage

### 7.1 Dashboard

#### Legacy responsibility

Visible path: `/manage/dashboard`

The current dashboard performs large server-side aggregations with unlimited
memory and no reliable active role check. It includes:

- current stock KPIs
- sold stock and profitability
- job cards
- reconditioning/labour
- parts
- technician performance
- salesperson performance
- date filtering

A second hidden `/manage/dashboard2.0` prototype adds:

- Dealership, Sales, and Service Performance tabs
- make, category, fuel, salesperson, technician, and date filters
- best/worst sales
- technician and warranty metrics
- separate duplicated profitability formulas

The two implementations are not consistent and neither should be ported
directly.

#### Target direction

Keep the two dashboards as separate Inertia pages in the first release:

- current Dashboard
- Dashboard 2.0

Both must read trusted shared projections:

- stock snapshot
- sales profitability projection
- service throughput projection
- technician utilization projection
- parts inventory/sales projection

Dashboard queries should read aggregates, not recalculate the complete
business history during each web request.

The two pages may have different KPI selections and layouts, but they must not
carry separate profitability or financial formulas. A future merge can be
considered after the initial release.

### 7.2 Dealer Info

#### Legacy responsibility

Visible path: `/manage/dealer`

The page currently combines:

- dealer identity and address
- email and contact settings
- invoice/footer data
- TAN
- technician profile-data flag
- logo
- warranty/invoice PDF attachment
- additional addresses
- currency
- operational feature settings
- active financial period
- parts tolerance and depreciation
- opening hours and breaks
- subscription information

Billing endpoints for plan change, payment method, and plan selection exist,
although their links are not clearly part of the current Dealer Info page.

#### Target direction

Split this into tabs or child routes:

- General
- Addresses
- Branding and Documents
- Financial Settings
- Service Settings
- Opening Hours and Breaks
- Billing and Subscription
- Integrations

Secrets must never be returned to the Inertia page after storage.

### 7.3 My Profile

#### Legacy responsibility

Visible path: `/manage/profile`

For ordinary users it contains:

- name
- email
- password
- landing page
- favorites

For Sales users it also contains performance information.

For technicians it is effectively an operational workbench:

- assigned job cards
- start/stop/complete actions
- work outstanding
- work carried out
- service profile details
- job-card documents
- technician performance

#### Target direction

Split the concepts:

- `/profile`: account settings and password
- `/my-work`: role-aware operational home
- `/my-work/technician`: assigned work and clocking
- `/my-work/sales`: personal sales/leads metrics

Technicians can still land directly on their workbench.

### 7.4 Users

#### Legacy responsibility

Visible path: `/manage/users`

The dealer user area supports:

- create/edit
- role
- permissions/access level
- active/inactive status
- color
- technician PIN
- password/reset
- technician absence and availability
- target hours and carry-over
- technician display order
- delete

The current Tap plan contains a one-user limit.

#### Target model

Recommended concepts:

- `users`
- `dealer_memberships` only if future multi-dealer membership becomes
  necessary; currently direct `dealer_id` is sufficient
- `roles`
- `permissions`
- role/permission assignments
- `technician_profiles`
- `technician_target_hours`
- `technician_absences`
- password reset/invitation state

Users without a legacy password receive an unusable random password hash and
can later use an administrator-issued reset. Technician PINs are not login
passwords.

#### Rebuild requirements

- Import existing password hashes unchanged.
- Keep dealer app login and backoffice access-area checks distinct.
- Enforce user limits through subscription limits.
- Soft-disable users rather than deleting operational history.
- Use the updated permission workbook before final policies are frozen.

### 7.5 Contacts

#### Legacy responsibility

Visible paths:

- `/manage/contacts`
- `/manage/contact/{id}`

Contacts support:

- customer and supplier roles
- personal/company identity
- address and communication data
- GDPR and communication preferences
- custom fields
- notes and email
- vehicle history
- service history
- part transactions
- sales
- deposits
- Xero contact linkage
- duplicate detection
- archive
- merge
- links to lead quotes/history

The legacy merge operation updates multiple domains and deletes the source
contact.

#### Target direction

Use a transactional merge service that:

- selects a canonical contact
- records the source contact and field choices
- moves all supported relations
- resolves conflicting Xero IDs explicitly
- preserves an auditable merge record
- redirects old IDs to the canonical record internally
- never loses issued-document snapshots

Contacts may hold several roles rather than one mutually exclusive type.

### 7.6 Costs

#### Legacy responsibility

Visible path: `/manage/costs`

These are reusable cost definitions, not posted transaction rows. Current
categories include:

- Reconditioning
- Administration
- Taxes & Charges
- Warranty
- Service Aftersales
- Overheads
- Quote Add ons

Fields include:

- name/description
- default amount
- VAT
- Xero mapping
- status

Costs can be applied to vehicles and referenced by typed job-card and quote
lines.

#### Target direction

Name the target concept `cost_catalog_items` or `service_cost_items`, not
simply `costs`, to distinguish templates from posted expense/cost entries.

Issued transaction lines must snapshot description, amount, VAT, and account
mapping rather than depend on later edits to the catalog item.

### 7.7 Invoices

#### Legacy responsibility

Visible path: `/manage/invoices`

This is a cross-domain document hub, not a single legacy invoice aggregate.
Its active tabs include:

- vehicle invoices
- service invoices
- parts invoices
- parts purchase documents
- overhead documents
- lead quotes

Actions include:

- open PDF
- navigate to source record
- create credit note
- approve a part quote
- email
- publish/retry Xero
- delete in some legacy flows
- bulk PDF download
- XLS export

#### Target direction

Create a read projection such as `financial_document_index` or a query service
that unifies common columns:

- document type
- document number
- issue date
- counterparty
- net/VAT/gross
- status
- source route
- PDF route
- Xero state

Domain writes remain in Vehicle Sales, Service, Parts, and Overheads.

### 7.8 Overheads

#### Legacy responsibility

Visible path: `/manage/overheads`

The page supports:

- supplier
- transaction date
- reference
- lines
- quantity, price, VAT, and Xero account/tracking
- totals
- document upload code
- PDF
- Xero
- active-period enforcement

Only one row exists in the current local transplant, so low local usage must
not be mistaken for an unused production feature.

#### Target direction

Recommended concepts:

- `overhead_transactions`
- `overhead_lines`
- `overhead_documents`
- `overhead_credit_notes` if required

Use the same financial period guard and immutable issue behavior as the other
financial domains.

### 7.9 Custom Fields

#### Legacy responsibility

Visible path: `/manage/custom-fields`

Supported sections:

- contacts
- current stock
- parts
- sold cars
- lead manager

Supported types:

- text
- date
- dropdown
- traffic light

Fields also have required/status/options metadata.

The local transplant has four active custom fields. There are also three
`custom-categories`, but the current editor does not expose a working category
control; JavaScript references controls that are not present.

#### Target direction

Normalize section names:

- `contacts`
- `vehicles`
- `parts`
- `vehicle_sales`
- `leads`

Use:

- `custom_field_definitions`
- `custom_field_options`
- typed `custom_field_values`

Do not store every value in one unvalidated JSON object. The server must
validate type, required state, dealer ownership, and allowed option.

Custom categories should only be rebuilt if grouping custom fields is still a
real requirement.

### 7.10 Views

#### Legacy responsibility

Visible path: `/manage/views`

Saved views define selected columns for:

- contacts
- job cards
- parts
- sold cars
- stock
- lead manager

They can be:

- user-owned
- system-provided
- shared

The current local transplant has 44 views. Section labels are inconsistent,
including `sold cars`, `lead manager`, and `leads`.

#### Target direction

Saved views should contain versioned, validated query/UI configuration:

- normalized resource
- selected columns
- filters
- sort
- visibility
- owner
- shared/system flags
- schema version

Unknown or removed legacy columns must be reported during import.

### 7.11 Reports

#### Legacy responsibility

Visible paths:

- `/manage/reports`
- `/manage/report/{id}`

The current report builder stores:

- report type
- fields
- rules
- sharing
- status

The current local transplant contains 26 report definitions across:

- after sales database
- contacts
- job cards
- parts
- sales database
- sold cars
- sold vehicles
- stock
- stock number

The renderer also contains invoice and attendance branches. Some saved report
type names do not match the renderer's accepted names. Rendering and export
duplicate thousands of lines of query logic.

#### Target direction

Create a report registry:

- one stable report type key
- one field catalog
- one filter catalog
- one policy
- one query object
- shared HTML/XLS/PDF data source

Saved report definitions should reference stable field keys, not display
labels. Each report definition needs a schema version and an import warning
when a legacy key cannot be mapped.

All current required outputs must remain available, but the exact scope of
the user-editable report builder still needs confirmation.

### 7.12 Automations

#### Legacy responsibility

Visible path: `/manage/automations`

Only the stock section is currently active.

Observed conditions:

- Purchase Price
- Marked Ready for Sale
- Vehicle Category

Observed actions:

- Add Cost
- Add Job Card from Template

Automations execute during vehicle save. There are two in the current local
transplant.

#### Target direction

Use versioned event-driven rules:

- trigger event
- conditions
- ordered actions
- active state
- dealer
- execution log
- idempotency key
- failure/retry state

The initial target can support only the observed stock triggers/actions while
the data model leaves room for more. Execution should happen after the source
transaction commits.

### 7.13 Payment Partners

#### Legacy responsibility

Visible path: `/manage/payment-partners`

The source is currently the finance-company table. A partner has:

- identity/address/contact data
- Xero contact
- status
- send-invoice flag
- warranty flag

Partners are used by financed vehicle sales and warranty job-card invoicing.

#### Target direction

Keep one partner organization directory to avoid duplicating an institution
that provides finance and also accepts warranty claims. Give each partner
explicit capabilities:

- `finance_provider`
- `warranty_claim_recipient`

Vehicle-finance and warranty-claim workflows remain separate and filter the
directory by the required capability.

### 7.14 Keyboards

#### Legacy responsibility

Visible path: `/manage/keyboards`

This means physical key boards/cabinets, not computer keyboards. A board has:

- name
- number of positions
- status
- vehicle occupancy by position

The current code hard-codes a maximum of two boards, while the local
transplant contains three rows. That contradiction needs a business answer.

#### Target direction

Prefer the unambiguous name:

- `key_boards`, if users call them boards
- `key_cabinets`, if that is the real physical object

Use `key_positions` with a unique `(key_board_id, position)` constraint and a
unique active vehicle assignment.

### 7.15 Stock Lists

#### Legacy responsibility

Visible path: `/manage/categories`

The label is Stock Lists and the legacy table is
`sys_dealer_categories`. This is not Vehicle Categories.

A stock list has:

- dealer
- name
- order
- status/availability through the legacy lifecycle

Vehicles use the list for organization and lender stock reconciliation.

#### Target direction

Rename the target table to `stock_lists`. Do not retain the vague target name
`categories`.

### 7.16 Job Card Pipelines

#### Legacy responsibility

Visible path: `/manage/pipelines`

Pipelines are dealer-owned and customizable. They include:

- name
- status
- default flag
- applicable job-card status

They are operational workflow columns/stages and must remain distinct from
global work categories.

#### Target direction

Use:

- `job_card_pipelines`
- unique default pipeline per dealer and applicable status
- explicit ordering if the UI will display a board

The global six work categories belong in `job_card_work_categories`.

### 7.17 Email Templates

#### Legacy responsibility

Visible path: `/manage/email-templates`

Observed template types:

- Sales Invoice
- Parts Invoice
- Service Invoice
- Repairs Quote
- Parts Quote
- Lead Quote

Templates include:

- alias/type
- subject
- reply address
- body
- placeholders

The current local transplant has 13 templates.

#### Target direction

Use dealer-owned versioned templates with:

- stable purpose key
- subject
- HTML body
- plain-text fallback
- reply-to setting
- validated placeholder registry
- preview/test-send
- active version

Email sends should be queued, logged, and related to their source record.

### 7.18 Vehicle Categories

#### Legacy responsibility

Visible path: `/manage/vehicle-types`

The legacy table is `sys_dealer_vehicle_types`. It contains:

- dealer-owned name
- classification such as new, used, balance sheet, or other
- Xero purchase/sales codes
- KPI inclusion flags

This is not a stock list.

#### Target direction

Use `vehicle_categories` and snapshot the accounting mapping on issued
transactions where historical reproducibility requires it.

### 7.19 Technicians

#### Legacy responsibility

Visible path: `/manage/technicians`

This page only reorders users whose operational role is technician and links
back to Users. The real technician workspace is embedded in My Profile.

There is also a hidden/stale `/service/technician-job-cards` page.

#### Target direction

- Keep technician creation/editing under Users.
- Put capacity, absences, target hours, and ordering in a Service Team page.
- Put assigned work and clocking in My Work.
- Do not rebuild a second technician job-card list unless it provides a
  confirmed workflow not covered by My Work.

## 8. Hidden and unlinked dealer pages

| Legacy page/route | Finding | Proposed treatment |
|---|---|---|
| `/manage/integrations` | Functional Motorcheck, Xero, and old inbound API settings | Rebuild as a visible dealer settings area |
| `/manage/dashboard2.0` | Newer dashboard prototype with duplicate formulas | Rebuild as a separate first-release page using shared projections |
| `/manage/profit-loss` | Large hidden P&L implementation | Required in v1; rebuild from canonical finance projections |
| `/manage/stock-check` | Lender CSV/chassis stock reconciliation | Defer until after the first release |
| `/manage/vat-rates` | Dealer VAT configuration with purchases/sales types | Rebuild as dealer-owned settings with baseline seed records |
| `/manage/pipelines-categories` | CRUD for what is now six global work categories | Replace with seeded global reference data; optional backoffice control |
| `/manage/custom-categories` | Disconnected custom-field grouping subsystem | Omit unless grouping is confirmed |
| `/service/technician-job-cards` | Older technician list | Merge into My Work |
| `/manage/lead/{id}` | Older lead alias still emitted internally | Redirect to canonical Sales lead route |
| `/manage/quote` and `/manage/quote/{id}` | Quote create/detail flow | Move to Sales quote routes |
| `/change-plan` | Subscription flow | Move under Dealer Settings > Billing |
| `/add-payment-method` | Stripe payment method flow | Move under Dealer Settings > Billing |
| `/select-plan` | Plan selection flow | Move under Dealer Settings > Billing |
| `/dashboard` | Top-level route expects a missing theme implementation | Omit |
| `/manage/bulk-upload` | Commented menu item with no established active flow | Omit unless a new requirement is supplied |
| `/xero` | OAuth callback/connection surface | Rebuild as integration callback routes |
| `/api` | Active read-only secret/IP-restricted inbound API | Rebuild with a compatibility and cutover plan |

### 8.1 VAT rates

The local transformed data contains 28 VAT rows:

- 15 purchase rates
- 13 sales rates
- no local overhead-specific rates

The legacy code confirms that VAT rows belong to one dealer. Dealer
provisioning creates eight baseline rows, which then become ordinary
dealer-owned configuration.

The target `ProvisionDealer` workflow must clone a versioned baseline set.
Historical transactions snapshot their applied VAT values so later rate edits
do not alter issued documents.

The overhead UI nevertheless expects overhead VAT behavior. The target must
not infer a complete tax model from this local snapshot.

### 8.2 Stock reconciliation

The hidden stock-check page:

- uploads a lender CSV in the browser
- matches chassis numbers
- compares stock lists
- flags unmatched records
- exports XLS/PDF
- can update stocking balances

This is a real operational workflow, not generic CMS code, but it is
explicitly deferred until after the first release.

### 8.3 Profit and loss

The hidden P&L page combines:

- dealer sales
- service income/cost
- overheads
- gross and net views
- date filters

It is required in the first release. It depends on legacy formulas and
contains incomplete parts stock movement handling, so it must consume trusted
accounting projections or a ledger rather than porting the current formulas.
Internal issued documents and financial movements are the source of truth.
Xero is used to reconcile and report differences.

## 9. Global functions without a menu item

### 9.1 Universal Search

The global search currently returns links to:

- current stock
- sold stock
- archived vehicles
- contacts
- job cards
- lead quotes/leads

The target search must:

- enforce the user's resource policies
- enforce dealer scope before returning result metadata
- return canonical routes
- index normalized registration/chassis/contact/document references
- avoid leaking another dealer's existence through counts or suggestions

### 9.2 Conversations

Conversations are injected globally rather than opened from a menu page.

Current behavior includes:

- direct and group conversations
- participant search
- unread state
- messages
- edit/delete timestamps
- text, file, image, and tag message types
- tags to stock, sold vehicles, job cards, contacts, and leads
- polling every few seconds
- leaving a group

Confirmed target behavior:

- a direct conversation has exactly two participants
- the same dealer/user pair has one direct conversation
- ordinary dealer users cannot converse across dealers
- backoffice users do not participate as ordinary dealer members
- messages are realtime
- attachments use a dedicated table/service

Recommended target:

- Laravel Reverb
- Laravel Echo in Vue
- private conversation channels
- private per-user notification channels
- database notifications for durable unread state
- authorized attachment download
- explicit message references instead of unvalidated arbitrary tag content

## 10. Documents, PDFs, forms, and exports

All current reports, PDFs, and forms are confirmed as required for the first
release with the current layouts preserved.

### 10.1 Route families found

Invoice/document routes include:

- vehicle invoice
- vehicle credit note
- sales sheet
- job-card/service invoice
- job-card estimate
- parts invoice
- parts purchase document
- lead quote
- overhead document
- quote approval
- email
- single/bulk download
- XLS export

Print routes include:

- old and new job-card print
- SIMI vehicle forms
- portrait and landscape windscreen sheets
- VRT17
- schedule print

### 10.2 Target document architecture

Use:

- one document controller per domain or a typed document dispatcher
- policy checks against the source aggregate
- dedicated document view models
- versioned Blade templates
- snapshot tests for calculated data
- rendered PDF visual regression tests
- stable filenames and content types
- streamed downloads
- queued email delivery
- private stored copies where legal/audit requirements demand immutability

The HTML page and XLS/PDF export must share the same query object and
calculation source. The rebuild must not repeat the legacy report divergence.

### 10.3 Document acceptance

For every existing template:

1. collect sanitized fixtures
2. render legacy and Laravel output
3. compare data fields
4. compare pagination
5. compare logos, terms, headers, and footers
6. compare VAT and totals
7. verify authorization
8. verify email attachment output

## 11. Integrations

### 11.1 Xero

Current uses include:

- OAuth connect/disconnect
- connection state
- contact search/linking
- account/bank/tracking lookup
- vehicle invoice and credit note
- service invoice
- part sale and purchase
- overhead transaction
- retry/download behavior
- global backoffice contact sync

Target architecture:

- dealer-specific connection
- encrypted refresh/access token storage
- OAuth state with dealer and initiating user
- queued publish/sync jobs
- integration operation log
- provider ID stored separately from domain status
- idempotent document publish
- retry policy and actionable failure state
- webhook support where useful
- backoffice support tools without exposing secrets

### 11.2 Motorcheck

Motorcheck is used to enrich vehicle details by registration.

Target architecture:

- dealer-owned encrypted credentials if the commercial account is
  dealer-specific
- provider interface
- timeout/retry/circuit-breaker behavior
- request/result audit without logging secrets
- user confirmation before overwriting manually entered vehicle data

### 11.3 Email

Email is used from vehicle sales, job cards, parts, lead quotes, and general
contact actions.

Target architecture:

- Laravel Mail
- queued sends
- per-purpose templates
- send log and provider response
- source record relationship
- attachment authorization
- bounce/failure handling where supported
- dealer sender identity and reply-to policy

### 11.4 Parts search API

The current autocomplete calls a hard-coded server at:

`http://185.52.93.164:5000/api/parts`

The first release may continue using this source, as previously confirmed,
but only through a configurable server-side adapter. The browser must not
know the provider host and application code must not hard-code it.

### 11.5 Old inbound API

The hidden Integrations page stores an API secret and IP allowlist for the old
`/api` surface. This API has an active external consumer and is required in
the cutover compatibility scope.

Implementation and external-consumer coordination are deliberately deferred
until the Laravel rebuild is approximately 90% complete. The legacy endpoint
continues serving the website during development and does not block the
foundation or operational modules.

The consumer is another company that retrieves advertised stock data for the
dealer's public website. Its representative request asks for `Vehicles` with
`advertise = yes` and `status = stock`. The real credential is deliberately
excluded from this repository.

The currently published legacy request parser is read-only. It exposes:

- contacts
- customers
- VAT rates
- stock lists
- suppliers
- global models
- vehicles

At the 90% transition gate, the target team must identify source IPs, real
request payloads, filters, and response expectations from integration
documentation and fresh API logs before freezing the replacement contract.

The source also logs the complete request body, including the secret. The
credential rotation and log-redaction change must be coordinated with the
external company during that late transition phase.

The observed filters, response fields, defects, and replacement test matrix
are recorded in `docs/legacy-api-contract-2026-07-30.md`.

The replacement must:

- preserve the required payload contract during an overlap/cutover window
- version the API
- use a secure dealer-scoped credential
- rate-limit
- keep IP allowlisting as defense in depth
- validate dealer scope from the credential
- log requests without leaking secrets or unnecessary personal data
- make any future writes idempotent

This machine-to-machine API can use dedicated credential middleware. It does
not require changing the current session-authenticated dealer web app to
Sanctum.

### 11.6 Stripe and subscriptions

Legacy code compares literal product names such as:

- Tap
- Still
- Sparkling
- Electrolyte
- Drip - Trial

Observed limits include:

- Tap: maximum seven active vehicles
- Tap: maximum one user
- lower plans: restricted custom fields, automations, and key boards
- plan-specific saved-view editing
- plan-specific reporting
- plan-specific partner invoice behavior

Target architecture:

- plans
- features
- numeric limits
- plan-feature assignments
- dealer subscriptions
- billing provider customer/subscription IDs
- subscription events
- trial dates
- grace/cancellation state

Code must ask the entitlement service for a feature or limit. It must never
compare a display plan name.

## 12. Useful backoffice scope

The global backoffice currently combines product administration with generic
CMS infrastructure.

### 12.1 Rebuild

- backoffice dashboard
- dealer list, create, edit, activate, archive
- dealer plan/subscription management
- dealer integration health
- backoffice user management
- operational user search/support
- audited impersonation
- password reset assistance
- plans, features, and limits
- global APR records
- global makes/models/fuels/body/reference catalogs where required
- global job-card work categories
- import run history and reconciliation reports
- integration operations/retry tools
- audit log access

Creating a dealer currently also generates sample users, standard views,
templates, costs, VAT rates, categories, and other defaults. The target needs
an explicit, idempotent `ProvisionDealer` workflow with versioned seed packs.
It must not create predictable sample passwords in production.

### 12.2 Replace

- old browser-based import page -> versioned Artisan import commands plus
  visible import run/reconciliation status
- one-off Xero contact sync page -> queued/scheduled operation with run log
- direct "login as" session mutation -> signed, expiring, audited
  impersonation session with a persistent banner and explicit exit

### 12.3 Omit

- pages
- menus
- layouts
- themes
- generic templates
- redirects
- aliases
- meta editor
- site builder
- browser/media CMS
- dashboard builder

These generic CMS tables and screens are not required by the rebuilt dealer
application.

## 13. Proposed Laravel module boundaries

Suggested server-side structure:

```text
app/
  Domain/
    Access/
    Dealers/
    Vehicles/
    Leads/
    Contacts/
    Sales/
    Service/
    Parts/
    Scheduling/
    Finance/
    Reporting/
    Messaging/
    Integrations/
    Subscriptions/
  Actions/
  Http/
    Controllers/Dealer/
    Controllers/Backoffice/
    Requests/
  Policies/
  Jobs/
  Events/
  Listeners/
  Notifications/
```

This is a modular monolith, not a requirement to introduce a package or
repository abstraction for every class.

Suggested Inertia structure:

```text
resources/js/
  Layouts/
    DealerLayout.vue
    BackofficeLayout.vue
  Pages/
    Sales/
    Service/
    Manage/
    Backoffice/
    Profile/
  Components/
    DataTable/
    Money/
    Documents/
    CustomFields/
    Conversations/
  Composables/
```

## 14. Proposed page ownership

| Navigation | Target page/module |
|---|---|
| Sales > Current Stock | Vehicles / Stock |
| Sales > Sold Stock | Vehicle Sales |
| Sales > Add a Vehicle | Vehicle Acquisition |
| Sales > Lead Manager | Leads |
| Service > Job Cards | Service |
| Service > Parts | Parts Catalog/Inventory |
| Service > Buy Parts | Parts Purchasing |
| Service > Sell Parts | Parts Sales |
| Service > Scheduler | Scheduling |
| Manage > Dashboard | Reporting projections |
| Manage > Dealer Info | Dealer Settings |
| Manage > My Profile | Profile; operational work moves to My Work |
| Manage > Users | Access and Service Team |
| Manage > Contacts | Contacts |
| Manage > Costs | Cost Catalog |
| Manage > Invoices | Financial Document Index |
| Manage > Overheads | Finance |
| Manage > Custom Fields | Metadata |
| Manage > Views | Saved Queries |
| Manage > Reports | Reporting |
| Manage > Automations | Workflow Automation |
| Manage > Payment Partners | Partner Directory |
| Manage > Keyboards | Key Management |
| Manage > Stock Lists | Vehicle Stock Configuration |
| Manage > Job Card Pipelines | Service Configuration |
| Manage > Email Templates | Communications |
| Manage > Vehicle Categories | Vehicle Configuration |
| Manage > Technicians | Service Team Configuration |
| Manage > Integrations | Dealer Settings / Integrations |

### 14.1 Internal navigation matrix

This matrix records the meaningful page-to-page links that must remain
available. Action buttons such as save, archive, issue, email, or publish are
listed when they cross a domain boundary or open a document.

| Source page | Required internal destinations/actions |
|---|---|
| Current Stock | Vehicle detail, create job card, contact/supplier, book sale, complete sale, archive, vehicle credit note, Motorcheck, Xero, invoice, sales sheet, SIMI, VRT, windscreen |
| Sold Stock | Vehicle detail, customer, salesperson, invoice, sales sheet, vehicle credit note, Xero, related trade-in |
| Add a Vehicle | Supplier contact, Motorcheck lookup, Xero tracking/account lookup, created vehicle detail |
| Lead Manager list | Lead detail, create lead, duplicate result, saved views, export |
| Lead detail | Contact, viewed stock vehicle, quote create/detail, quote PDF/email, convert, merge, close |
| Quote | Lead, linked stock/part/cost item, quote PDF, email, return to lead |
| Job Card list | Job-card detail, create job card, saved views, export |
| Job Card detail | Contact, stock/customer vehicle, scheduler, technician, estimate, invoice, print, files, email, Xero |
| Parts list/detail | Part edit, purchase history, sale invoice, purchase document, job card, export |
| Buy Parts | Supplier contact, part detail/create, purchase document, supplier credit note, Xero |
| Sell Parts | Customer contact, part detail, source quote, invoice, customer credit note, Xero, invoice hub |
| Scheduler | Job-card detail, technician resource, timing actions, printable schedule |
| Dashboard | Stock, sold vehicles, job cards, parts, technicians, salespeople, reports when a KPI supports drill-down |
| Dealer Info | Billing/plan, payment method, integration settings, opening hours, breaks, uploaded dealer documents |
| My Profile | Account settings, My Work, assigned job card, technician clocking |
| Users | User create/detail, reset/invite, technician settings, technician ordering |
| Contacts list | Contact detail, create, duplicate result, saved views, export |
| Contact detail | Vehicle history, sales, job cards, parts transactions, lead/quotes, deposits, email, notes, Xero |
| Costs | Cost catalog editor, vehicle applied-cost usage, job-card/quote source usage where shown |
| Invoices | Authoritative source record, PDF, email, credit-note flow, quote approval, Xero, bulk download/export |
| Overheads | Supplier contact, overhead document, attachments, Xero |
| Custom Fields | Definition editor, option editor, optional custom-field category |
| Views | View editor, target resource list, preview/apply/default actions |
| Reports | Report editor/detail, HTML result, XLS export, applicable PDF output |
| Automations | Rule editor, referenced cost item, referenced job-card template, execution log in target |
| Payment Partners | Partner editor, Xero contact lookup/link, affected finance/warranty documents |
| Key Boards | Board editor, positions, currently assigned vehicle |
| Stock Lists | Stock-list editor, filtered stock list, stock reconciliation |
| Job Card Pipelines | Pipeline editor, filtered job-card list |
| Email Templates | Template editor/preview, invoice/quote send workflows |
| Vehicle Categories | Category editor, filtered vehicles, Xero account mappings |
| Technicians | User detail, Service Team settings, My Work, assigned job cards |
| Integrations | Xero connect/disconnect/callback, Motorcheck test/state, email test, parts-provider health |
| Universal Search | Canonical vehicle, contact, job-card, lead, quote, and document routes |
| Conversations | Participant profile where allowed, authorized tagged entity, authorized attachment |
| Backoffice Dealer | Dealer edit, plan, integration health, operational users, impersonation, import history, audit |

The target should use named Laravel routes for all links in this matrix.
Components should receive route URLs from Ziggy or server-provided route data
rather than concatenate path strings.

## 15. Suggested implementation order

### Foundation

1. canonical schema and import mapping
2. authentication and legacy password compatibility
3. dealer scope, roles, permissions, and policies
4. shared money, VAT, files, audit, and document primitives
5. Inertia/Vue shell and navigation

### Operational spine

1. contacts
2. users/service team
3. vehicle acquisition/current stock
4. leads and quotes
5. vehicle booking/sale
6. cost catalog
7. job cards
8. parts inventory/purchasing/sales
9. scheduler and technician workbench

### Financial and outputs

1. canonical profitability service
2. vehicle/service/parts/overhead credit notes
3. invoice/document index
4. exact PDFs/forms
5. Xero
6. reports and P&L

### Product configuration and collaboration

1. dealer settings
2. custom fields
3. saved views
4. automations
5. email templates
6. realtime conversations and notifications
7. subscription entitlements
8. backoffice

## 16. Decision queue

### 16.1 Resolved on 2026-07-30

The following decisions are now accepted:

- keep the current Dashboard and Dashboard 2.0 as separate first-release
  pages
- include Profit & Loss in the first release
- use internal financial records as the Profit & Loss source of truth and
  reconcile differences with Xero
- make issued invoices immutable and correct them through credit notes
- use one plain numeric sequence per dealer and document family, without a
  year component or reset
- allow issued quotes to be edited, with audit history
- do not reserve parts for quotes
- do not reserve or consume parts for an open/awaiting-approval job card
- consume job-card parts only when the job card is closed
- allow multiple technicians and multiple schedule entries on one job card
- allow overlapping entries for the same technician
- keep VAT definitions dealer-owned and provision baseline dealer records
- defer Stock Check until after the first release
- defer the active legacy API replacement until the rebuild reaches
  approximately 90%, then execute a compatibility cutover plan
- use one partner organization directory with finance-provider and
  warranty-claim-recipient capabilities

### 16.2 Remaining module questions

1. **Dashboard KPIs:** Which exact KPIs and tabs must appear on the current
   Dashboard rebuild and which must appear on Dashboard 2.0?

2. **Quote lifecycle:** Do quotes need expiry, accepted, rejected, withdrawn,
   and converted statuses?

3. **Lead history:** Can one contact have multiple leads over time? On
   conversion, should the lead remain visible as converted and retain all
   quotes/notes/vehicle views?

4. **Parts valuation:** Should inventory cost use last purchase cost,
   weighted average, FIFO, or another method? This affects job-card costs,
   parts profit, vehicle profitability, and P&L.

5. **Time editing:** Which roles may add/edit/delete technician time entries,
    and does a technician need manager approval for manual corrections?

6. **Key management:** Is the maximum of two physical key boards a real
    business rule? The local source contains three. Should the product call
    them Key Boards or Key Cabinets?

7. **Stock lists:** Can a vehicle belong to exactly one stock list? Are stock
    lists specifically lender/funding lists, or are they general operational
    groupings?

8. **Vehicle categories:** Are `new`, `used`, `balance sheet`, and `other`
    still the complete valid classification set? What behavior is attached
    to each beyond Xero and dashboard flags?

9. **Custom-field categories:** Is grouping custom fields into custom
    categories required? The legacy data exists, but the current editing UI
    is disconnected.

10. **Report builder:** Must v1 let dealers create/edit arbitrary reports and
    saved views, or is importing/running the existing definitions enough for
    the first launch?

11. **Integrations ownership:** Which settings may a dealer administrator
    change for Xero, Motorcheck, email, and parts search, and which are
    backoffice-only?

### 16.3 Already pending from earlier analysis

12. Provide the updated permissions workbook before the final role/policy
    matrix is implemented.

13. Provide the authoritative plan/feature/limit matrix and confirm the Stripe
    products that remain active.

14. Confirm the finance-subsidy formula when profitability is implemented.
    The current direction is a separate "profit including finance subsidy"
    indicator.

15. Provide golden examples for vehicle profitability, including purchase
    VAT, sale VAT, job-card categories, credits, trade-ins, and subsidy.

16. Confirm the meaning and financial treatment of historical VEMC job-card
    line labels.

17. Confirm the uniqueness rule for duplicate part codes.

18. Confirm dealer timezone and daylight-saving behavior.

19. Define the active accounting period override/reopen policy.

20. Confirm whether legacy text encoding should be repaired during import or
    preserved exactly with a remediation report.

21. Confirm whether one legacy credential is ever intentionally allowed in
    both the dealer app and backoffice areas.

## 17. Planning readiness

The application foundation can start before every decision above is answered.
The following work is safe to begin:

- Laravel/Inertia/Vue shell
- canonical route groups
- authentication and legacy password verification
- dealer scoping
- policy infrastructure
- shared audit/files/money primitives
- contacts
- dealer and user foundations
- import run infrastructure
- document test harness
- provider interfaces for integrations

Work that should not be finalized without the corresponding answers:

- quote lifecycle statuses
- parts inventory valuation
- final dashboard KPI definitions
- final role/permission assignments
- final subscription entitlements
- report-builder scope
- manual-time-edit rules

This boundary allows both developers to begin product work without converting
unknown legacy behavior into permanent Laravel design.
