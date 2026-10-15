# H2O Laravel Rebuild Roadmap

## Objective

The goal of this rebuild is to turn the legacy `app.cinch.ie` platform into a cleaner, more structured Laravel application.

The new version should have clear routing, a better backend architecture, proper authentication and authorization, reliable dealer-scoped data access, formal subscription and plan handling, and a clear separation between the admin area and the dealer-facing application.

It should also make integrations, background jobs, imports, exports, and scheduled processes easier to manage, monitor, and maintain.

## Current Status — 15 October 2026

The current feature inventory is [Legacy features in the rebuild](docs/rebuild-hidden-features-audit-2026-10-06.md).

Of the 32 gaps identified on 6 October, 31 have been implemented in the documented scope; Stripe was removed at the user's request. Separate legacy absence and website dealer-request flows still require confirmation of operational use (U1/U2 in the inventory).

The rebuild is maintained on local `main`. The [15 October legacy sync](docs/rebuild-legacy-sync-2026-10-05.md) covers legacy changes through `58b94af3`, including Xero contact import, overhead allocations, vehicle accessories and dashboard/chat/workflow fixes; the complete PHP suite passed with 561 tests and 6,410 assertions. The preceding implementation baseline was `8e50f6c`. The [14 October delivery](docs/rebuild-remaining-features-2026-10-14.md) covers parts quote approval, listing Excel exports, dealer Dashboard 2.0 settings, VRT17, windscreen finance/photo, category history and custom field groups. Its 83 passing tests are a targeted regression selection.

Next work: financial reconciliation and full workflow acceptance, complete regression and performance checks, integration activation in a test environment, migration rehearsal, backup/restore and a dealer pilot. Implementation status does not establish production acceptance.

The phases and proposed structure below preserve the initial planning reference. Use the current inventory and its delivery references to determine which features are already implemented. The [July task board](docs/rebuild-task-board-2026-07-27.md) is historical planning.

## Rebuild Principles

A few principles should guide the rebuild:

* keep the migrated database as a compatibility layer while rebuilding the application cleanly;
* make hidden legacy rules explicit in the new codebase;
* treat `dealer` as a core application scope;
* separate admin flows from dealer-user flows as early as possible;
* centralize permissions, plan access, and integrations instead of spreading logic across controllers;
* rebuild modules only after authentication, tenancy, and permissions are stable.

## Proposed Laravel Structure

A suggested structure for the application is:

* `app/Http/Controllers/Auth`
* `app/Http/Controllers/App`
* `app/Http/Controllers/Admin`
* `app/Http/Requests`
* `app/Actions`
* `app/Services`
* `app/Policies`
* `app/Jobs`
* `app/Events`
* `app/Listeners`
* `app/Support`
* `app/Integrations`

Suggested route files:

* `routes/web.php`
* `routes/auth.php`
* `routes/app.php`
* `routes/admin.php`
* `routes/api.php`

Suggested route prefixes:

* `/login`, `/logout`, `/password/*`
* `/app/*`
* `/admin/*`
* `/api/*`
* `/webhooks/*`

This structure keeps authentication, dealer-facing features, admin tools, APIs, and webhooks clearly separated.

---

# Rebuild Phases

## Phase 0: Discovery and Legacy Inventory

The first step is to document what the current legacy platform actually does.

The goal is to build a complete inventory of pages, AJAX endpoints, modules, scheduled tasks, integrations, and business rules before rebuilding them in Laravel.

### Tasks

* map all page entry points;
* map all AJAX endpoints under the legacy plugins;
* identify all modules and submodules;
* identify background tasks, imports, exports, and scheduled logic;
* identify role-specific and dealer-specific workflows;
* identify all external integrations;
* identify every plan-based feature restriction.

### Deliverables

* `legacy_route_inventory`
* `module_inventory`
* `integration_inventory`
* `feature_matrix_by_plan`

---

## Phase 1: Laravel Foundation

