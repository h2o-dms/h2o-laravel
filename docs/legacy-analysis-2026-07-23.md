# Legacy Analysis - 2026-07-23

This document is a second-pass technical analysis of the legacy `app.cinch.ie` codebase and local legacy database, focused on preparing the real rebuild in Laravel + Inertia + Vue without guessing hidden behavior.

It complements the earlier `legacy-discovery.md` by adding:

- a clearer runtime map
- a route/endpoint contract map
- real data observations from the local legacy database
- a deeper RBAC mismatch analysis
- concrete open questions that should be answered before the rebuild hardens its domain model

## 1. Executive summary

The legacy system is not one application. It is a single PHP codebase that currently mixes:

1. a lightweight CMS / public-site engine
2. the dealer operational app
3. a global admin / backoffice area
4. integration endpoints
5. background export/import scripts

The most important rebuild implication is this:

- the old app does not have an explicit route map
- the old app does not have a stable RBAC model
- the old app stores a meaningful amount of business data inside JSON columns
- the old app contains both active business logic and stale legacy strings at the same time

So the Laravel rebuild should not start from "table rename + controller scaffold". It should start from bounded areas, normalized RBAC, and an explicit route contract.

## 2. Runtime architecture

### 2.1 Bootstrap

- `index.php` starts the session and boots `System`
- `system/classes/system.php` is the actual kernel
- it resolves:
  - host/site
  - admin vs non-admin context
  - active plugin
  - template files to include
  - AJAX response behavior
  - global options
  - runtime error logging

### 2.2 Plugin-driven dispatch

The dealer application is primarily driven by the `dealer` plugin:

- `plugins/dealer/config.php`
- `plugins/dealer/frontend.php`
- `plugins/dealer/global.php`

The plugin declares `%any%` as a route match, so it effectively becomes the default business app on the frontend side.

### 2.3 Top-level dealer sections

The dealer plugin dispatches these top-level sections:

- `login`
- `sales`
- `service`
- `manage`
- `invoice`
- `estimate`
- `print`
- `xero`
- `api`
- `dashboard`

Each top-level section is not a controller. It is usually a file include that sets URL segment variables and then hands off to a theme file.

### 2.4 The UI is AJAX-first

The most important UI pattern is:

- theme page renders shell
- JS loads actual subsection content over AJAX

`plugins/dealer/js/dealer.js` confirms the common contract:

- section load: `plugins/dealer/ajax/{section}/{subsection}.php`
- list search: `plugins/dealer/ajax/{subsection}/search.php`
- save: `plugins/dealer/ajax/{subsection}/save.php`
- delete: `plugins/dealer/ajax/{subsection}/delete.php`
- restore: `plugins/dealer/ajax/{subsection}/restore.php`
- side panel: `plugins/dealer/ajax/{subsection}/side.php`
- optional helpers: `archive.php`, `default.php`, `reset.php`, `duplicate.php`

This is one of the strongest clues for the Laravel rebuild:

- Inertia pages should replace the shell + AJAX include behavior
- the business actions should become explicit controller actions
- but the first pass should respect the current UX boundaries instead of inventing new ones

## 3. Route blueprint seed from the legacy file structure

The legacy app does not expose routes declaratively, but the AJAX directory names already provide a useful route seed.

### 3.1 `manage` area

Observed subsection files under `plugins/dealer/ajax/manage`:

- `automations`
- `categories`
- `contact`
- `contacts`
- `costs`
- `custom-categories`
- `custom-fields`
- `dashboard`
- `dashboard2.0`
- `dealer`
- `email-templates`
- `integrations`
- `invoices`
- `keyboards`
- `lead-manager`
- `lead`
- `overheads`
- `payment-partners`
- `pipelines-categories`
- `pipelines`
- `profile`
- `profit-loss`
- `quote`
- `report`
- `reports`
- `stock-check`
- `technicians`
- `users`
- `vat-rates`
- `vehicle-types`
- `views`

### 3.2 `sales` area

Observed subsection files under `plugins/dealer/ajax/sales`:

- `book`
- `deposit-xero`
- `email-invoice`
- `get-email-templates`
- `purchase`
- `sell`
- `sold-cars`
- `vehicle`
- `vehicles`

