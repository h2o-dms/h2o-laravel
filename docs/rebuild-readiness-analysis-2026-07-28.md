# Rebuild Readiness Analysis - 2026-07-28

This document is the implementation-readiness audit for the full
`app.cinch.ie` rebuild in Laravel + Inertia + Vue.

It supplements:

- `docs/legacy-discovery.md`
- `docs/legacy-analysis-2026-07-23.md`
- `docs/rebuild-task-board-2026-07-27.md`
- `docs/domain-decisions-2026-07-29.md`
- `ROADMAP.md`

The goal is to distinguish:

1. behavior that is understood and can be implemented
2. compatibility structures that must not become the final design
3. data that needs an explicit transformation rule
4. business decisions that still block a safe implementation

No production secrets or personal data are reproduced in this document.

## 1. Audit baseline

### Legacy repository

- Path: `C:\projects\cinch_git\app.cinch.ie`
- Branch: `dev`
- Working tree: clean
- Local branch: 4 commits behind `origin/dev` after a fresh fetch
- The remote delta was inspected without merging it into the local branch
- The remote delta changes 6 files, mainly job-card document rendering and
  minor report/contact fixes

The analysis therefore covers the current local code and the known remote
delta. The branch should be fast-forwarded before development uses it as a
formal reference snapshot.

### Laravel repository

- Path: `C:\projects\cinch_git\app.cinch.ie-laravel`
- Branch: `main`
- Existing local change preserved: `ROADMAP.md`
- Laravel: 13
- PHP requirement: 8.3+
- Current frontend: Inertia 3 + Vue 3 + Vite 8 + Tailwind 4
- Inertia Laravel middleware, Vue bootstrap, dealer login, backoffice login,
  and separate provisional dashboards were connected on 2026-07-30

### Data snapshot

- Legacy database: `cinch_local`
- Main transformed database: `cinch_laravel_local`
- Disposable import validation database: `cinch_laravel_import_test`
- Source tables: 84
- Mapped targets: 83, because `sys_users` and `sys_admin` are merged
- Mapped columns: 880, including promoted user detail fields
- Source rows represented by the map: 220,543

## 2. Executive conclusion

The project is ready to begin the Laravel application foundation, but it is
not ready for two developers to build independent CRUD modules directly on
top of the generated compatibility schema.

The current Laravel work is a useful transplant bridge:

- the source schema is fully discoverable
- recent legacy additions are present in the map
- password hashes are compatible
- the complete import command runs successfully
- strict foreign keys can be applied after cleanup
- generated Eloquent relationships provide a useful discovery reference

It is not yet a final application schema:

- table names such as `job_cards_lines` and `quotes_lines` are not Laravel
  conventions
- most models are generated compatibility models with `guarded = []`
- the schema still includes out-of-scope CMS tables
- several JSON structures still contain first-class domain data
- some generated relationships are semantically wrong
- orphan cleanup currently deletes data
- historical line types and duplicate sales require business rules
- the final permission matrix has not arrived

The safest direction is a modular Laravel monolith using Inertia + Vue, with
one curated application schema and a versioned import layer. The current
transformed schema can remain a reference/staging artifact, but should not
define the final domain by accident.

## 3. Confirmed rebuild decisions

The following decisions are already confirmed and should not be reopened
unless the business requirement changes:

- Laravel + Inertia + Vue is the main application stack
- current authentication is server-side session authentication
- Sanctum is deferred until API, SPA, or external login work begins
- legacy password hashes must continue to work
- operational role and access level are different concepts
- legacy `salesperson` maps to `Sales Executive`
- the updated permission spreadsheet will be the RBAC source of truth
- `sys_users` and `sys_admin` can be unified into `users`
- global backoffice access remains distinct from dealer app access
- backoffice impersonation remains a supported and audited feature
- quotes belong to leads, not directly to contacts
- quote line source types are `stock`, `part`, `cost`, and `freetype`
- a free-type quote line has no source record
- current job-card line source types are `part` and `cost`
- `opening_times.group_id` and `target_hours.group_id` are event grouping
  tokens, not pipeline category foreign keys
- `sys_dealer_sales` is the legacy source for the sales domain
- CMS/menu/layout/page-builder features are not part of the dealer rebuild
- stored legacy profitability fields are unreliable
- vehicle-page profitability logic is the intended starting point
- profitability must be recalculated when any dependent cost changes
- the legacy and rebuilt systems will be developed separately
- final cutover will use a transplanted legacy database snapshot
- dealer IDs 1, 3, 6, and 8 exist in the current local snapshot only;
  production dealers will be discovered from the real source database
