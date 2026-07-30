# Rebuild Domain Decisions - 2026-07-29

Status: Accepted for implementation unless explicitly marked for review.

This document records business answers supplied after the rebuild-readiness
audit. It supersedes the corresponding open questions in
`rebuild-readiness-analysis-2026-07-28.md`.

## 1. Local dealers, production discovery, and orphan data

The current local source snapshot contains four dealer records:

- ID 1
- ID 3
- ID 6
- ID 8

These IDs are valid only for the local development snapshot. They are not a
hard-coded production allowlist.

The final migration will run against a fresh snapshot of the real legacy
database. The importer must discover valid dealers from `sys_dealer` in that
source, import all of them, and validate dependent records against that
discovered set. Production may contain different IDs and a different number
of dealers.

References to dealer IDs missing from the source dealer table may be
discarded when they cannot be attached to an existing operational tenant.
Values such as 0, 2, and 7 are examples from the local snapshot, not global
rules. The importer must:

- never hard-code the local dealer IDs
- never create fake dealers to satisfy those references
- remove the unusable row from the operational target table
- record the table, relationship, and affected row count in the cleanup report
- use quarantine only when a later business or audit requirement needs the
  complete orphan payload

Quarantine is therefore supported as an import design, but it is not required
for currently unused orphan data.

Before the final production import, run the complete process against a
read-only copy of the real database and produce dealer counts, per-dealer row
counts, orphan counts, source/target reconciliation, and a cleanup report for
approval.

## 2. Vehicle identity and stock cycles

A vehicle returning as a trade-in creates a new vehicle/stock record.

Example:

1. stock record A is sold to a customer
2. the customer later returns the same physical car as a trade-in
3. stock record B is created for the new acquisition
4. record A and its original sale remain immutable historical records

Registration and chassis uniqueness applies only to the active stock cycle,
not across all history. The final design should support an optional
`previous_vehicle_id` or equivalent provenance link without reusing the old
vehicle ID.

## 3. Duplicate legacy sales

When multiple ordinary sale rows exist for the same vehicle:

- the row with the highest legacy `saleId` is canonical
- lower IDs are not inserted as additional live sales
- lower IDs are preserved in import history/audit data
- supplier credit rows must first be separated from customer sales before
  applying this rule

The importer must report every canonical selection and its superseded source
IDs.

## 4. Historical job-card line classification

All historical line values must contribute to financial calculations when
they have a financial amount. Classification needs two independent
dimensions.

### 4.1 Item category

The item category answers what was supplied:

| Normalized category | Matching legacy labels | Rows in current snapshot |
|---|---|---:|
| `part` | exact `part` and labels containing `Parts` | 54,622 |
| `labour` | labels containing `Labour` | 19,505 |
| `valeting` | `Valet`, `Wash`, `Hoover`, and forecourt/test-drive preparation labels | 4,351 |
| `tyre` | labels containing `Tyres` | 1,435 |
| `sublet` | `Sublet` and `Sublet Internal` variants | 1,078 |
| `legacy_vemc` | `vEMC` and related VEMC labels not already classified as tyres | 836 |
| `goodwill` | standalone `Service G.W.` | 71 |
| `generic_cost` | exact modern `cost` rows | 24 |
| `unclassified` | blank or unknown type | 16,264 |

The 16,264 blank rows contain only 17 non-zero rows, totalling 1,844.00.
Those 17 rows require review instead of being silently excluded.

`legacy_vemc` remains a named legacy category until the business meaning of
VEMC is confirmed.

### 4.2 Work category

The work category answers why the work was performed or who bears the cost.
The six global values are:

1. Internal Work
2. Manufacturer Warranty
3. 3rd Party Warranty
4. Internal Warranty
5. Retail Work
6. Other

Initial historical mapping:

| Legacy label signal | Work category |
|---|---|
| `Retail`, `Retail Cust`, `Retail Customer` | Retail Work |
| `Internal`, excluding `Internal War` | Internal Work |
| Peugeot/Nissan/Citroen/DS `War` or `Warranty` | Manufacturer Warranty |
| `Mapfre War` or another external warranty provider | 3rd Party Warranty |
| `Internal War` | Internal Warranty |
| `Goodwill`, `G.W.`, blank, or unmatched | Other |

