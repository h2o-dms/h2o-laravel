# Job card: first visit customer and vehicle

## Behaviour

- The registration lookup works without a stock vehicle ID. Motorcheck fills make, model, trim, VIN, engine, fuel, first registration and previous registration.
- The Motorcheck button is available once a registration is entered. Missing integration configuration is explained in the form. Asynchronous searches cannot overwrite a newer registration or reopen results after a lookup.
- Customer > Create customer opens an inline person/company form with address, consent and dealer custom fields. The existing contact validation, permissions and Xero save behaviour are reused. The response selects the new customer without navigating away from the job card.
- Link this vehicle to the customer is selected by default. Saving creates or updates the active contact vehicle association in the same transaction as the job card, including when the vehicle has no stock record.
- An existing association with another customer requires explicit reassignment. Foreign dealer associations cannot be changed. Repeated saves reuse the same association.

## Legacy reference

`site/themes/cinch.ie/job-cards/job-card.php` uses the link modal to select a customer and vehicle snapshot, setting `jobVehicle = 0` for a vehicle outside dealer stock. `plugins/dealer/ajax/links/save.php` saves the registration/contact association and replaces an existing association. The rebuild uses the existing `links` table and asks for reassignment confirmation.

## Local setup

The production import had disabled the Motorcheck integration locally. Only dealer 11 Motorcheck status was restored to active, after verifying the stored credentials are readable. The previous status is saved privately at `storage/app/job-card-customer-20261012/motorcheck-status-before.json`. No credentials are included in this document or committed. Other integration statuses were left as configured.

## Verification

- ContactManagementTest, JobCardWorkflowTest and MotorcheckVehicleLookupTest: 32 tests, 402 assertions, SQLite in memory.
- Native MySQL diagnostic: authenticated lookup with simulated Motorcheck response, job card and customer/vehicle association saved inside a rolled back transaction.
- TypeScript check and production build.
- No live Motorcheck API lookup was issued during verification.