- unusable rows owned by missing dealers may be discarded with cleanup counts
- a returning trade-in creates a new vehicle/stock record
- the highest legacy sale ID is canonical among duplicate ordinary sales
- historical job-card financial lines must be classified and included
- historical calculations use the VAT rate stored with the sale
- finance subsidy is reported separately and in a second inclusive metric
- parts, job-card, and vehicle credit notes are separate domain workflows
- job-card statuses are active, awaiting approval, and closed
- booked vehicle-sale states normalize to awaiting invoice
- each operational user belongs to exactly one dealer
- passwordless users receive an unknown random hash and require reset
- technician PINs are only for technician flows
- job-card work categories are global
- job-card pipelines are dealer configurable
- phase-one integrations are Xero, Motorcheck, email, and parts lookup
- all current reports, PDFs, and forms are in first-release scope
- direct conversations contain one unique pair of dealer users
- conversations require real-time delivery and notifications

## 4. Legacy runtime architecture

### 4.1 Kernel and dispatch

The legacy app is a custom PHP platform rather than a conventional MVC app.

- `index.php` boots `system/classes/system.php`
- `System` resolves host, site, theme, plugin, admin/frontend mode, errors,
  and AJAX behavior
- `plugins/dealer/config.php` claims the `%any%` route
- `plugins/dealer/frontend.php` dispatches top-level sections using file
  includes

Top-level dealer sections are:

- login
- sales
- service
- manage
- invoice
- estimate
- print
- xero
- api
- dashboard

The standalone legacy `dashboard` route appears stale. The operational menu
uses the dashboard under `manage`.

### 4.2 Implicit AJAX route surface

There are 322 PHP endpoints under `plugins/dealer/ajax`.

Largest endpoint areas:

| Area | PHP endpoints |
|---|---:|
| manage | 32 |
| vehicles | 19 |
| job-cards | 18 |
| parts | 18 |
| invoices | 17 |
| lead-manager | 17 |
| xero | 13 |
| contacts | 12 |
| schedule | 12 |
| users | 10 |
| dealer | 9 |
| sales | 9 |
| service | 8 |
| sold-cars | 7 |

The theme renders a shell and `plugins/dealer/js/dealer.js` loads HTML from
paths such as:

`plugins/dealer/ajax/{section}/{subsection}.php`

This should become explicit named routes, controllers, form requests, action
classes, policies, and Inertia pages. The old endpoint file names are useful
for discovering behavior, but they are not a route contract worth copying.

### 4.3 Transaction boundaries

Important legacy write flows span several tables without a database
transaction.

Examples:

- vehicle sale, sale extras, notes, links, vehicle state, and Xero
- job card, extras, lines, faults, logs, parts stock, and applied costs
- parts purchase/sale, stock mutation, invoice data, and Xero
- supplier vehicle credit, negative sale row, archive, note, and Xero

Laravel write flows need application actions with explicit transactions.
External calls must not be mixed into an unprotected local write sequence.

Recommended pattern:

1. validate and authorize
2. perform the local transaction
3. write an outbox/integration operation with an idempotency key
4. process Xero or another external integration through a queued adapter
5. expose pending/succeeded/failed integration state to the UI

## 5. Authentication, authorization, and tenancy

### 5.1 Credential compatibility

The legacy system uses PHP `password_hash` and `password_verify`.

The imported password profile is:

- 16 dealer-user bcrypt hashes
- 33 empty dealer-user passwords
- 2 admin bcrypt hashes in the unified user records
- 16 users with a PIN

All 15 active legacy `salesperson` records have an empty password. Most
technician records also have no password. The source database itself has
those empty values, so this is not an importer defect.

This means `status = active` does not mean "interactive login account".
The final schema needs an explicit account/login state or invitation model.

### 5.2 Current Laravel auth foundation

The Laravel app currently has:

- one unified `users` provider
- `web` and `admin` session guards
- a legacy-aware user provider
- dealer app and admin access middleware
- preservation of both legacy password columns
- unit tests for access behavior and hash fallback

Missing before production:

- login rate limiting
- password reset/invitation implementation
- feature tests against an imported fixture
- session/authentication audit events
- impersonation start/stop audit records
- explicit account-enabled state
- PIN hashing and rate limiting if PIN workflows remain

The current provider accepts either eligible hash as a fallback in both login
areas. That is convenient for migration, but must be confirmed as an intended
security rule before production.

### 5.3 Role and permission design

Do not use operational role strings directly as authorization rules.

Recommended separation:

- `users.job_role` for operational identity
- `roles` and `permissions` for access
- a dealer membership relation if users may belong to multiple dealers
- policies for every aggregate
- abilities shared with Inertia only for rendering navigation/actions
- no client-side permission as an enforcement mechanism

Final policy rules remain blocked by the updated permissions spreadsheet.

