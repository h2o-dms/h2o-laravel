# Rich email messages and attachments — 14 October 2026

## Scope

The existing email composers now share `EmailMessageEditor.vue`:

- Correspondence for contacts, leads, users and invoices/documents.
- Job card repair estimates.
- Vehicle sale SIMI forms.

The editor supports headings, bold, italic, underline, strikethrough, ordered/unordered lists, quotes and links. Users can add/remove up to ten attachments, with a combined limit of 10 MB. Supported files: PDF, JPEG/PNG/GIF/WebP images, Word, Excel, CSV, text and ZIP. Automatically generated invoice/SIMI PDFs remain attached alongside user files.

## Implementation

- Quill supplies editing and HTML serialization. Symfony HTML Sanitizer handles allowed formatting and link schemes on the server, including legacy templates/history before browser display. No custom editor engine or additional application layer was introduced.
- Existing mail controllers and Laravel mailables handle multipart uploads and synchronous delivery. Messages contain HTML and plain text alternatives; repair estimates retain vehicle, line and total details.
- `EmailMessage` shares body normalization, file validation and Laravel attachment conversion across the three flows.
- The nullable JSON column `emails.uploaded_attachments` records filenames, sizes and SHA-256 hashes for correspondence history and duplicate request comparison. Historical rows remain readable. Uploaded file bytes are used from request temporary files during synchronous sending; this change does not create a file archive or download endpoint.
- Existing sender selection, permissions, dealer scope, central SMTP configuration and automatic PDF generation remain in place.

## Verification

- Regression selection: `EmailCompositionTest`, `VehicleSaleDocumentsTest`, `DealerEmailSenderTest`, `ClientsSalesWorkflowTest`: 33 passed / 338 assertions. A subsequent focused estimate check also covers literal ampersands in the plain text body.
- Tests inspect HTML/plain MIME bodies and decoded attachment contents, automatic PDF plus uploaded attachments, history, sanitization, empty rich content, disallowed files, count/combined-size limits and duplicate sends with changed attachments.
- TypeScript typecheck and Vite production build passed.
- Browser: rich editor visibility, bold formatting, link toolbar, multiple-file input and synthetic file selection/removal verified while preserving formatted content. No send action was performed. Native file upload automation could not access the workspace paths; backend multipart tests verify actual uploaded file handling.
- Vite was restarted after adding the editor dependency; its generated CSS caused temporary cold-start timeouts during browser verification.
- The migration was applied to the local MySQL database. Temporary browser authentication was invalidated afterwards.
- Test mail used fakes or Laravel's array transport; no real emails were sent.

Reference documentation: [Quill](https://quilljs.com/docs/quickstart), [Symfony HTML Sanitizer](https://symfony.com/doc/current/html_sanitizer.html).