The classifier must preserve the original label, classifier version, matched
rule, item category, and work category. No historical `lineLink` should be
turned into a part/cost FK unless the source contract proves the reference.

## 5. VAT and profitability

Historical profitability uses the VAT rate stored with the sale, including
historical rates such as 21 percent. It must not reproduce the page's fixed
division by 1.23.

This decision should be reconfirmed when the profitability calculator is
implemented, because approved golden-master examples are still required.

Finance subsidy remains separate:

- `actual_net_profit` excludes finance subsidy
- `profit_including_finance_subsidy` includes it
- the subsidy amount is exposed independently

No controller, report, Vue component, or integration may reimplement these
formulas outside the canonical profitability service.

## 6. Credit notes

Credit notes are not negative customer sales. The rebuilt system must support
credit-note workflows in three bounded contexts:

- parts
- job cards
- vehicles

Each context owns its business rules and source document. Shared numbering,
PDF rendering, Xero synchronization, tax totals, audit fields, and status
semantics may live in shared services.

Legacy negative vehicle-sale rows that represent supplier returns are
preserved in import history and transformed into vehicle purchase/supplier
credit notes.

## 7. Status normalization

### Job cards

Allowed operational statuses:

- `active`
- `awaiting approval`
- `closed`

`back order` is no longer valid and is normalized to `active`. Unknown future
legacy statuses must be reported rather than guessed.

### Vehicle sales

`booked` and `awaiting invoice` represent the same state. The canonical value
is:

- `awaiting invoice`

The importer normalizes `booked` to `awaiting invoice` in both `sales` and
`vehicles`.

## 8. Users, credentials, PINs, and tenancy

- an operational user belongs to exactly one dealer
- a technician PIN is only for technician clocking/access flows
- PIN values must be hashed, rate-limited, and audited in the rebuilt system
- non-technician users do not use PIN authentication
- existing password hashes remain valid
- users with no legacy password receive a random unknown hash
- those users are marked `password_reset_required`
- a real password can be assigned later through an administrator reset

No shared default password is generated or documented.

## 9. Job-card work categories and pipelines

`sys_dealer_pipelines_categories` contains global work categories, not dealer
pipelines. Its Laravel bridge name is:

- `job_card_work_categories`

`job_cards.job_card_work_category_id` references this global table.

`sys_dealer_job_cards_pipelines` contains dealer-configurable job-card
pipelines. Its Laravel bridge name is:

- `job_card_pipelines`

`job_cards.job_card_pipeline_id` references this dealer-owned table. Pipeline
names, status, default selection, and applicable job-card status are scoped
to one dealer.

The legacy dealer setting is a boolean feature flag:

- `dealers.closed_pipeline_enabled`

The unused legacy `jobType` is retained only as `legacy_type_id` in the
transplant bridge and has no FK or active domain meaning.

## 10. First-release integrations

Required:

- Xero
- Motorcheck
- email delivery
- current server-based parts lookup API

The parts lookup can later be brought into the Laravel application, but the
first release preserves the server integration behind a dedicated adapter.

Gowan exports and Sirv/image integration are not currently confirmed as
first-release integration work. Existing documents and image files still
need to remain usable where required by the mandatory output scope.

## 11. Reports, PDFs, and forms

All currently used reports, PDFs, and forms are in the first-release scope.

Implementation requirements:

- inventory every output and its route/source query
- collect an approved sample of every output
- preserve content, totals, required fields, and operational/legal meaning
- use visual regression tests for exact-layout outputs
- allow an intentional redesign only after explicit approval

This is a large workstream and must be split by output family rather than
treated as one late project task.

## 12. Final cutover timing

The definitive upload/document snapshot and write-freeze window are deferred.
They will be planned after the rebuilt application is running and its core
workflows appear correct.

The importer must remain repeatable against fresh snapshots throughout
development.

## 13. Conversations and real-time chat

### Membership and tenancy