### 5.4 Tenant isolation risk

`DealerObject::getById()` is primary-key based and does not automatically
scope by dealer. The legacy system depends on every caller remembering a
dealer comparison or query condition.

Static endpoint review found:

- most endpoints check for a logged-in user
- only a minority perform an explicit permission check
- dealer ownership checks are inconsistent
- dealer AJAX mutations do not use a consistent CSRF validation contract

The rebuild needs:

- a resolved `DealerContext`
- policies that compare the current dealer to the aggregate owner
- tenant-scoped queries and form-request validation
- composite indexes beginning with `dealer_id`
- IDOR and cross-dealer feature tests for every module
- an audited and explicit super-admin bypass
- no trust in a request-provided `dealer_id`

## 6. Current Laravel application state

The Laravel repository is still a foundation, not an Inertia application.

Current route count: 9.

Implemented routes cover only:

- root redirect
- dealer login/logout
- admin login/logout
- dealer dashboard placeholder
- admin dashboard placeholder

Not yet installed or implemented:

- Inertia server adapter
- Vue 3
- Inertia Vue adapter
- application layouts and navigation
- domain controllers and requests
- policies
- final RBAC
- queue-backed integrations
- domain services/calculators
- application feature tests

The production asset build succeeds. It currently emits an empty JavaScript
application bundle because `resources/js/app.js` contains no application.

Test baseline after adding the conversation and job-card domain relationship
coverage:

- 20 tests executed
- 20 pass
- 45 assertions
- the root feature test now asserts the intended guest redirect to login

The suite is green, but meaningful end-to-end domain coverage is still very
limited.

## 7. Importer and database validation

### 7.1 Full validation result

The complete command was executed against the disposable test database:

`php artisan legacy:rebuild --source=cinch_local --target=cinch_laravel_import_test --generate-models`

Result:

- schema created from migrations
- all mapped rows copied
- pre-cleanup row counts validated
- zero relations and zero dates normalized
- orphan cleanup completed
- 135 foreign keys applied
- final command completed successfully

The mapping, foreign-key, and cleanup reports from this run are versioned
under `database/schema`.

### 7.2 Recent legacy additions are mapped

The current map includes:

- `dealers.tan`
- `dealers.tech_profile_data`
- `aprs`
- `job_cards_documents`
- `vehicle_extras.exciting_features`
- `quotes`
- `quotes_lines`
- `conversations`
- `conversation_messages`
- `conversation_user`
- `job_card_pipelines`
- `job_card_work_categories`
- `dealers.closed_pipeline_enabled`
- `job_cards.job_card_pipeline_id`
- `job_cards.job_card_work_category_id`
- `users.password_reset_required`

No current source table or physical source column is missing from the mapping.

The conversation bridge uses Laravel-style names and relationships:

- `conversations.dealer_id` references `dealers.id`
- `conversation_messages.author_id` references `users.id`
- `conversation_messages.conversation_id` references `conversations.id`
- `conversation_user` keeps the composite primary key
  `(conversation_id, user_id)`
- `conversation_user.last_read_at` remains pivot metadata
- `ConversationMessage` uses `SoftDeletes`
- `Conversation::participants()` and `User::conversations()` use the custom
  `ConversationUser` pivot

### 7.3 The importer currently deletes 152 unusable orphan rows

Strict FKs are reached by deleting these orphan rows:

| Target table | Missing parent | Deleted rows |
|---|---|---:|
| api_logs | dealers | 12 |
| automations | dealers | 4 |
| email_templates | dealers | 3 |
| error_logs | dealers | 14 |
| job_cards_extras | job_cards | 2 |
| job_cards_faults | job_cards | 1 |
| job_cards_lines | job_cards | 36 |
| job_cards_logs | job_cards | 1 |
| reports | dealers | 20 |
| sales_extras | sales | 29 |
| vehicles | dealers | 25 |
| views | dealers | 5 |

Other invalid optional references are set to `NULL`, including:

- 2 dealer subscription references
- 32 part purchase line references
- 2 schedule job-card references

The accepted policy allows unusable references to missing dealers or parents
to be discarded. Every deletion remains visible in the import cleanup report.
Quarantine remains available if an audit requirement later needs the full
payload, using:

- import batch ID
- source table
- source primary key
- rejection reason
- raw payload
- payload checksum

The current snapshot does not require quarantine for these unused rows.

### 7.4 Legacy dealer distribution

The local source snapshot contains dealer rows with IDs 1, 3, 6, and 8.

- dealer 6 contains nearly all operational history
- dealer 8 contains a very small and recent dataset
- dealers 1 and 3 have little or no operational user data
- all four records are accepted as valid tenants for this local test import
- 25 archived vehicles with dealer ID 0 are discarded
- orphan configuration records referencing deleted dealer IDs 2 and 7 are
  discarded and reported

