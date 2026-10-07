# DocuSign signatures

## Implemented

- Dealer OAuth connection and local disconnect; encrypted access/refresh tokens and session state bound to dealer and expiry.
- SIMI customer signatures on pages 1, 2, 4 and 5 at the legacy coordinates.
- Issued service invoices reuse their snapshot/PDF and receive a separate acknowledgement page for signing.
- Dealer-scoped signature history, manual status refresh, completed PDF download and transaction-ID reconciliation after an uncertain send.
- Repeated requests for the same document/account/signer reuse the existing envelope; an interrupted send is never blindly duplicated.

## Activation

No external signature requests were made during verification. Tests use HTTP fakes and an in-memory SQLite database.

DocuSign requires an application client ID and secret, environment (demo or production), an allowed OAuth callback `/app/integrations/docusign/callback`, and consent from each dealer account. Production credentials require the vendor's production approval. Previous legacy OAuth credentials are not imported; each dealer connects explicitly.

Ambiguous sends are reconciled by their envelope transaction ID from the history page. A definite rejected request can be retried; a duplicate transaction response requires reconciliation.

## Vendor references

- [DocuSign confidential authorization code grant](https://developers.docusign.com/platform/auth/confidential-authcode-get-token/)
- [DocuSign envelopes API](https://developers.docusign.com/docs/esign-rest-api/reference/envelopes/envelopes/create/)