### 3.3 `service` area

Observed subsection files under `plugins/dealer/ajax/service`:

- `buy-parts`
- `credit-parts`
- `job-card`
- `job-cards`
- `parts`
- `schedule`
- `sell-parts`
- `technician-job-cards`

### 3.4 Backoffice routing

Global admin pages are routed through:

- `system/admin/*.php`
- `system/admin/ajax/*`

The route style is implicit and dot-based, for example:

- `/admin/.login`
- `/admin/.users`
- `/admin/.settings`

Plugin admin pages extend this through:

- `/admin/dealer/...`

## 4. Authentication and session model

### 4.1 Dealer-facing users

- table: `sys_users`
- session key: `dm-flu`
- passwords: PHP `password_hash` / `password_verify`

This is compatible with a Laravel user provider that validates against existing password hashes.

### 4.2 Global admin users

- table: `sys_admin`
- session key: `dm-lu`
- passwords: PHP `password_hash` / `password_verify`

### 4.3 Admin impersonation exists

`system/admin/ajax/users/loginas.php` allows an admin to log in as a standard user.

That means the rebuild should decide explicitly whether impersonation remains a feature.

### 4.4 `adminPermissions` currently appears mostly unused

`sys_admin.adminPermissions` exists, but the code scan did not show meaningful authorization enforcement based on it.

Current practical interpretation:

- `sys_admin` mostly means "can enter backoffice"
- not "granular backoffice ACL is actually enforced everywhere"

## 5. Dealer context and cross-cutting runtime behavior

`plugins/dealer/global.php` is a high-impact file.

It is responsible for:

- resolving the current dealer from `sys_users.userDetails.dealer`
- projecting permission to the runtime user object
- loading subscription context
- loading dealer integrations
- gating access when subscription status is not active

This should become middleware + a dealer context service in Laravel.

## 6. RBAC reality check: code, spreadsheet, and live data do not match

This is the most important discovery from the second pass.

### 6.1 Roles/options declared in code

The user editor and plugin config still reference roles such as:

- `super admin`
- `administrator`
- `accounts`
- `parts advisor`
- `sales executive`
- `sales manager`
- `service advisor`
- `service manager`
- `technician`

But legacy code also still checks for:

- `salesperson`
- `service adviser`
- `parts adviser`
- `admin`
- `su`

So the codebase already contains inconsistent aliases and likely stale strings.

### 6.2 Roles from the permissions spreadsheet

The current spreadsheet `Permissions .xlsx` uses these headers:

- `Super Administrator`
- `Administrator`
- `Junior Sales`
- `Sales Executive`
- `Sales Manager`
- `Sales Administrator`
- `Junior Service Advisor`
- `Service Advisor`
- `Servicce Manager`
- `Technician`

This is already a different vocabulary than the PHP dropdowns.

### 6.3 Roles that actually exist in the local legacy database today

Observed `sys_users.userDetails.type` values:

- `technician` = 21
- `salesperson` = 16
- `administrator` = 7
- `sales executive` = 2
- `super admin` = 1
- `service manager` = 1

Observed `sys_users.userDetails.permissions` values:

- `technician` = 21
- `salesperson` = 15
- `administrator` = 9
- `super admin` = 1
- `sales executive` = 1
- `service manager` = 1

### 6.4 `type` and `permissions` are not the same field in practice

Observed live combinations include:

- `type = sales executive`, `permissions = administrator`
- `type = sales executive`, `permissions = sales executive`
- `type = salesperson`, `permissions = service manager`
- `type = service manager`, `permissions = administrator`

This confirms:

- `type` is operational job function
- `permissions` is access level

That matches the earlier user clarification and is now backed by live data.

### 6.5 Rebuild implication

The Laravel rebuild should not keep one role column pretending to do both jobs.

Safer target:

- `users.job_role`
- `users.access_role`

or, even better:

- `users.job_role`
- `roles`
- `permissions`
- `role_user`

with a later policy layer that can absorb the spreadsheet matrix cleanly.

## 7. RBAC mismatches that need decisions before implementation

These are the most important unresolved mismatches:

### 7.1 `salesperson` vs `sales executive` vs `Junior Sales`