These IDs are not production assumptions. The final importer must discover
the dealer set from the real `sys_dealer` table, never hard-code a dealer
allowlist, and reject references to whichever dealer IDs are missing from
that real source.

### 7.5 Current migration structure

The generated migration set is appropriate for a compatibility bridge:

- one large raw SQL schema migration
- one normalization migration
- one large foreign-key migration

It is not appropriate as the final maintained domain schema.

Final migrations should be split by bounded context and should use:

- Laravel schema builder
- `utf8mb4` consistently
- explicit decimals for money and quantity
- explicit indexes and uniqueness rules
- explicit `restrict`, `cascade`, or `nullOnDelete` behavior
- timestamps and actor/audit fields where the domain requires them
- idiomatic names such as `job_card_lines` and `quote_lines`

## 8. Relationship corrections

### 8.1 Dealer work-category setting is a feature flag

Confirmed and corrected in the transplant bridge:

- legacy `dealerClosedPipeline` is a `0/1` feature flag
- it maps to `dealers.closed_pipeline_enabled`
- it has no FK
- the six global values are stored in `job_card_work_categories`
- `job_cards.job_card_work_category_id` references that global table

The legacy "Closed Pipeline" label should become "Work Category" in the
rebuilt UI.

### 8.2 Job-card type has no active domain meaning

`job_cards.type_id -> pipelines_categories.id` is not supported by active
code or data:

- every imported `job_cards.type_id` is null after zero normalization
- the only relevant legacy write found sets `jobType` to 0
- the current job-card UI does not use `jobType`

The bridge now retains it as `job_cards.legacy_type_id` without a FK. It is
omitted from the final operational job-card model unless a new meaning is
defined.

### 8.3 Scheduler group IDs are opaque grouping keys

Confirmed:

- `opening_times.group_id` is not a relational FK
- `target_hours.group_id` is not a relational FK

They should be nullable string grouping keys. If the rebuild needs a real
recurrence/event-series entity, create that intentionally rather than
pointing these values at pipeline categories.

### 8.4 Work categories and pipelines are separate concepts

Confirmed:

- `job_card_work_categories` contains six global work categories
- `job_card_pipelines` contains dealer-owned, customizable workflow pipelines
- `job_cards.job_card_work_category_id` selects why/who-funded the work
- `job_cards.job_card_pipeline_id` selects the dealer's workflow lane

The legacy table and field names blurred these concepts; the Laravel bridge
now names and relates them separately.

### 8.5 Line item references need typed relations

Do not keep a generic `item_type` + `item_id` relation as the final model.

Recommended quote line shape:

- `kind`: stock, part, cost, freeform
- `vehicle_id`: nullable
- `part_id`: nullable
- `cost_id`: nullable
- a check constraint/application invariant allowing only the FK for `kind`
- no source FK for freeform
- preserved description/code/price snapshot

Recommended job-card line shape:

- `kind`: part, cost, legacy
- `part_id`: nullable
- `cost_id`: nullable
- `legacy_type`: nullable
- `legacy_source_id`: nullable
- preserved description/code/price snapshot

## 9. Historical job-card line problem

There are 98,186 legacy job-card lines.

The current write path expects:

- `part`
- `cost`

The historical data mostly contains imported accounting labels:

- more than 16,000 blank types
- more than 15,000 `Parts(Peugeot Retail)`
- more than 13,000 `Parts (Retail )`
- multiple Peugeot/Nissan/internal/warranty labour labels
- sublet, tyres, valet, and other freeform categories

Only 78 rows use exact `part`, and only 24 use exact `cost`.

Numeric historical `lineLink` values cannot be safely inferred as current
part/cost foreign keys because:

- old IDs can collide with current IDs
- many links are zero
- historical rows have no reliable code
- only newer rows follow the current technical contract

Confirmed: financially meaningful historical lines must contribute to
profitability. The classifier now has two dimensions:

- item category: part, labour, valeting, tyre, sublet, legacy VEMC,
  goodwill, generic cost, or unclassified
- work category: Internal Work, Manufacturer Warranty, 3rd Party Warranty,
  Internal Warranty, Retail Work, or Other

Current item-category counts:

| Category | Rows |
|---|---:|
| Part | 54,622 |
| Labour | 19,505 |
| Valeting | 4,351 |
| Tyre | 1,435 |
| Sublet | 1,078 |
| Legacy VEMC | 836 |
| Goodwill | 71 |
| Generic cost | 24 |
| Unclassified/blank | 16,264 |

