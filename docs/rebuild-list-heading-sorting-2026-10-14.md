# List heading sorting — 14 October 2026

## Behaviour

- Clicking a data heading sorts ascending; clicking it again sorts descending.
- An arrow and `aria-sort` show the active direction. Headings support keyboard navigation.
- Server lists retain applied query parameters and page size, reset to page one, and sort the complete filtered dataset before pagination.
- Existing sort dropdown choices and default ordering remain available.
- Settings tables that already load their complete dataset sort locally without changing their source arrays.

## Coverage

- Configurable lists: current/sold stock, contacts, leads, parts, parts purchases/sales, quotes, users, VAT rates, payment partners, job card pipelines and job cards (including WIP).
- Other paginated lists: costs, overheads, financial documents and invoice sources, uploader, saved report definitions, backoffice dealers and vehicle models.
- Complete settings/preview tables: email templates, custom fields, vehicle categories, automations, plans, dealer imports, APRs and stock reconciliation.
- Action and selection headings remain plain. Financial statements, scheduler calendars, monthly target grids and individual report result tables are outside this change.

## Implementation

`SortableTableHeading.vue` uses the existing `sort` query parameter with `column:asc` / `column:desc` values. `ColumnSortOption.vue` reflects heading choices in existing dropdowns. Local complete arrays use `useTableSort.ts`.

`ListSorting` accepts only registered columns and active custom fields belonging to the current dealer. SQL expressions are built from application-owned columns; custom JSON paths remain bound parameters. Existing dealer filters and authorization remain in place. Names use related labels; amounts use numeric casts and canonical financial snapshots where present. Invoice source credit notes sort by their displayed signed amount. WIP sorting follows the displayed status precedence and filtered schedule alert rules.

No schema migration or external integration change is required.

## Verification

- Latest targeted run: `ListingSortingTest` and `JobCardManagementTest`, 19 passed / 677 assertions, using SQLite memory.
- Earlier regression selection covered 50 unique list, filter, access, pagination and catalogue scenarios; a missing required fixture field was corrected and its test rerun successfully.
- Native MySQL validation: 253 mapped listing/column SQL expressions executed with `LIMIT 0`, no failures. A separate native controller invocation validated WIP sorting with HTTP 200.
- TypeScript typecheck passed. Production Vite build passed.
- Browser: contacts sorted ascending then descending; active direction, sort dropdown, filter retention, page size and page reset verified.
- Local composable check: ascending/descending text and numbers, natural text order, stable ties, empty values and source immutability passed.
- Temporary browser authentication session invalidated after verification.
- Work remains on local `main`; no push.
