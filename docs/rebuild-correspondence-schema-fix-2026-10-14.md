# Correspondence email schema compatibility

## Cause

Manual correspondence writes `sending` before contacting the mail transport, then `sent` or `unconfirmed`. The imported MySQL schema restricted `emails.status` to `unsent`, `sent`, `error` and `deleted`, so the initial insert failed before SMTP was called. The SQLite fixture previously created a more permissive table and did not expose this mismatch.

The imported schema also requires `to_name`, restricts `person_type` to contact/lead/user, limits CC to 255 bytes and uses TEXT for content. These definitions did not support invoice correspondence or all values permitted by request validation.

## Changes

- New migration `2026_10_14_130000_normalize_correspondence_email_columns` widens status to VARCHAR(32), person_type to nullable VARCHAR(35), CC to nullable TEXT and content to LONGTEXT. Existing states and history remain intact, with `unsent` retained as the default.
- Correspondence records the recipient name resolved from the contact, lead, user or invoice. Names are limited to the existing 255-character column.
- The legacy importer applies the normalization before copying rows, so another production dump retains these compatible column definitions.
- The shared tenant test fixture now starts with the legacy email constraints and runs the production normalization migration.
- The migration's down method deliberately retains the wider definitions. Narrowing them could truncate history or lose an unconfirmed state and permit a duplicate delivery. Application rollback can keep the normalized schema.

## Verification

- 26 tests / 255 assertions passed with SQLite in memory, including preserving legacy states, default/null behavior, actual MIME headers, invoice PDF attachment, recipient name, idempotency and simulated transport failure.
- Applied the migration to local MySQL `h2o`.
- Native MySQL diagnostic exercised contact 9263 through CorrespondenceController with mail delivery faked: HTTP 302, `sent` recorded, required recipient name stored, an 80,000-byte message and 762-byte CC JSON preserved, duplicate requests blocked, simulated failure recorded as `unconfirmed`, and `document` person type accepted.
- Diagnostic history was rolled back; no live email was sent. The 111 unsent, 19 sent and 1,651 deleted legacy rows remained unchanged after verification.
- PHP formatting and Git whitespace checks passed. No frontend changes were required.