Only 17 blank-type rows are non-zero, totalling 1,844.00. They require an
explicit review bucket. The original label and classifier version must be
preserved; see `domain-decisions-2026-07-29.md` for matching rules.

## 10. Vehicle, stock, sale, and profitability findings

### 10.1 Vehicle identity is ambiguous

There are 60 duplicate registration groups within the same dealer after
normalizing spaces/case.

- 44 groups contain multiple sold vehicle records
- 16 groups contain stock plus historical records
- duplicate registrations consistently share the same chassis where present

The legacy code deliberately blocks duplicate registration/chassis only
while a vehicle is in active stock. It allows another record after the older
record has left stock.

Decision: each acquisition/stock cycle is a new vehicle record. A car sold
to a customer and later returned as a trade-in receives a new ID. Historical
records remain attached to the earlier stock record. Registration/chassis
uniqueness therefore applies only to active stock, with an optional
provenance link between cycles.

### 10.2 Multiple sales per vehicle are probably snapshots

Sales data:

- 1,862 sale rows
- 1,522 distinct vehicle IDs
- 327 vehicles with more than one sale row
- 340 rows above one sale per vehicle
- 325 of the 327 duplicate groups share date, customer, status, and retail
  price
- full rows differ mainly in stored calculated values

`SoldCar::getByVehicleId()` uses `LIMIT 1` without ordering, so the legacy
system does not deterministically select a canonical row.

The highest legacy `saleId` is the canonical ordinary sale. Lower duplicate
rows are preserved in import audit history. Supplier credit rows are
separated before applying this rule.

### 10.3 Supplier credit notes are stored as sales

The supplier vehicle credit flow:

- creates an Xero accounts-payable credit note
- inserts a negative row into `sys_dealer_sales`
- assigns `saleStatus = credited`
- uses the supplier as `saleCustomer`
- archives the vehicle

This is a legacy storage shortcut, not a clean sales concept.

Confirmed:

- model supplier return/credit under vehicle acquisition/purchase documents
- keep customer sales under `sales`
- preserve the negative legacy row only as import/audit evidence
- support separate credit-note workflows for parts, job cards, and vehicles

### 10.4 Statuses need explicit state machines

Observed or code-supported vehicle states include:

- awaiting approval
- stock
- booked
- awaiting invoice
- sold
- tradein
- archived
- deleted

Observed or code-supported sale states include:

- booked
- awaiting approval
- sold
- credited

Canonical job-card states are:

- active
- awaiting approval
- closed

The importer converts the single local `back order` row to `active`.

Archive flags also exist separately from statuses and are inconsistent in a
small number of rows.

For vehicle sales, `booked` is normalized to `awaiting invoice`. The rebuild
should use named transition actions, not generic status updates.
Examples:

- submit sale for approval
- approve sale
- complete sale
- cancel booking
- submit job card for approval
- reopen job card
- close/invoice job card
- cancel job card
- archive/restore

### 10.5 Canonical profitability

The vehicle accounting panel remains the best available formula reference.

It combines:

- sale retail price
- vehicle purchase price and purchase VAT
- applied costs by business category
- closed job-card part totals
- warranty
- taxes and charges
- finance subsidy as a separately reported amount

The final implementation should use:

- `SalesProfitabilityCalculator`
- a versioned calculation input snapshot
- persisted projection columns for reporting
- a recalculation action/job
- events from every dependent write path
- golden-master tests from approved real examples

Do not reproduce calculations separately in controllers, reports, Vue, or
dashboards.

Confirmed calculation policy:

- use the VAT rate stored with each sale, including historical rates
- `actual_net_profit` excludes finance subsidy
- expose finance subsidy separately
- expose a second `profit_including_finance_subsidy` metric

The VAT decision should still be reconfirmed when golden-master
profitability tests are approved.

## 11. CRM, leads, contacts, and quotes

### Contacts

Contact type and status currently overlap:

- type: customer, supplier, both
- status: contact, supplier, deleted, archived

The 148 rows with status `supplier` appear to use status as an old type.
Recommendation:

- normalize active/deleted/archived state
- keep customer/supplier capabilities separately
- preserve `legacy_status`

Contact JSON contains stable business structures:

- address fields
- GDPR channel flags
- communication-purpose flags
- legacy custom marketing/service fields

Address should become structured columns or an address child table. Consent
data should become an auditable consent model rather than only mutable JSON
booleans. Legacy custom values should be preserved in a typed custom-value
table until the business chooses which are still active.

### Leads and quotes

Confirmed:

- quotes belong to leads
- a lead may later link to a contact
- quote lines use stock, part, cost, or free type

The current quote UI contains a bug: it supports free-type selection but
validation still requires `lineLink`. The rebuild should allow a null source
for free-type lines.