This phase creates the technical foundation for the new Laravel application.

The aim is to define a consistent structure before rebuilding business modules.

### Tasks

* define controller, request, service, and action patterns;
* configure queues, cache, mail, filesystem, and scheduler;
* define logging and exception handling strategy;
* add an audit logging approach;
* define local, staging, and production environment behavior;
* define coding conventions for modules and domain services.

### Deliverables

* application skeleton;
* environment strategy;
* logging and audit plan.

---

## Phase 2: Authentication and Identity

Access to the system should be rebuilt in a clean and explicit way.

This phase covers login, logout, password resets, session handling, and how legacy credentials transition into Laravel.

### Tasks

* implement login and logout;
* implement password reset flow;
* decide how legacy credentials will transition into Laravel;
* review PIN and auth-code behavior;
* define session lifecycle;
* define current user resolution.

### Deliverables

* Laravel authentication flow;
* credential migration strategy;
* session and login policy.

---

## Phase 3: Dealer Context and Tenancy

Because the platform is dealer-based, dealer scoping needs to be a first-class part of the application.

The goal is to make sure users only see and act on data that belongs to the correct dealer.

### Tasks

* define how the current dealer is resolved;
* create dealer-scoped middleware;
* define query-scoping rules;
* define behavior for super admin, dealer admin, and dealer users;
* prevent cross-dealer data leakage across all modules.

### Deliverables

* `DealerContextService`
* dealer middleware;
* model and query scoping conventions.

---

## Phase 4: Authorization and Permissions

This phase replaces implicit legacy permission checks with explicit Laravel authorization.

Permissions should be easy to understand, test, and enforce consistently.

### Tasks

* define system roles;
* define the permission matrix;
* create policies and gates;
* separate role assignment from feature access;
* enforce object-level and dealer-level authorization.

### Likely Roles

* super admin;
* global admin;
* dealer administrator;
* service manager;
* technician;
* sales executive;
* accounts.

### Deliverables

* `permission_matrix`
* policy map by module.

---

## Phase 5: Subscription and Plan Access

Plan logic should become a formal part of the application instead of being hidden in scattered conditional checks.

The application should clearly know which features each dealer can access, what limits apply, what happens during a trial, and how expiry or suspension should behave.

### Tasks

* define the plan catalogue;
* define trial rules;
* define expiry and suspension behavior;
* define feature flags and limits by plan;
* centralize plan checks into services or middleware;
* define how dealer-level subscription state interacts with user-level access.

### Deliverables

* `PlanAccessService`
* `SubscriptionService`
* feature matrix enforced in code.

---

## Phase 6: Admin Application

The global admin area should be separated from the dealer-facing application.

This keeps operational tools, support flows, dealer management, and subscription management away from normal dealer workflows.

### Tasks

* define the admin route group;
* define admin middleware;
* rebuild dealer management;
* rebuild subscription and plan management;
* rebuild admin users and support tooling;
* add audit and visibility tools for operational support.

### Deliverables

* admin area foundation;
* dealer management backend;
* subscription admin backend.

---

## Phase 7: Dealer Application Route Map

After the legacy inventory is complete, the next step is to translate the old page and AJAX surface into explicit Laravel routes.

### Tasks

* map legacy pages to controllers;
* map legacy AJAX endpoints to controllers;
* split routes by auth, app, admin, API, and webhooks;
* define naming conventions for routes;
* define middleware stack for each route family.

### Deliverables

* `route_map`
* explicit Laravel route files.

---

## Phase 8: Core Module Rebuild Order

The modules should be rebuilt in an order that reduces dependency issues and avoids unnecessary rework.

Recommended order:

1. Dealers
2. Users
3. Subscriptions and Plans
4. Scheduling
5. Contacts
6. Vehicles
7. Job Cards
8. Sales
9. Reports
10. Secondary support modules

### 8.1 Dealers

Includes:

* dealer settings;
* dealer profile;
* dealer-scoped configuration.

