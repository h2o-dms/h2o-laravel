# Job cards: WIP, saved Views and template catalogue — 2026-10-12

## Legacy parity

The WIP column is always visible, independently of the selected View. Indicators use the same priority as `site/themes/cinch.ie/job-cards/search.php`:

1. Closed: grey check.
2. Running timer: green dot.
3. Completed technician log: orange dot.
4. Sent to technician, without an alert: blue dot.
5. Alert/event: red dot.
6. Otherwise: no status.

Legacy alert semantics are preserved: an automated job without a matching non-deleted schedule event is flagged only when scheduled work exists in the filtered result set. Schedule date boundaries follow the listing filters. WIP timer/completion checks use all logs for the job, as in the legacy.

## Saved Views

The list now uses the existing dealer/user-scoped View manager and selector. Column order and selection apply to the table and the mobile details. Selection persists per user; private/shared views retain existing access checks. WIP remains fixed before the selected columns. Extra row values support priority, reference, odometer with units, cost, customer/stock type, primary technician, phone and vehicle details.

## Templates

The editor no longer receives a full catalogue or renders thousands of options in every line. Existing lines resolve their exact cost/part IDs, including IDs beyond the former 2,000-item cutoff. Item metadata is fetched in batches across templates. Missing, inactive or foreign-dealer items keep the existing omission warning.

New selections use the existing bounded catalogue search: type-specific cost/part search, two-character minimum, 250ms debounce, at most 12 matches, stale request cancellation, keyboard selection and explicit catalogue ID. Existing quantities/prices remain unchanged until a replacement item is selected. The Templates button remains available.

## Verification

- 41 feature tests passed (928 assertions): job-card listing, WIP precedence/date rules, View preference/access, templates/catalogue batching and workshop workflows.
- Vue typecheck and Vite production build passed.
- Local authenticated HTTP-kernel requests: job-card listing and template management both returned 200.
- Dealer 11: 25 displayed jobs and 4 available Views; 59 templates / 689 valid lines.
- Template response approximately 576ms in the local PHP kernel, 19 total queries, with one costs query and one parts query limited to IDs used by templates. This is a backend measurement, not a browser load-time benchmark.
- Private diagnostics: `storage/app/job-card-listing-20261012`.