## 12. Workshop, scheduler, and parts

### Job cards

Job cards combine:

- customer or stock-vehicle context
- optional vehicle snapshots
- faults
- part/cost lines
- technician assignment
- approval
- invoice/closure
- Xero tracking
- documents
- notes carried out/outstanding
- history/logs

The final aggregate should keep snapshots of customer and vehicle display
data used on historical invoices, even when the source entity later changes.

### Scheduler

The scheduler combines:

- planned schedule entries
- technician target/availability hours
- absences
- breaks
- opening times
- actual clocked time logs
- event-series grouping tokens

Legacy time tracking explicitly uses `Europe/Dublin` in some paths, while
the rest of the application relies on server defaults. The rebuild needs one
documented storage/display timezone policy.

### Parts inventory

The legacy system directly mutates `parts.stock` from:

- job-card closure
- part purchases
- part sales
- credits/returns

There are 87 duplicate active part-code groups; 60 groups have differing
names. A unique `(dealer_id, code)` constraint cannot be added safely without
a business deduplication rule.

Recommended final design:

- immutable `part_stock_movements`
- current stock as a projection
- source relation to job card, purchase, sale, adjustment, or credit
- decimal quantity precision used consistently
- idempotency key to prevent processing a line twice

The current `lineProcessed` flag is not a sufficient inventory ledger.

### Internal conversations

The legacy snapshot now contains an internal conversation schema, but no
tracked legacy PHP or JavaScript currently reads or writes it. The three
source tables are empty in `cinch_local`, so their DDL is the only observable
contract:

- conversations are dealer-owned and can be `direct` or `group`
- conversation lifecycle values are `active`, `archived`, and `deleted`
- messages are authored by users and can be `text`, `file`, `image`, or `tag`
- message editing and deletion are represented by nullable timestamps
- participant membership stores only `last_read_at`

The migration/import bridge is complete, but the final messaging service,
authorization rules, attachment representation, and notification behavior
are now defined:

- direct chats contain exactly two participants and are unique per dealer/pair
- only operational users from that dealer may participate
- backoffice-only identities never become participants
- text remains in the message row
- files/images use an attachment table with storage metadata
- tags use a message-mention relation
- `last_read_at` drives unread counts
- Laravel Reverb/Echo provides real-time private or presence channels
- the database remains authoritative for reconnect and missed-event recovery

See `domain-decisions-2026-07-29.md` for the complete chat contract.

## 13. Plans and subscriptions

The legacy data has 11 plan rows:

- Drip
- Tap
- Still
- Sparkling
- Electrolyte
- monthly/yearly variants

Only dealers 6 and 8 have subscription records.

Problems:

- plan amount is a float
- one screen treats amount as euros, another divides it by 100
- interval values use `month` and `yearly`
- trial status can remain `trialing` after the date has expired
- feature rules are scattered through UI and mutation endpoints
- dealers without subscription rows may still have active status

Observed feature gates include:

- Tap user and vehicle limits
- Tap restrictions on costs, parts, and job cards
- custom fields/automations/keyboards restricted by plan
- report-builder limits by plan
- some role options restricted by plan
- payment-partner fields restricted by plan

The rebuild needs:

- money in integer minor units or decimal with one documented unit
- normalized billing intervals
- a feature/limit matrix independent from plan nickname strings
- one subscription status service
- a clear source of truth: Stripe or internal backoffice
- feature middleware/policies

## 14. Dynamic configuration and reporting

### Current local configuration data

After orphan cleanup:

- 2 automations remain, both with test-like titles
- 4 custom fields exist, most test-like
- 3 custom categories exist, most test-like
- 1 job-card pipeline exists
- 26 saved reports remain
- 44 saved views remain

The report engine is more than 6,000 lines and the export implementation
duplicates much of it. It disables the PHP memory limit and recomputes
business metrics independently.

All currently used reports are in first-release scope. This does not require
porting the generic engine line by line:

- inventory every current output and collect an approved sample
- create canonical read models/queries per output family
- queue and stream large exports
- preserve legacy report/view definitions read-only for traceability
- rebuild saved views as user/dealer table preferences where useful
- add data and visual-regression acceptance tests
- defer rule-builder automation unless a real production rule is confirmed

## 15. Files and generated documents

The local repository contains only 96 files under `site/uploads`, but more
than 21,000 directories. It is not a credible production asset snapshot.

Database references include:

- vehicle image URLs
- vehicle documents
- legacy job-card file JSON
- new job-card document rows
- dealer logos/warranty documents
- lead vehicle images
- generated invoices and PDFs

The current job-card upload flow:

- trusts the browser MIME type
- preserves the submitted extension
- has no explicit size or allow-list rule
- stores files under a public path

