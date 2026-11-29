# Security Review

Read-only input-sanitization and security audit of the billing application.

## Findings

### Medium — Client controls the previous meter reading

- **Evidence:** `app/Http/Requests/StoreMeterReadingRequest.php:25-27` checks that `previous_reading` is numeric, nonnegative, and no greater than `current_reading`, but does not check it against the meter's actual prior reading. `resources/js/pages/meter-readings/create.tsx:117-124` exposes it as an editable field. `app/Http/Controllers/MeterReadingController.php:117-124` accepts the validated value and calculates consumption from it. `app/Services/BillingService.php:111-133` uses that consumption to calculate bill items.
- **Risk:** An authenticated staff user can submit a fabricated previous reading, changing consumption and the resulting bill.
- **Suggested fix:** Derive the previous reading on the server from the selected meter's reading history, or validate the submitted value against that history inside a transaction. Preserve the existing reading-date and billing safeguards.
- **Confidence:** 9/10.

## Controls checked

- Search SQL uses bound parameters; pagination is provided by Laravel, and the reviewed sort order is fixed rather than user-selected.
- Bill totals are calculated from server-side bill items. Payment amounts are derived from the bill balance and tendered amount on the server.
- Reviewed protected user-management, meter, reading, billing-period, and payment actions use the existing authentication/role middleware.
- Reviewed React output renders user text as escaped text. The `dangerouslySetInnerHTML` uses found are for paginator labels, not user-provided content.
