# Legacy Discovery for the Laravel + Inertia + Vue Rebuild

This document captures the current understanding of the legacy `app.cinch.ie` codebase after a full discovery pass across the PHP app, plugin structure, theme files, AJAX endpoints, importer artifacts, and the current Laravel bridge.

The goal is to avoid rebuilding the system "by guessing" when field meanings, hidden relationships, and runtime behavior are only implicit in the legacy code.

## 1. Legacy application shape

### Entry point and bootstrap

- `index.php` starts the session and boots `System`.
- `system/classes/system.php` is the real application kernel.
- Routing is not declared in route files. It is inferred from:
  - the host/site selected at runtime,
  - the active plugin,
  - URL path segments,
  - files that exist under `plugins/...`, `system/admin/...`, `system/ajax/...`, and `site/themes/...`.

### Plugin-driven runtime

- The `dealer` plugin is effectively the main business app.
- `plugins/dealer/config.php` registers dealer admin UI hooks and user metadata fields.
- `plugins/dealer/frontend.php` dispatches top-level sections such as:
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

### Important consequence for the rebuild

The legacy app does not have an explicit route map. For Laravel, we will need to create one from behavior, not from existing route declarations.

## 2. Authentication and user context

### Dealer users

- Dealer-facing users authenticate through `sys_users`.
- Passwords are hashed with PHP `password_hash` / `password_verify`.
- Session key: `$_SESSION['dm-flu']`.
- Legacy login compatibility is possible because the hashes are already standard bcrypt-style PHP password hashes.

### Admin users

- Admin users authenticate through `sys_admin`.
- Passwords are also hashed with PHP password hashing.
- Session key: `$_SESSION['dm-lu']`.

### Hidden user model semantics

Dealer users do not store the most important business fields as normal columns. They are packed into `sys_users.userDetails` JSON.

Keys confirmed in code:

- `dealer`
- `type`
- `permissions`
- `landing page`
- `first name`
- `last name`
- `colour`
- `border`
- `order`
- `pin`
- `distance-display`

### What this means for Laravel

At the moment, the Laravel bridge keeps this as a compatibility layer, but the real rebuild should decide which of these become first-class columns or relations.

At minimum, these look like promotion candidates:

- `dealer` -> `dealer_id`
- `type` -> job/function type
- `permissions` -> authorization role
- `landing page` -> UI preference
- `colour` -> UI preference
- `order` -> schedule/display ordering
- `pin` -> operational quick auth / clocking behavior

## 3. Permission and role ambiguity

The legacy code uses both `userDetails['type']` and `userDetails['permissions']`.

They overlap in practice:

- `type` is used in operational logic such as salesperson, technician, service advisor, service manager.
- `permissions` is also used for authorization checks and sometimes overlaps with business roles.
- `super admin` appears in the permissions dropdown.

### Rebuild risk

We should not assume `type == permissions`.

This needs an explicit decision:

- `type` = job role / business function
- `permissions` = authorization role

That is the most likely interpretation, but it should be confirmed before we normalize the schema.

## 4. Dealer context and subscription gating

`plugins/dealer/global.php` is one of the most important files in the legacy app.

It does all of this:

- resolves the active dealer from `sys_users.userDetails['dealer']`
- loads dealer-scoped integration flags
- derives permissions onto the runtime user object
- enforces subscription status
- gates access to most dealer routes when the dealer does not have an active plan

### Rebuild implication

Dealer context resolution and subscription gating are cross-cutting concerns. In Laravel, this should become middleware plus a dealer context service, not controller-by-controller duplication.

## 5. Module inventory

### Theme module directories found in `site/themes/cinch.ie`

The legacy theme contains business UI modules such as:

- `applied-costs`
- `automations`
- `breaks`
- `categories`
- `contacts`
- `costs`
- `credit-notes`
- `custom-categories`
- `custom-fields`
- `dashboard2.0`
- `documents`
- `email-templates`
- `estimates`
- `invoices`
- `job-cards`
- `keyboards`
- `lead-manager`
- `manage`
- `notes`
- `overheads`
- `parts`
- `payment-partners`
- `pipelines`
- `pipelines-categories`
- `profit-loss`
- `reports`
- `schedule`
- `service`
- `sold-cars`
- `stock-check`
- `tradein`
- `users`
- `vat-rates`
- `vehicles`
- `vehicle-types`
- `views`

### AJAX surface area

The dealer plugin exposes a large AJAX layer under `plugins/dealer/ajax`, including major domains:

- users
- vehicles
- job cards
- leads / quotes
- invoices
- schedule
- reports
- Xero
- dealer profile / manage
- parts
- documents
- integrations

There is also a separate system/admin AJAX layer under `system/admin/ajax`.

### Rebuild implication

This is not just one app. It is at least:

1. dealer operational app
2. system/admin backoffice
3. integrations/API surface
4. background export/import scripts

We should keep those as separate Laravel bounded areas even if they live in the same repository.

## 6. Confirmed data-model findings

### 6.1 Quotes are lead-centric, not contact-centric

The active quote flow uses:

- `quoteLead`
- `quoteLeadName`

The UI and invoice rendering read quotes from a lead relationship.

There is still a legacy ambiguity in `plugins/dealer/ajax/lead-manager/quotes/side.php`, where contact lookup falls back through leads and includes this comment:

`TODO: modify this section if there should be only one-to-one relationship (contact-lead)`

### Current working interpretation

- a quote belongs to a lead
- a contact may have one or more leads
- quote-to-contact is indirect through lead

This should be confirmed before we harden the final Laravel domain.

### 6.2 `opening_times.group_id` and `target_hours.group_id` are not pipeline category foreign keys

This is now confirmed by code behavior.

The legacy front-end creates scheduler/opening-hour events with a plain `groupId` token and sends it through:

- `plugins/dealer/ajax/opening-times/save_events.php`
- `plugins/dealer/ajax/users/save_target.php`

The load endpoints simply return the same token:

- `plugins/dealer/ajax/opening-times/load_events.php`
- `plugins/dealer/ajax/users/load_target.php`

No relational lookup to `pipelines_categories` is involved here.

### Current working interpretation

`group_id` is an event-grouping token for calendar/scheduler behavior.

The current importer note is correct to avoid treating these as relational FKs.

### 6.3 `lineLink` is polymorphic in line items

This is one of the most important findings from the scan.

In the legacy app, `lineLink` is not a clean foreign key to `links`.

It behaves according to `lineType`:

- `cost` -> references a cost-like record
- `part` -> references a part
- `stock` -> references a vehicle/stock item in quote flows

This behavior appears in:

- quote UI
- job card UI
- Xero export logic
- dashboard/report queries
- parts history queries
- invoice rendering

### Rebuild risk

The current Laravel bridge maps:

- `sys_dealer_job_cards_lines.lineLink` -> `job_cards_lines.link_id`
- `sys_dealer_quotes_lines.lineLink` -> `quotes_lines.link_id`

and currently adds:

- `QuoteLine -> belongsTo(Link::class)`
- `Link -> hasMany(QuoteLine::class)`
- a real FK for `quotes_lines.link_id`

That mapping is very likely semantically wrong.

`job_cards_lines.link_id` was already excluded from strict FK generation, but `quotes_lines.link_id` is still treated as a real FK in the generated bridge.

### Recommended target model

Do not keep this as `link_id` in the final domain model.

Safer options:

1. `source_type` + `source_id`
2. `item_type` + `item_id`
3. split tables by line subtype if the business rules diverge strongly

Before we run another full migration/import cycle for the final domain, this should be corrected.

### 6.4 Many "added by" fields are stored as text, not user IDs

Examples like `quoteAddedBy` are free-text names, not stable user foreign keys.

### Rebuild implication

For imported history we should preserve the legacy text as-is.

For new Laravel writes, it would be better to store:

- actor user ID
- actor display name snapshot

That gives integrity for future records without losing historical readability.

### 6.5 File storage is a real migration concern

The legacy app stores files in paths such as:

- `site/uploads/sys_dealers/{dealerId}/...`
- `site/uploads/sys_tmp`
- `site/uploads/sys_import`
- `site/uploads/gowan`

This includes:

- vehicle assets
- job card documents
- PDFs
- import files
- export CSVs

### Rebuild implication

Database transplant alone is not enough. We need a file migration/storage plan.

## 7. Integrations and external dependencies

### Confirmed integrations

- Xero
- Stripe
- Motorcheck
- dealer API via `plugins/dealer/sections/api.php` and `plugins/dealer/classes/api.class.php`
- external API client in `api-client/cinch.class.php`

### Background / batch-like scripts

Under `plugins/gowan` there are operational scripts for exports and remote uploads, including:

- time log exports
- labour exports
- weekly exports
- new dealer import/polling behavior

Some of these use:

- `curl`
- `ssh2`
- SFTP uploads
- filesystem CSV generation

### Rebuild implication

These should become explicit Laravel console commands and queued jobs, with credentials moved into environment/config instead of hardcoded scripts.

## 8. Current Laravel bridge status

The existing Laravel rebuild already gives us a useful compatibility bridge:

- generated schema migrations
- importer command
- zero-to-null normalization
- orphan cleanup report
- generated Eloquent models
- strict foreign keys where feasible

This is good as a transplant layer.

It is not yet the final domain model.

### Important bridge-level mismatch to fix soon

The current bridge still treats quote line `lineLink` as `link_id` and creates a `quotes_lines_link_id_foreign` FK. That should be revisited before the domain model hardens further.