The rebuild should use:

- private object storage or private Laravel disks
- content-based MIME validation
- extension allow lists
- size limits
- generated opaque storage keys
- signed/authorized download routes
- soft deletion/retention rules
- malware scanning if operationally available

Required output inventory includes:

- vehicle invoices and credit notes
- job-card invoice/estimate/forms
- part purchase/sale invoices and credits
- sales sheet
- lead quotation
- SIMI forms
- VRT17
- windscreen documents

All currently used outputs require compatibility in the first release.
Content, totals, fields, and layout should be treated as acceptance criteria
until a redesign is explicitly approved.

## 16. Integration inventory and security

Confirmed integration areas:

- Xero OAuth per dealer
- Xero contacts, invoices, credits, overpayments, tracking, and PDFs
- Motorcheck
- internal parts API
- legacy dealer read API
- Gowan CSV/SFTP exports
- Sirv/stock image URLs
- Stripe-related legacy subscription/payment code
- email/SMTP

First-release integrations are Xero, Motorcheck, email delivery, and the
current server-based parts lookup API. The parts lookup should sit behind an
adapter so it can later move into Laravel without changing domain callers.
Gowan and Sirv are not currently confirmed as first-release integration
projects.

Security findings:

- hardcoded external credentials exist in tracked legacy files
- integration secrets are stored as ordinary database values
- one legacy API client disables TLS verification
- the dealer API uses a shared secret plus IP allow-list
- the legacy API update branch is commented out
- upload validation is weak
- external writes lack a consistent idempotency/retry contract

Required remediation:

- rotate every credential that has existed in source control
- move secrets to environment/secret management
- encrypt dealer-specific secrets at rest
- use maintained SDKs through adapter interfaces
- enable TLS verification
- add timeouts, retry policy, idempotency, and integration logs
- never log tokens or personal payloads

The user has confirmed that a general public API is not needed now. A legacy
compatibility API should only be rebuilt if a live consumer is identified.

## 17. Recommended target architecture

Use one Laravel modular monolith.

Suggested application boundaries:

- Identity
- Dealers
- Access
- Billing
- CRM
- Inventory/Vehicles
- Sales
- Workshop
- Parts
- Scheduling
- Reporting
- Integrations
- Backoffice

Suggested code shape:

```text
app/
  Domain/
    Sales/
    Workshop/
    Parts/
    ...
  Actions/
  Data/
  Events/
  Listeners/
  Policies/
  Queries/
  Integrations/
  Http/
    Controllers/App/
    Controllers/Admin/
    Requests/
```

Controllers should coordinate HTTP only. Business invariants belong in
actions/domain services. Read-heavy dashboards and reports should use
purpose-built query objects.

Inertia remains a server-driven web application. When an API is required,
the same actions and policies can be exposed through API controllers and
Sanctum without replacing the domain layer.

## 18. Initial explicit route blueprint

Dealer application:

```text
/app/dashboard
/app/contacts
/app/contacts/{contact}
/app/leads
/app/leads/{lead}
/app/leads/{lead}/quotes/{quote}
/app/vehicles
/app/vehicles/{vehicle}
/app/vehicles/{vehicle}/purchase
/app/vehicles/{vehicle}/sale
/app/sales
/app/sales/{sale}
/app/job-cards
/app/job-cards/{jobCard}
/app/schedule
/app/parts
/app/parts/{part}
/app/part-purchases
/app/part-sales
/app/invoices
/app/reports
/app/settings/users
/app/settings/dealer
/app/settings/vehicle-types
/app/settings/vat-rates
/app/settings/costs
/app/settings/integrations
```

Backoffice:

```text
/admin
/admin/dealers
/admin/dealers/{dealer}
/admin/users
/admin/plans
/admin/subscriptions
/admin/aprs
/admin/imports
/admin/integrations/xero-contact-sync
/admin/impersonations
```

State changes should be named POST actions rather than generic status
patches.

## 19. Final import and cutover design

The final importer should be explicit and versioned, not generated only from
column naming heuristics.

Recommended components:

- source-to-target mapping specification in source control
- transformation functions per domain
- import batches
- row-level source ID mapping
- quarantined rows
- checksums
- count and financial-total reconciliation
- repeatable/idempotent command behavior
- dry run and full run modes
- deterministic canonical sale selection
- explicit encoding repair report
- document/file migration manifest

Recommended cutover:

1. rehearse against a recent production-like snapshot
2. run automated reconciliation and acceptance tests
3. announce a legacy write freeze
4. take the final database and file snapshot
5. run `migrate:fresh` on the final database
6. run the versioned importer
7. run projections and validation
8. verify representative users, dealers, documents, reports, and totals
9. switch traffic
10. retain the legacy snapshot read-only for an agreed period