- live DB heavily uses `salesperson`
- spreadsheet uses `Junior Sales`
- current dropdowns hide `salesperson`

This likely means `salesperson` is a legacy role name that now needs a formal mapping.

### 7.2 `accounts` is used widely in code but does not exist in the local DB or spreadsheet

The code uses `accounts` for many finance/admin actions, but it does not appear in the current local user data and does not appear in the current permission sheet.

### 7.3 `parts advisor` exists in code but not in the spreadsheet or live DB

It may still be a real future role, or it may simply be absent from the current local tenant data.

### 7.4 `service adviser` / `parts adviser` are spelling variants

At least one UI file uses:

- `service adviser`
- `parts adviser`

while the rest of the app mostly uses:

- `service advisor`
- `parts advisor`

These should be normalized in the rebuild.

### 7.5 `su` and `admin` look like stale aliases or mistakes

Example:

- `site/themes/cinch.ie/sold-cars/search.php` checks `["administrator", "su"]`

That should be treated as suspect legacy behavior until proven otherwise.

## 8. Domain and data volume snapshot from the local legacy DB

Observed counts:

- `sys_users` = 48
- `sys_admin` = 2
- `sys_dealer` = 4
- `sys_dealer_contacts` = 9038
- `sys_dealer_leads` = 2
- `sys_dealer_links` = 55
- `sys_dealer_vehicles` = 1794
- `sys_dealer_vehicle_extras` = 1769
- `sys_dealer_sales` = 1862
- `sys_dealer_sales_extras` = 1891
- `sys_dealer_job_cards` = 21283
- `sys_dealer_job_cards_lines` = 98186
- `sys_dealer_parts` = 9324
- `sys_dealer_parts_sales` = 38
- `sys_dealer_parts_sales_lines` = 35
- `sys_dealer_quotes` = 1
- `sys_dealer_quotes_lines` = 1
- `sys_dealer_schedule_timelog` = 56
- `sys_dealer_target_hours` = 169
- `sys_dealer_opening_times` = 257
- `sys_dealer_integrations` = 27
- `sys_dealer_reports` = 46
- `sys_dealer_views` = 49
- `sys_dealer_automations` = 6

### 8.1 State-like values currently in use

Observed `vehicleStatus` values:

- `sold`
- `stock`
- `archived`
- `tradein`
- `deleted`
- `awaiting approval`
- empty string also exists

Observed `saleStatus` values:

- `sold`
- `booked`
- `awaiting approval`

Observed `jobStatus` values:

- `active`
- `closed`
- `back order`

Observed `leadType` values:

- `open`
- `converted`

Observed `contactStatus` values:

- `contact`
- `supplier`
- `deleted`
- `archived`

Observed `contactType` values:

- `customer`
- `supplier`
- `both`

## 9. Critical finding: `job_cards_lines.lineType` is historically dirty

This needs special attention.

The current save path in `plugins/dealer/ajax/job-cards/save.php` clearly expects normalized values such as:

- `part`
- `cost`

and uses those values to decide:

- whether stock should be decremented
- whether vehicle applied costs should be created

However, the live legacy data in `sys_dealer_job_cards_lines.lineType` contains dozens of freeform operational labels, for example:

- `Parts(Peugeot Retail)`
- `Parts (Retail )`
- `Labour (Retail Cust)`
- `Sublet`
- `Forecourt Valet`
- `Tyres`
- `part`
- `cost`
- empty string

So there are really two layers of meaning in the history:

1. a normalized technical meaning used by newer save flows
2. a legacy descriptive / accounting label stored in the same column for older rows

### Rebuild implication

For job card lines, the new schema likely needs both:

- a normalized classification field
- a preserved raw legacy label

Otherwise we will either lose meaning or fail to import the historical rows cleanly.

## 10. `lineLink` and `links` are still separate concerns

`sys_dealer_links` looks like a contact-to-vehicle/registration association table with fields such as:

- `linkContact`
- `linkDealer`
- `linkRegistration`
- `linkMake`
- `linkModel`
- `linkVin`
- `linkVehicle`

That supports the earlier conclusion that `lineLink` should not blindly become a foreign key to a `links` table in every context.

For quote lines and job card lines, `lineLink` behaves more like a polymorphic reference to the source item, while `sys_dealer_links` is its own business table.