- a direct conversation has exactly two participants
- a direct conversation is unique for that participant pair within a dealer
- participants must be operational users of the conversation's dealer
- backoffice-only users cannot participate
- impersonation does not add the backoffice identity as a participant

The final schema should enforce direct uniqueness with a canonical
`direct_key`, based on sorted participant IDs, and a unique
`(dealer_id, direct_key)` index. Group conversations have a null direct key.

### Messages, mentions, and attachments

Do not place arbitrary file metadata or tag semantics inside `content`.

Recommended final structure:

- `conversation_messages`: author, conversation, text body, edit/delete data
- `conversation_message_attachments`: original name, MIME type, byte size,
  storage disk, storage key, uploader, checksum, scan status, timestamps
- `conversation_message_mentions`: message and mentioned user
- `conversation_participants`: membership and `last_read_at`

Images are attachments with an image MIME type. Message `content` remains
plain text or a controlled rich-text representation. Attachment access uses
authorized download routes, not public storage paths.

### Real-time delivery

The first release requires real-time messages and notifications.

Recommended implementation:

- Laravel Reverb as the WebSocket server
- Laravel Echo with Vue
- queued `MessageCreated`, `MessageEdited`, `MessageDeleted`, and read-state
  broadcast events
- private or presence channel `conversation.{id}`
- channel authorization requiring active participant membership and matching
  dealer context
- database commit before broadcasting
- unread counts based on `last_read_at`
- reconnect/catch-up from the database so WebSockets are never the source of
  truth

Production operations must include the Reverb process, queue workers, secure
WebSocket proxying, allowed-origin configuration, restart/deployment hooks,
and monitoring.

## 14. Additional module decisions - 2026-07-30

### 14.1 Dashboards and profit and loss

The first release keeps both legacy dashboard concepts as separate pages:

- the current Dashboard
- Dashboard 2.0

They must not be merged during the initial rebuild. The two Inertia pages may
present different metrics and layouts, but they must consume the same
canonical financial, stock, service, and technician projections. Duplicated
legacy profitability formulas must not be copied into separate Laravel
implementations.

The hidden Profit & Loss page is required in the first release. Its calculation
must be rebuilt from canonical internal issued documents and financial
movements. Those internal records are the source of truth. Xero is an external
accounting integration and reconciliation target; differences must be
reported rather than changing internal results silently.

### 14.2 Issued documents and numbering

An issued invoice is immutable.

Corrections are made through a credit note and, where required, a replacement
document. An administrator must not silently edit or reopen the financial
content of an issued invoice.

Invoice, quote, and credit-note numbers use a plain numeric sequence:

- no year prefix or suffix
- no annual reset
- no formatted business code embedded in the identifier
- one independent sequence per dealer
- one independent sequence per document family

Sequence allocation must be transactional and concurrency-safe. A document
number is assigned according to its lifecycle rule and is never reused.

### 14.3 Lead quotes

Quotes remain editable after issue. Editing does not require creating a new
quote record or forcing a replacement version.

The rebuilt system must still:

- audit every edit
- record when and to whom a quote was sent
- preserve the exact PDF attached to a historical email where practical
- regenerate the current quote document from the latest values

Quote lifecycle statuses and expiry behavior remain to be confirmed.

### 14.4 Parts availability and job-card consumption

Quotes do not reserve parts inventory.

An open or awaiting-approval job card also does not reserve or reduce the
available stock quantity. Part quantities remain in stock until the job card
is closed.

Closing the job card:

- creates the part inventory consumption movements
- reduces available/on-hand quantity
- must be transactional and idempotent
- must not consume the same line twice on retries

A later credit or approved reopen/correction must use compensating inventory
movements rather than deleting the original movement history.

The inventory valuation method remains pending.

### 14.5 Scheduler multiplicity

One job card may have:

- multiple technicians
- multiple schedule entries
- simultaneous assignments when operationally required

The same technician may have overlapping schedule entries. The scheduler must
display the conflict clearly but must not block saving it. Permission for
manual time corrections remains pending.

### 14.6 Dealer VAT rates and baseline records

