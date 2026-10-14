# Dealer email sender names

## Configuration

- SMTP account and From address: Back office → Email (`/admin/email-settings`).
- Sender display name: Manage → Dealer Info → Email sender (`/app/manage/dealer-info`). Save using the page's Save button.
- Each dealer can choose Dealer name (default), Sending user's name, or Sending user's name + dealer name. The settings page previews the current user's name and the central From address. The correspondence composer also displays the resolved From header.

## Sending behavior

- Manual correspondence (contacts, leads, users and invoices), job card estimates and SIMI documents use the dealer's preference and the authenticated sending user.
- Background automation templates, reminder assignments, due reminders, chat notifications and unassigned lead alerts use the dealer name.
- The recipient and assigned technician are never used as the sending user. A missing, unnamed or foreign-dealer sender falls back to the dealer name. An empty dealer name falls back to the central system name.
- Every message uses the central SMTP From address. Reply-To follows the existing message-specific behavior.
- `DealerMailSender` resolves each message independently, normalizes display names and does not change global mail configuration. Manual senders are passed explicitly as an Address; queue jobs do not need an authenticated session.

## Schema and rollout

Migration `2026_10_14_120000_add_email_sender_mode_to_dealers` adds `dealers.email_sender_mode` with default `dealer`. Existing dealers and future imports that omit this column receive that default. The migration has been applied to the local MySQL database. Queue workers were instructed to restart gracefully.

For another environment, apply the migration and restart queue workers after deploying the code. SMTP delivery depends on that environment's central mail configuration.

## Verification

- 46 feature tests / 416 assertions passed, using SQLite in memory. Covered actual MIME From and Reply-To headers with the array mail transport, all three modes, settings validation and authorization, serialized reminders, manual estimates and SIMI mail, multiple dealers processed in one automation run, correspondence history/idempotency, chat notifications and inbound leads.
- `npm run typecheck` and `npm run build` passed.
- Native MySQL check: Dealer Info returned HTTP 200; the validated update returned HTTP 302 and persisted the combined preference inside a transaction. Manual and automatic names and the central preview address matched expectations. All diagnostic changes were rolled back.
- No live SMTP email was sent during verification.
