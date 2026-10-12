# Job card Closed pipeline — 12 October 2026

Verified legacy sources:
- `plugins/dealer/ajax/service/job-card.php`: loads active `sys_dealer_pipelines_categories` with `catDealer = 0`, ordered by name, without filtering `catJobStatus`.
- `site/themes/cinch.ie/job-cards/job-card.php`: labels the select Closed Pipeline and requires it when `dealerClosedPipeline` is enabled. The saved field is `jobClosedPipeline`.
- The importer already maps `jobClosedPipeline` to `job_cards.job_card_work_category_id`.

Cause: the rebuild's available-category scope accepted global categories only with `dealer_id IS NULL`. The latest import correctly retained the legacy global owner as `dealer_id = 0`, leaving the dropdown empty.

Changes:
- Include zero-owned global canonical categories in the shared availability scope.
- For dealers with closed pipelines enabled, use the same active global category query as the legacy form. Preserve compatibility with older null-owned canonical records.
- Rename the create/edit selector and job card detail label to Closed pipeline. Preserve the existing selected ID on edit.
- Selection is optional when creating/editing an open job card and when submitting for approval. It is required when approving and closing. The close dialog allows selecting the same global Closed pipeline options and preserves a previously saved selection. Reject inactive, foreign-dealer and dealer-specific workflow categories for this global selector.
- Retain the existing stored field and IDs so reports and billing continue using the original classification. Dealer-specific closure workflow categories remain separate.

Verified locally for dealer 11: HTTP 200 form response, feature flag true, options in legacy order: 13 / 14 / 11 / 12 / 16 / 15, with the six names supplied by the user. No schema or data migration required.

Verification: 36 workshop/job card feature tests passed (892 assertions), including create, validation, edit and saved category display. TypeScript check and production asset build passed.

Follow-up validation timing correction: 35 tests passed (580 assertions) across JobCardWorkflowTest, JobCardClosureTest and WorkshopAdministrationTest. Includes creating/editing without a selection, submitting for approval without a selection, rejecting a missing/foreign/inactive selection at closure and saving the selection supplied in the close dialog.