## 11. JSON-heavy schema areas

The legacy app stores important structured data inside JSON columns or array-style blobs.

Examples confirmed in code:

- `sys_users.userDetails`
- dealer address / invoice / depreciation structures
- contact address
- contact GDPR / comms preferences
- lead address
- vehicle API details
- finance option details
- vehicle features
- import payload details
- finance partner address
- invoiced-method details
- site SEO
- page SEO
- menu items / positions
- layout structure
- APR periods

### Rebuild implication

The rebuild should classify each JSON field into one of these buckets:

1. real columns
2. child tables
3. JSON that is still genuinely appropriate to remain JSON

## 12. Confirmed business findings still valid

These earlier findings still hold and are confirmed again:

- quotes belong to leads, not directly to contacts
- opening-time grouping is scheduler grouping behavior, not pipeline category FK behavior
- target-hours grouping is also scheduler grouping behavior
- admin and dealer logins are separate guards in the legacy app
- backoffice impersonation exists

One small correction from the deeper DB check:

- the relevant calendar columns are `opGroupId` and `targetGroupId`
- not a generic `group_id` column name

## 13. Calendar / scheduler data observations

Observed `sys_dealer_target_hours.targetDescription` values:

- `Available`
- `Holiday`
- `Unavailable`

Observed `sys_dealer_target_hours.targetGroupId` values:

- many empty
- some generated tokens such as `group_j6m12uepy`

Observed `sys_dealer_opening_times` values:

- `opType` is effectively `Open`
- `opGroupId` is mostly null or empty in the local dataset
- `opTitle` is mostly null or `0`

This strengthens the interpretation that these group IDs are UI/event grouping tokens, not relational business entities.

## 14. Integrations and batch scripts

Confirmed integrations in code:

- Xero
- Stripe
- Motorcheck
- internal dealer API
- external API client under `api-client/cinch.class.php`

### 14.1 Hardcoded credentials still exist in legacy code

The scan found hardcoded external credentials / secrets in legacy integration scripts and clients, including:

- API basic auth in `api-client/cinch.class.php`
- SFTP credentials in `plugins/gowan/*`

These must not be carried forward into the rebuild.

### 14.2 `gowan` scripts are really batch jobs

`plugins/gowan` contains scripts for:

- export generation
- CSV writing
- external uploads
- dealer polling / creation

These should become:

- Laravel console commands
- queued jobs
- config-driven credentials
- audited integration logs

## 15. Rebuild recommendations before coding the real app

### 15.1 Split the rebuild mentally into bounded areas

Recommended initial areas:

1. auth + dealer context
2. users + RBAC
3. vehicles + stock + sales
4. contacts + leads + quotes
5. service + job cards + parts + scheduler
6. reports + views + automations
7. backoffice / admin
8. integrations + jobs

### 15.2 Introduce explicit enums and alias mapping

Create a normalization layer for:

- job roles
- access roles
- state/status values
- old aliases

### 15.3 Preserve raw legacy values during import

Especially for:

- job card line labels
- actor-name snapshots such as `quoteAddedBy`
- freeform status/history fields

### 15.4 Build the first Laravel route map from the legacy subsection boundaries

That is the least risky way to preserve user mental models while still modernizing the stack.

### 15.5 Treat old sales profitability columns as projections, not source-of-truth inputs

The local code scan strongly suggests that sales profitability fields should be treated as derived projections in the rebuild, not hand-maintained values.

Current legacy behavior is inconsistent:

- `SoldCar::calculateSalesFigures()` computes persisted fields
- the vehicle accounting side panel computes "Accounting Gross Profit", "Accounting Net Profit", "Accounting VAT Payable", and "Actual Net Profit" again
- reports and dashboards also recalculate variants of these numbers independently

This is almost certainly why the current stored values drift from the values shown on the vehicle page.

For the Laravel rebuild, the safe design is:

- one canonical profitability projection service
- one projection payload persisted on `sales`
- recalculation triggered automatically whenever dependent data changes

## 16. Confirmed user decisions - 2026-07-23

These decisions are now confirmed and should be treated as rebuild requirements.

### 16.1 Role normalization