Many legacy tables do not have reliable `updated_at` columns. Without change
data capture, a final full import during a write freeze is safer than trying
to infer a delta.

## 20. Required test strategy

### Import/data

- schema mapping tests
- fixture imports for every bounded context
- zero/date normalization tests
- orphan quarantine tests
- row-count and aggregate reconciliation
- encoding fixtures
- repeated-run idempotency

### Security

- real imported bcrypt fixture login
- dealer/admin guard tests
- login throttling
- password reset/invitation
- impersonation audit
- cross-dealer access matrix
- file authorization

### Domain

- sale and job-card transition tables
- profitability golden masters
- VAT scheme/rate cases
- finance subsidy cases
- applied cost recalculation
- job-card close/reopen recalculation
- part stock ledger and retry idempotency
- supplier credit-note behavior
- accounting-period lock behavior

### Integrations/UI

- Xero adapters with fakes and contract tests
- queued retry/idempotency tests
- Inertia response/validation tests
- Playwright tests for the critical user journeys

## 21. Recommended scope

### Rebuild

- authentication and account recovery
- dealer context and permissions
- dealer settings
- contacts
- leads and quotes
- vehicles/stock/acquisitions
- sales and profitability
- job cards
- parts and inventory movements
- schedule/time tracking
- all currently used invoices, forms, PDFs, reports, and dashboards
- Xero, Motorcheck, email, and parts lookup integrations
- real-time dealer-user conversations and notifications
- operational backoffice
- impersonation and import/audit tools

### Do not rebuild by default

- CMS pages/content
- menu builder
- layout builder
- public-site theme management
- generic site aliases/SEO management
- generic dashboard builder
- generic push notification subsystem
- generic report builder until approved use cases are known
- generic automation builder until real production rules are known

## 22. Remaining questions

The decisions received on 2026-07-29 are recorded in
`domain-decisions-2026-07-29.md`. The remaining questions no longer block
the general Laravel/Inertia foundation, but they block their affected
features:

1. Please provide the updated permission spreadsheet before final policies
   and navigation are implemented.

2. Which plan names, prices, intervals, limits, and features are valid, and
   is Stripe or the Cinch backoffice the subscription source of truth?

3. Please provide 5-10 approved example vehicles/sales with expected
   accounting totals for profitability golden-master tests.

4. What is the exact business meaning of VEMC in historical job-card lines?

5. Are duplicate active part codes valid? If not, what identifies the
   canonical part when names differ?

6. Which legacy contact custom fields and sale finance custom fields must
   remain editable and reportable?

7. Are APR profiles global for all dealers? `sys_dealer_aprs` has no dealer
   column and is managed through global backoffice.

8. Should dates be stored in UTC and displayed in `Europe/Dublin`, including
   historical naive dates?

9. May the importer repair known mixed latin1/UTF-8 text and produce a review
   report, or must bytes be preserved exactly?

10. Should either legacy password hash authenticate both app and backoffice
    for a dual-access user, or should each area accept only its original hash?

11. Is the dealer active-period date range a hard accounting lock for
    purchases, sales, costs, job-card closure, parts, and overheads? Who may
    override it?

12. Should saved views, custom fields, and automation builders be deferred
    when the surviving local data is mostly test configuration?

## 23. Start/no-start decision

Work that can begin immediately:

- install and configure Inertia + Vue
- app/admin layouts
- shared navigation shell
- dealer context middleware
- import batch/quarantine infrastructure
- vehicle acquisition-cycle schema and canonical sale import
- historical job-line classification with original-label preservation
- profitability calculator with stored sale VAT rates
- separate finance-subsidy-inclusive profitability projection
- credit-note domains for vehicles, job cards, and parts
- normalized job-card and vehicle-sale statuses
- technician PIN and password-reset-required account handling
- global job-card work categories and dealer-owned job-card pipelines
- real-time dealer chat using private/presence channels
- output inventory and visual regression fixtures for all existing reports,
  PDFs, and forms
- adapters for Xero, Motorcheck, email, and the existing parts server
- test infrastructure
- route skeletons, policy placeholders, and audited impersonation

Work that should wait for the remaining affected decisions:

- RBAC policies
- subscription feature policies
- final profitability acceptance and VEMC classification
- duplicate-part consolidation
- final custom-field scope
- APR ownership constraints
- historical date and encoding transformations
- final dual-area legacy-password policy
- active-period accounting enforcement
- removal or replacement of generic saved-view, custom-field, and
  automation builders

The rebuild is clear to start. The unresolved items are now isolated feature
decisions rather than blockers for the Laravel/Inertia foundation and the
confirmed operational domains.