## 9. Questions that should be answered before deeper conversion

These are the points I do not want to guess.

### Confirmed on July 21, 2026

The following decisions are now confirmed by product/domain direction:

- `type` and `permissions` are different concerns:
  - `type` = operational role
  - `permissions` = access level
- quotes belong to leads only
- quotes should not get a direct contact relationship in the new schema
- line items are polymorphic by `lineType`
- valid line types are currently:
  - job cards: `cost`, `part`
  - quotes: `stock`, `part`, `cost`, `freetype`
- when a quote line is `freetype`, it does not point to a table-backed record
- the rebuild includes the backoffice / admin side as well
- `sys_admin` and `sys_users` may be unified into a single `users` table in the final Laravel domain
- all known `userDetails` keys can be promoted into real columns in the final schema

Implementation note:

- the current bridge can safely correct line-item semantics immediately
- full `sys_admin` + `sys_users` unification and `userDetails` column promotion require a larger importer evolution because they involve merging two sources into one target model and expanding one legacy JSON column into multiple real columns

### Implemented in the bridge on July 21, 2026

The Laravel transplant bridge now does this already:

- collapses `sys_users` + `sys_admin` into one target `users` table
- promotes known `userDetails` fields into real columns
- preserves the original user JSON in `legacy_details`
- keeps admin-only data in dedicated columns such as:
  - `legacy_admin_id`
  - `admin_name`
  - `admin_password`
  - `admin_status`
  - `admin_auth_code`
  - `admin_permissions`
  - `admin_login_hash`
  - `admin_date`
  - `admin_ip_address`
  - `can_access_admin`
- keeps `dealer_id` as a real foreign key to `dealers`

Current imported result from the local legacy snapshot:

- `users` total rows: `49`
- overlapping email rows merged by normalized email: `1`
- current merged overlap:
  - dealer user `userId = 15`
  - admin user `adminId = 2`
  - shared email `it@kevinegancars.ie`

Important auth note:

- at least one merged identity currently has different hashes in `password` and `admin_password`
- that means the future Laravel login flow should support controlled fallback or a deliberate password unification strategy for users who historically had separate dealer/admin credentials

### Q1. Should dealer users and system admins remain separate auth realms?

Current legacy state:

- `sys_users` = dealer-facing users
- `sys_admin` = system admin users

Decision needed:

- keep separate tables/guards in Laravel
- or unify identity and keep separate roles/abilities

### Q2. What is the exact semantic difference between `type` and `permissions`?

My current read is:

- `type` = business/job role
- `permissions` = authorization role

Please confirm if that is correct.

### Q3. Is a quote always owned by a lead in the new model?

Current working read:

- yes, quote belongs to lead
- contact access is indirect via lead

Please confirm whether we should:

- keep `lead_id` only
- or add a direct `contact_id` on quotes in the new schema

### Q4. For line items, do you want a polymorphic design in Laravel?

Because `lineLink` behaves differently by `lineType`, I recommend we stop pretending it is one FK.

Please confirm whether we should model this as something like:

- `item_type` + `item_id`

and whether any valid line types exist beyond:

- `cost`
- `part`
- `stock`

### Q5. Which `userDetails` keys should become real columns in phase 1?

My suggested minimum set:

- `dealer_id`
- `type`
- `permissions`
- `landing_page`
- `colour`
- `order`
- `pin`

If you want, we can keep the original JSON as `legacy_details` during transition as a safety net.

### Q6. Does the Laravel rebuild include the old CMS/system layer, or only the dealer application?

The current legacy repo contains both:

- dealer business app
- system/site/CMS/admin infrastructure

That boundary should be explicit early.

### Q7. Should legacy file paths be preserved temporarily or fully migrated into Laravel storage layout from day one?

Either is possible, but it changes how we plan imports and deployment.

## 10. Recommended next steps

1. Freeze answers to the seven questions above.
2. Correct the line-item relation design before more domain code is built on top of it.
3. Produce an explicit Laravel route map by module:
   - web routes
   - admin routes
   - auth routes
   - API routes
4. Normalize the user/account model:
   - guards
   - dealer membership
   - roles and permissions
5. Split the rebuild into bounded domains:
   - CRM / leads / quotes
   - stock / vehicles
   - workshop / job cards / parts / schedules
   - billing / invoices / Xero
   - admin / dealer management / subscriptions
6. Define the file migration strategy.
7. Convert legacy exports/imports/integrations into Laravel commands/jobs.

## 11. Suggested immediate schema correction queue

These are the first schema-level corrections I would queue before pushing the rebuild much further:

1. review `job_cards_lines` and `quotes_lines` mapping away from `link_id`
2. confirm quote ownership model
3. promote selected `userDetails` keys into real columns
4. decide auth guard separation
5. decide whether the CMS/system tables stay in the same app boundary or a separate backoffice boundary
