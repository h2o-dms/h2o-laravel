# Trade-in optional vehicle references

Saving a vehicle sale with a trade-in and no category failed because `SaveTradeInVehicle` wrote NULL into the imported, non-nullable `vehicles.category_id`. The same write path also allowed NULL for the non-nullable `model_id`.

The action now writes zero for either unassigned reference, matching the existing current-stock save behavior and the legacy representation. Selected IDs are preserved. Form data already converts zero back to an empty selection. No schema migration or frontend change is needed.

Verification:

- 19 vehicle sale workflow tests / 272 assertions passed, including draft trade-in creation, promotion into stock on sale completion, removal, financial snapshots and credit notes.
- Added a regression using non-nullable model/category columns: create with empty optional fields, reopen the form, select IDs, clear them again and retain the original trade-in association.
- Native MySQL validation used the reported vehicle sale 42651 and request structure with diagnostic registration/chassis. The fully validated create returned HTTP 302; sale, trade-in and optional vehicle details persisted correctly. Updating selected references and clearing them both succeeded without duplicating the trade-in.
- All diagnostic changes were rolled back. Mail and queues were faked and external HTTP requests blocked.
- PHP formatting and Git whitespace checks passed.
