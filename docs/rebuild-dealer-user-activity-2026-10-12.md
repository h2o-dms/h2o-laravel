# Dealer user activity — 12 October 2026

## Access

Back office → Dealers → **User activity**, or the same button in dealer settings.
Route: `/admin/dealers/{dealer}/activity`. Requires `dealers.view`; editing dealer settings still requires `dealers.manage`.

Filters: inclusive date range, user (including inactive users), and unattributed/system records. Defaults to the current month. Rows can be sorted by each metric. Totals and the latest 20 failed requests respect the filters.

## Metrics and attribution

- Vehicles added and job cards created: original creation date; historical `added_by` / `created_by`.
- Vehicles invoiced: sold vehicle sales by sale date; financial document issuer ID, falling back to legacy sale extras `recorded_by`. Assigned salesperson is not used as the issuer. Booked and cancelled sales are excluded.
- Parts sales and purchases: posted invoices by document date, issuer ID or legacy `added_by`; quotes and credit notes excluded. Counts documents, not physical quantities.
- Vehicle costs applied: original creator ID or legacy `applied_by`, by application date.
- Parts, catalogue costs, contacts, leads and lead quotes created: historical creation information where available; stable creator IDs for new interactive records.
- Validation (422), system (5xx) and other request (4xx) errors: one count per failed request, regardless of the number of invalid fields.

Exact IDs take precedence. Historical names are resolved only if exactly one user in that dealer matches (trimmed, case insensitive). Numeric legacy author IDs must belong to the dealer. Foreign/deleted IDs, ambiguous/missing names and automations remain unattributed. Inactive users remain visible.

`dealer_record_creators` records one creator per module and record. Observer inserts share the business transaction, so rollbacks do not count. Updates do not create new entries. No save clicks are counted. Imports and background jobs are not attributed to an interactive user; automation job cards are also excluded from interactive attribution.

## Coverage limits

Legacy contacts and leads often have no original author. Old parts and catalogue costs can lack a creation date. These cannot be reconstructed; new records are tracked from deployment. Unknown-date records are excluded from period counts; known-date records without a creator appear in the unattributed row.

Historical error logs are included when available. New authenticated dealer requests record HTTP failures and Laravel validation redirects. Browser-side validation/JavaScript errors, infrastructure failures before Laravel (such as nginx 502s), and failures returned only by external background integrations are not captured by this middleware.

New error records contain generic messages, route patterns, method, user and dealer. They do not capture submitted values, query strings, raw exception messages or traces. Existing server logging remains available for technical diagnosis. The activity screen does not expose legacy request payloads or traces.

## Verification

- SQLite feature tests cover historical author resolution, duplicate names, cross-dealer IDs, date boundaries, invoice types, stable IDs after renaming, all eight creation modules, automation exclusion, transaction rollback, web validation redirects, error classification, payload privacy and admin permissions.
- Existing back office, job card, parts, purchases, sales and cost tests remain passing.
- TypeScript check and production asset build performed.
- Additive migration applied locally. Read-only query against dealer 11 / July 2026 returned 47 users and historical counts successfully, without contacting external services.
