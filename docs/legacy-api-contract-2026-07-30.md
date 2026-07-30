# Legacy Website API Contract - 2026-07-30

Status: active legacy integration reference; Laravel replacement deferred
until the rebuild is approximately 90% complete.

This document records the observed contract of the legacy `/api` endpoint and
the compatibility requirements for the Laravel rebuild.

The consumer is an external company that retrieves dealer data, primarily
advertised stock vehicles, for a public website.

No real credential, personal record, production IP address, or production
payload is reproduced here.

## 1. Source evidence

Primary legacy files:

- `plugins/dealer/sections/api.php`
- `plugins/dealer/classes/api.class.php`
- `site/themes/cinch.ie/integrations.php`

The published request parser currently enables only `get` operations. An
`update` branch and `updateVehicles` implementation exist in source, but the
request parser branch is commented out and is not part of the observed
published contract.

## 2. Transport and request envelope

Observed transport:

- method: `POST`
- path: `/api`
- request content: JSON
- response content: JSON
- tenant identification: dealer resolved from the API credential
- network restriction: source IP must be in the dealer allowlist

Sanitized representative request:

```json
{
  "credentials": {
    "secret": "<dealer-api-secret>"
  },
  "get": {
    "Vehicles": {
      "filter": {
        "advertise": "yes",
        "status": "stock"
      }
    }
  }
}
```

The real credential supplied during planning is intentionally excluded.
Rotation will be coordinated with the external company during the late
transition phase.

The API supports multiple resources in the same `get` object.

## 3. Authentication behavior

The legacy endpoint:

1. reads `credentials.secret` from the JSON body
2. searches `sys_dealer_integrations` for an exact plaintext secret
3. obtains the dealer from that integration row
4. reads the dealer's JSON IP allowlist
5. compares the direct `REMOTE_ADDR` value to every allowed IP
6. rejects the request when either check fails

The replacement should use an opaque credential shown only at creation and
store only a digest where possible. The credential remains dealer-scoped.
Source IP allowlisting remains defense in depth.

This API is machine-to-machine authentication. It does not share the dealer
browser login and does not require Sanctum for the Inertia web application.

## 4. Response envelope

Successful responses use this logical envelope:

```json
{
  "Status": 200,
  "Response": {
    "Get": {
      "Vehicles": []
    }
  }
}
```

Errors use:

```json
{
  "Status": 403,
  "Response": {
    "Error": "Error description",
    "Code": "1001",
    "Data": []
  }
}
```

The legacy `Status` field is the application-level status. The source does
not consistently set the matching HTTP response status. The compatibility
layer should preserve the JSON envelope during the overlap period while also
returning correct HTTP statuses if the consumer confirms it can accept them.

## 5. Published resources

| Resource key | Dealer-scoped | Filters | Maximum rows |
|---|---:|---|---:|
| `Contacts` | yes | `name`, `email`, `county`, `id` | 300 |
| `Customers` | yes | `name`, `email`, `county`, `id` | 300 |
| `Vat` | yes | `id` | 100 |
| `Stocklists` | yes | `id` | 12 |
| `Suppliers` | yes | `name`, `email`, `id` | 300 |
| `Models` | global | `make`, `model` | 1,000 |
| `Vehicles` | yes | see below | 300 |

Resource and field casing are part of the compatibility contract until the
external consumer migrates to a versioned replacement.

## 6. Vehicle request behavior

### 6.1 Recognized filters

The legacy source explicitly recognizes:

- `stock_number`
- `id`
- `make`
- `model`
- `registration`
- `chassis`
- `from_date`
- `to_date`
- `status`

The comparisons for stock number, ID, make, model, registration, chassis, and
status are exact.

### 6.2 Advertise behavior

The external consumer sends:

```json
{
  "advertise": "yes"
}
```

The legacy filter loop does not parse that key. Instead, after loading vehicle
extras, the endpoint always removes a vehicle when:

- the advertise property is missing, or
- its value is exactly `no`

The practical output is therefore advertised vehicles only, even though the
request filter itself is ignored.

The Laravel compatibility endpoint should explicitly accept
`advertise = yes` and preserve the current advertised-only behavior. It must
not permit an accidental public website request to retrieve non-advertised
stock.

### 6.3 Date-filter defect

`from_date` and `to_date` construct a date but compare it to
`vehicleMakeName`. These filters are defective and have no valid date
semantics.

The replacement should not reproduce this bug. Before enabling date filters,
confirm whether they mean:

- acquisition/date bought
- date added
- date updated
- another publish date

### 6.4 Base vehicle population

Before request filters are applied, the source loads dealer vehicles whose
legacy status is one of:

- `stock`
- `booked`
- `sold`
- `awaiting approval`

The requested `status` then narrows that set.

At most 300 matching advertised vehicles are returned.

The compatibility layer must map legacy `booked` to the rebuilt
`awaiting_invoice` state internally while accepting any still-used legacy
filter value during the transition.

## 7. Vehicle response fields

The observed vehicle object contains:

- `id`
- `stock_number`
- `model_id`
- `registration`
- `fuel`
- `chassis`
- `derivative`
- `engine_size`
- `vat_type`
- `colour`
- `body_type`
- `key_location`
- `stock_list_id`
- `date_bought`
- `date_of_first_reg`
- `year`
- `purchase_price`
- `sticker_price`
- `imported`
- `supplier_id`
- `ready_for_sale`
- `reg_book`
- `original_registration`
- `import_currency`
- `import_price`
- `provision`
- `stocking_balance`
- `custom_fields`
- `vat_type_title`
- `stock_list`
- `supplier_name`
- `make`
- `model`
- `mileage`
- `mileage_unit`
- `vehicle_description`
- `features`
- `price_inc_vat`
- `no_owners`
- `no_doors`
- `bhp`
- `mpg`
- `no_seats`
- `road_tax`
- `transmission`
- `tax_class`

The source contains commented response fields for image URL, status, retail
price, service status, finance owed, note, and advertise. They are not part
of the currently emitted response.

The emitted object currently includes internal fields that may not be needed
for a public website feed, including:

- purchase price
- supplier ID and name
- provision
- stocking balance
- key location
- registration-book state
- all custom fields

For sold or qualifying booked/awaiting-approval records, the response may
also contain:

```text
sale.customer_id
sale.customer_name
sale.customer_email
sale.date
sale.recorded
sale.salesman_id
sale.salesman_name
sale.invoice_price
sale.vat
sale.margin
sale.net_profit
sale.vat_type
sale.vat_type_title
sale.vrt
sale.trade_in.trade_id
sale.xero
sale.custom_fields
```

The legacy sale profit fields are known to be unreliable. If the compatibility
consumer uses them, the rebuilt endpoint should return values from the
canonical profitability service, preserving field names while correcting
the calculation.

The nested sale object can also expose customer identity and internal
financial data. The replacement must not blindly reproduce these fields for a
website-feed credential. Confirm the fields actually consumed, then define an
explicit allowlist and an agreed compatibility transition.

## 8. Other resource response fields

### Contacts

- `id`
- `first_name`
- `last_name`
- `email`
- `phone`
- `address`
- `county`
- `type`
- `status`

### Customers

- `id`
- `firstname`
- `lastname`
- `email`
- `phone`
- `address`
- `county`

### Suppliers

- `id`
- `firstname`
- `lastname`
- `email`
- `phone`
- `address`

### VAT

- `id`
- `title`
- `rate`
- `type`
- `scheme`

### Stock lists

- `id`
- `title`

### Models

- `id`
- `model`
- `make`

The inconsistent `first_name` versus `firstname` naming is legacy contract
behavior and cannot be normalized in the compatibility version without
consumer coordination.

## 9. Logging and security findings

The legacy API currently writes:

- dealer ID
- source IP
- complete request JSON
- first 200 response characters
- logical status

The complete request JSON includes `credentials.secret`. This is a security
defect.

The broad vehicle response is also a data-minimization risk. A website client
should not automatically receive purchasing, supplier, stocking, customer, or
profit data merely because the legacy endpoint returned it.

Actions for the late API transition phase:

1. coordinate and rotate the API secret without interrupting the website
2. mask or remove `credentials.secret` before writing `logRequest`
3. restrict access to API log rows
4. avoid copying raw personal payloads into planning fixtures

The legacy endpoint deletes API log rows older than one month. Sanitized
contract examples and aggregate usage evidence must be collected from fresh
logs when the API transition phase begins.

The Laravel endpoint should log:

- credential/client ID, not the secret
- dealer ID
- source IP
- operation names
- normalized filter keys
- status
- duration
- result counts
- request/correlation ID

It should not log the credential or complete personal response payload.

## 10. Laravel compatibility design

Recommended route:

```php
Route::post('/api', LegacyWebsiteFeedController::class)
    ->middleware([
        VerifyDealerApiCredential::class,
        EnforceClientIpAllowlist::class,
        'throttle:website-feed',
    ])
    ->name('legacy-api.website-feed');
```

Implementation components:

- `DealerApiClient`
- credential digest and rotation support
- resource, operation, filter, and response-field scopes per API client
- IP allowlist
- request validator for the legacy envelope
- one query service per published resource
- a dedicated website vehicle transformer with an approved public field
  allowlist
- compatibility transformers preserving only the field names still required
  by the consumer
- audit/metrics middleware
- contract fixtures and tests

The `/api` route can remain as a compatibility alias. A future clean API
should use `/api/v1/...` resources and modern pagination rather than extending
the legacy envelope indefinitely.

## 11. Contract tests

Minimum automated coverage:

- valid secret and allowed IP
- invalid secret
- valid secret from disallowed IP
- dealer isolation
- advertised stock request
- non-advertised vehicle exclusion
- exact stock status filtering
- each recognized vehicle filter
- 300-row vehicle cap
- stable legacy response casing
- empty result
- invalid resource
- corrected profitability mapping
- no credential in logs
- credential rotation overlap

Use sanitized fixtures only.

## 12. Remaining external-consumer discovery

Before the replacement contract is frozen, collect:

1. external company/system name and technical contact
2. production source IPs
3. polling frequency and normal request volume
4. every resource key currently requested
5. every filter key and representative value
6. exact response fields consumed by the website
7. the source of website vehicle images, because `image_url` is not emitted
8. expected behavior when more than 300 vehicles match
9. timeout, retry, and error-handling expectations
10. whether date filters are used and their intended date
11. a test/staging endpoint and acceptance contact
12. an agreed credential-rotation and cutover window

This evidence should be captured before implementation, not inferred from the
legacy source alone.
