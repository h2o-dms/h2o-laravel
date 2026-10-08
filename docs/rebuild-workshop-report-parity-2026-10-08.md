# Workshop report 173 parity — 2026-10-08

Validated dealer 11, 1–31 July 2026 against the legacy implementation and the production dump dated 2026-10-08.

## Corrections

- Saved date rules compare calendar dates, including every record on the final day.
- Job-card reports require a positive job total, matching the legacy query.
- Imported timer starts are UTC TIMESTAMP values; ends were Dublin-local DATETIME values. Normalize untouched imported ends to UTC and retain the original in `legacy_end_local`. Native and corrected intervals remain untouched. Future imports apply the same normalization.
- Preserve blank original line types in `legacy_item_type`. The importer infers operational types for editing; legacy reports excluded these lines. July included 3.75 inferred labour hours (€345.94) that should not contribute to workshop report totals.
- Round workshop efficiency/productivity/utilisation to whole percentages. The legacy Jobcards Closed card counts the filtered report rows.

## Verification

All 19 supplied summary indicators match. Key totals: 548 job cards, 772.65 clocked hours, 826.16 sold hours, recovery €81.90, parts €93,359.43, parts/job €170.36, parts/hour €113.00. Efficiency/productivity/utilisation: 88% / 107% / 82%. Work mix: 23.98% / 32.14% / 0.24% / 6.27% / 37.36%.

The 548 job IDs match the legacy query exactly. The complete summary is independent of pagination and matches CSV export. Authenticated report and print routes returned HTTP 200; the report response contained all 19 matching indicators. Automated tests: 31 passed, 387 assertions, including import idempotency, DST boundaries, native timer edits, and job-card report date/type filtering.

Local migrations normalized 9,914 imported completed intervals. Timer backup (gzip verified): `C:\projects\cinch_git\backups\report-parity-20261008\timelogs-before.sql.gz`. Diagnostic scripts and detailed results are private under `storage/app/report-parity-20261008`.