VAT rates are dealer-owned and are administered through the functionality
currently found at `/manage/vat-rates`.

The legacy code confirms that provisioning a dealer creates eight baseline
rates covering:

- margin vehicle sales
- margin vehicle purchases
- qualifying vehicle sales
- qualifying vehicle purchases
- UK zero-rated vehicle purchases
- purchasing parts
- service parts sales
- retail parts sales

These are starter records, not shared runtime rows. The Laravel
`ProvisionDealer` workflow should clone a versioned baseline VAT seed set for
the new dealer. Each resulting row belongs to that dealer and may be managed
according to permissions.

Historical transaction lines must snapshot the applied VAT rate and values so
later edits to a dealer VAT definition do not change issued documents.

### 14.7 Stock Check

The hidden Stock Check/stock reconciliation page is not required in the first
release. It should be excluded from the initial navigation and implementation
backlog.

Its source data should not be discarded merely because the UI is deferred.
The workflow can be reconsidered after the first release.

### 14.8 Active legacy API

The old `/api` endpoint has an active external consumer and therefore requires
a cutover compatibility plan.

API discovery, replacement, credential changes, and consumer coordination are
deferred until the Laravel rebuild is approximately 90% complete. Until then,
the legacy application remains the live provider and this API work does not
block foundation or operational module development.

The consumer is another company that retrieves vehicle data for the dealer's
public website. The representative request is a JSON `POST` containing:

- a dealer API credential
- a `get.Vehicles` operation
- `advertise = yes`
- `status = stock`

The real secret is intentionally omitted from documentation. Credential
rotation will be coordinated with the external company during the late
transition phase so the live website feed is not interrupted.

The published legacy flow is read-only. It currently exposes:

- contacts
- customers
- VAT rates
- stock lists
- suppliers
- global models
- vehicles

Authentication currently combines a dealer-specific plaintext secret with an
IP allowlist. Requests and truncated responses are written to
`sys_dealer_apiLog`.

The rebuilt API must:

- preserve the active consumer's required payload contract during cutover
- discover the consumer, source IPs, request shapes, filters, and response
  expectations from real logs or integration documentation
- capture fresh sanitized contract samples when the late API transition phase
  begins, because the legacy API retains logs for only one month
- use a dealer-scoped credential
- store credentials securely
- retain IP allowlisting as defense in depth
- rate-limit and audit requests
- scope each client credential to approved resources, filters, and response
  fields
- remove internal purchase, supplier, stocking, customer, and profit fields
  from the website feed unless the consumer proves they are required
- provide an overlap/testing window before the legacy endpoint is retired

The source review found two compatibility details:

- `advertise` is not currently parsed as a general filter, but the vehicle
  response always excludes records explicitly marked not to advertise
- `from_date` and `to_date` are defective because the legacy implementation
  compares the supplied date to the vehicle make name

The replacement should support `advertise` explicitly and define date
filtering against a real vehicle date. It must not reproduce the date bug.
The full observed contract is recorded in
`docs/legacy-api-contract-2026-07-30.md`.

This machine-to-machine compatibility API does not require introducing
Sanctum to the dealer web login. Its authentication can be designed
independently from browser sessions.

### 14.9 Finance and warranty partners

Payment Partners are primarily financial institutions. Some of those
institutions can also receive a warranty-claim job-card invoice instead of
the customer.

The target should keep one partner organization directory to avoid duplicate
institutions, with explicit capabilities such as:

- `finance_provider`
- `warranty_claim_recipient`

Vehicle-finance and warranty-claim workflows remain separate and show only
partners with the relevant capability. Contact details and Xero linkage are
shared by the organization.

## 15. Decisions still pending

- final finance-subsidy accounting treatment beyond the two-metric approach
- approved profitability examples for golden-master tests
- the business meaning of VEMC
- updated permission spreadsheet
- final plan/subscription matrix
- parts inventory valuation method
- dashboard and Dashboard 2.0 KPI lists
- quote lifecycle statuses and expiry behavior
- manual time-edit rules
- timezone policy for new and historical records
- active-period accounting lock behavior
- duplicate part-code resolution