### 8.2 Users

Includes:

* user CRUD;
* role assignment;
* status and identity settings;
* profile and credential maintenance.

### 8.3 Scheduling

Includes:

* opening times;
* target hours;
* schedule entries;
* technician availability rules.

### 8.4 Contacts and Vehicles

These modules are shared dependencies for several business workflows.

They should be prepared before rebuilding Sales and Job Cards in depth.

### 8.5 Job Cards

Includes:

* job card lifecycle;
* extras;
* lines;
* faults;
* logs;
* technician flow.

### 8.6 Sales

Includes:

* sales records;
* extras;
* trade vehicles;
* salesperson association.

### 8.7 Reports

Reports should be rebuilt after the operational modules are in place and the business rules are stable.

This avoids building reports on top of rules that may still change during the rebuild.

---

## Phase 9: Integrations

Third-party integrations should be rebuilt with clear boundaries, proper logging, and better visibility when something fails.

### Tasks

* inventory every integration;
* define credential management;
* define sandbox versus production behavior;
* rebuild webhooks explicitly;
* move sync logic into dedicated services and jobs;
* add retry handling, logging, and failure tracking.

### Likely Integration Areas

* Stripe;
* Xero;
* email services;
* push notifications;
* vehicle and stock APIs;
* import and export flows.

### Deliverables

* integration modules;
* webhook controllers;
* sync jobs;
* integration audit logging.

---

## Phase 10: Background Jobs and Scheduler

Slow, recurring, and asynchronous work should move into Laravel-native jobs and scheduler tasks.

### Tasks

* identify slow or asynchronous flows;
* convert recurring legacy logic into Laravel Scheduler tasks;
* convert integration syncs into jobs;
* move notifications and exports into queues where appropriate.

### Deliverables

* queue strategy;
* scheduler plan;
* job catalogue.

---

## Phase 11: Testing and Quality Gates

Testing needs to give confidence that the rebuild can progress safely.

The most important areas to cover early are authentication, dealer scoping, permissions, plan access, and the main operational workflows.

### Tasks

* create feature tests for auth and routing;
* create policy and permission tests;
* test dealer scoping;
* test plan gating;
* test key module workflows;
* test integration entry points with mocks;
* create smoke tests for imports and cutover.

### Minimum Critical Coverage

* auth;
* dealer scoping;
* permissions;
* plan access;
* users;
* scheduling;
* job cards;
* sales;
* integration entry points.

---

## Phase 12: Deployment and Cutover

The final stage is preparing the move from the legacy runtime to the Laravel runtime safely.

The cutover should include rehearsal, rollback planning, production-like validation, and clear checks before go-live.

### Tasks

* decide between a full cutover or phased cutover;
* define a rehearsal environment;
* define the production data refresh plan;
* define the rollback plan;
* verify route, permission, and plan behavior before go-live;
* validate integrations under production-like conditions.

### Deliverables

* cutover checklist;
* rollback checklist;
* release rehearsal plan.

---

# Immediate Next Steps

The recommended implementation sequence is:

1. Generate the full legacy route inventory.
2. Convert that inventory into an explicit Laravel route map.
3. Draft the permission matrix.
4. Draft the subscription and feature-access matrix.
5. Implement authentication, dealer context, and route separation.
6. Rebuild users, dealers, and subscriptions first.
7. Rebuild scheduling next.

---

# Suggested First Working Slice

The first end-to-end Laravel slice should be small, but complete.

It should include:

* login;
* current user context;
* current dealer context;
* app route group;
* admin route group;
* user management;
* permission checks;
* basic plan gating.

This slice unlocks the rest of the rebuild without forcing module decisions too early.

---

# Operational Command Already Available

For database refresh and legacy sync foundation, the project already supports:

```powershell
php artisan legacy:rebuild --generate-models
```

This command keeps the Laravel database, schema artifacts, and generated models aligned while the application layer is rebuilt.