- legacy `salesperson` should become `Sales Executive`
- role aliases can be normalized during migration/import:
  - `service adviser` -> `service advisor`
  - `parts adviser` -> `parts advisor`
  - `su` -> `super admin`
  - `admin` -> `administrator`

### 16.2 RBAC source of truth

- the updated permissions spreadsheet will become the authoritative RBAC source
- until the updated sheet arrives, the rebuild should avoid hardening final authorization rules

### 16.3 Job card line historical preservation

For job card lines, the rebuild should preserve:

- a normalized classification for new logic
- the raw imported legacy line label

This is required because `sys_dealer_job_cards_lines.lineType` is historically mixed between normalized codes and legacy descriptive labels.

### 16.4 Canonical sales entity

- `sys_dealer_sales` is the canonical legacy table for the sales domain
- the new system can expose this domain simply as `sales`

### 16.5 Admin impersonation stays

- backoffice impersonation remains a supported feature in the rebuild

### 16.6 Rebuild scope is intentionally selective

This is a total rebuild for improvement, not a 1:1 clone of every legacy subsystem.

Modules/tables that are not operationally required for the dealer platform do not need to be rebuilt just because they exist in the old system.

Examples explicitly identified as removable unless they become necessary:

- `sys_menus`
- `sys_layouts`
- related CMS/site-builder structures

### 16.7 Sales profit values must follow the vehicle page logic

The following legacy sales columns are currently considered unreliable in the old system and must be corrected in the rebuild:

- `saleNetProfit`
- `saleGrossProfit`
- `saleCostsVAT`
- `saleParts`
- `salePartsVAT`
- `saleNetInvoice`
- `saleGrossNetProfit`
- `saleFinanceSubsidy`

The rebuild requirement is:

- these values must match the formulas shown on the vehicle page accounting panel
- they must be recalculated whenever related costs, parts, or job cards change

## 17. Canonical sales profitability logic for the rebuild

The strongest current candidate for canonical profitability logic is the accounting section shown in:

- `site/themes/cinch.ie/sold-cars/side.php`
- supported by `Vehicle::getVehicleMargin()`
- supported by `Vehicle::calculateTotalCost()`

This should become the single calculation service in Laravel.

### 17.1 Core cost inputs

The vehicle page logic uses a total-cost rollup built from:

- purchase price
- purchase VAT content
- applied costs by category
- closed job-card part totals
- warranty costs
- taxes & charges

The category rollups come from `Vehicle::calculateTotalCost()` and `Vehicle::getCostsVehicle()`, which expose:

- `taxex`
- `taxinc`
- `warranty`
- `administration`
- `reconditioning`
- `aftersales`
- `parts`
- `ex`
- `inc`
- `vat`

### 17.2 Vehicle page formulas that should drive the rebuild

#### Accounting Gross Profit

`accgross = retail_price - totals.taxex - totals.warranty - purchase_price_inc_vat`

#### Margin VAT scheme

If VAT scheme is `margin`:

- `accounting_net_profit = accgross / 1.23`
- `vat_payable = max(0, accgross - accounting_net_profit)`
- `invoice_price_ex_tax = retail_price - totals.taxinc - vat_payable`
- `actual_net_profit = accounting_net_profit - (totals.administration + totals.reconditioning + totals.aftersales + totals.parts)`

#### Qualifying / non-margin VAT scheme

If VAT scheme is not `margin`:

- `invoice_price_ex_tax = (retail_price - totals.taxinc - totals.warranty) / 1.23`
- `accounting_net_profit = invoice_price_ex_tax - (purchase_price_inc_vat - purchase_vat_content)`
- `vat_payable = retail_price - totals.taxex - totals.warranty - invoice_price_ex_tax`
- `actual_net_profit = ((retail_price - totals.taxinc - totals.warranty) / 1.23) - (totals.ex - totals.taxinc)`

### 17.3 Proposed mapping of legacy columns to canonical meanings

The rebuild should use stable business meanings for these values:

- `saleGrossProfit` -> Accounting Gross Profit
- `saleGrossNetProfit` -> Accounting Net Profit
- `saleNetProfit` -> Actual Net Profit
- `saleFinanceSubsidy` -> Finance Subsidy

The remaining cost fields should be clarified and normalized rather than copied blindly:

- `saleCosts`
- `saleCostsVAT`
- `saleParts`
- `salePartsVAT`
- `saleNetInvoice`

These should be computed from the same canonical sales projection service so they always agree with the accounting panel.

### 17.4 Important legacy inconsistency discovered

The current persisted calculation in `SoldCar::calculateSalesFigures()` does not fully match the accounting panel.

Most importantly:

- the persisted net profit logic does not match the full "Actual Net Profit" logic used in the vehicle page
- parts treatment differs
- warranty/tax handling differs by path
- multiple reports recompute profitability independently instead of trusting one canonical source

This should not be copied into Laravel.

### 17.5 Recalculation triggers required in the rebuild

The new system should recalculate the sales profitability projection whenever any of these change:

- sale retail/invoice data
- sale VAT type / VAT scheme
- vehicle purchase price
- vehicle purchase VAT
- applied cost create/update/delete
- job card status transitions that affect inclusion in costs
- job card line create/update/delete when the vehicle is linked
- closed job-card part totals
- warranty-related applied costs
- taxes & charges applied costs
- finance subsidy

### 17.6 Where the legacy app currently recalculates

The old app already attempts partial recalculation in some flows:

- `plugins/dealer/ajax/sold-cars/save.php`
- `plugins/dealer/ajax/vehicles/save.php`
- `plugins/dealer/ajax/applied-costs/save.php`
- `plugins/dealer/ajax/applied-costs/delete.php`

### 17.7 Where the legacy app does not reliably recalculate

The scan strongly suggests recalculation is missing or inconsistent when profitability changes because of:

- job card line changes
- job card status changes
- job card archive/restore/delete paths
- other indirect cost mutations
- independent report/dashboard formulas diverging from the persisted fields

### 17.8 Recommended Laravel implementation

For the rebuild, profitability should be implemented as a proper domain projection:

1. `SalesProfitabilityCalculator`
2. `RecalculateSaleMetrics` action/job
3. domain events or explicit service calls from all dependent write paths
4. a persisted projection on `sales`
5. optional audit trail of calculation inputs / version

That gives:

- one canonical formula
- no drift between screen and database
- deterministic rebuild behavior
- easier testing

## 18. Candidate out-of-scope legacy areas

Based on the confirmed rebuild direction, the following legacy subsystems are good candidates to exclude from v1 unless the dealer platform depends on them directly:

- CMS page builder
- menu builder
- layout builder
- public-site theme management
- page SEO content management
- aliases / redirects management not required by the dealer app

In practical legacy terms, this likely means most of the following can stay out of scope:

- `system/admin/pages.php`
- `system/admin/page.php`
- `system/admin/menus.php`
- `system/admin/menu.php`
- `system/admin/layouts.php`
- `system/admin/layout.php`
- `system/admin/themes.php`
- `system/admin/site.php`
- related `sys_pages`, `sys_layouts`, `sys_menus`, `sys_content`, `sys_redirects`, `sys_aliases`

If the rebuild later needs a marketing/public website, that should be designed separately instead of being inherited automatically from this legacy CMS.

## 19. Open questions that should be answered before the rebuild hardens the domain

1. When the updated permissions spreadsheet arrives, what is the exact final access matrix for:
   - `Sales Executive`
   - `Sales Manager`
   - `Administrator`
   - `Super Administrator`
   - `Technician`
   - any retained `Accounts` / `Parts Advisor` / service roles if they remain

2. Should `Accounts` remain a first-class access role in the rebuild if it appears in the updated spreadsheet, even though it is not present in the current local DB sample?

3. Should `Parts Advisor` remain a first-class role if it appears in the updated spreadsheet, or should it be deferred until a tenant explicitly needs it?

4. For `saleCosts` and `saleCostsVAT`, do you want the new system to preserve the legacy field names only for compatibility, or can we rename them in the Laravel schema to clearer projected names?

5. For `saleNetInvoice`, do you want to keep the legacy name, or replace it with a clearer projected meaning such as `invoice_price_ex_tax` in the new schema and map it during import?

6. For calendar/opening-time rows where `opTitle` is `null` / `0`, should the new schema simply treat title as optional display text rather than trying to infer another relation?
