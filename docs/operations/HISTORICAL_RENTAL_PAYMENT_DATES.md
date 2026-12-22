# Historical rental payment dates

## Root cause and fix

`PaymentService::createDraft` enforced the registered stall assignment's start and end dates against the entered payment coverage. That constraint blocked historical records before draft review. The Form Request already validates date format and order, and the posting service uses the same authorization and bill allocation controls.

The form shows amber advisories when coverage falls outside the registered assignment or the actual payment date precedes the assignment start. Saving returns any assignment-date, missing-bill and overlapping-coverage notices through the existing feedback area. Both save actions remain available. Draft review and authorized posting follow the established workflow.

The existing actual-payment-date backdating permission continues to apply. The entry date, coverage dates and historical assignment ID are retained as submitted. Zero or invalid amounts, invalid ranges, invalid types or references, future actual payment dates, and tenant/assignment mismatches remain blocked. Independent records create no bills or allocations. Posted balances change only through eligible explicit allocations.

## Deployment and rollback

This hotfix uses the existing Independent Rental Payments schema. Confirm the prior release is installed on the approved staging target. The hotfix includes no migration, seed, backfill, dependency change or financial data correction.

1. Rehearse the historical save and post flow in staging with a fictional payment and no bill. Confirm the exact dates on the posted record and compare the assignment dates, bill count and balances before and after.
2. Preserve a backed-up copy of the deployed application and configuration under the normal maintenance procedure. Verify the deployed app and PHP paths. The paths below are from the earlier MarketHub Windows deployment.
3. Deploy the reviewed patch, compiled `public/assets/app.js` and `public/assets/app.css`, and the Help v1.18 sources and exports together. Preserve `.env`, `APP_KEY`, private storage and the public-only Apache mapping.
4. Rebuild the Laravel configuration and Blade caches and check the exit codes. Refresh a staff browser to load the rebuilt assets. Verify the informational notice and authenticated Help in the approved environment. Use staging for any test payment or posting. [Laravel 8 deployment cache commands](https://laravel.com/docs/8.x/deployment#optimization)
5. If recovery is needed, redeploy the previous application and matching assets and Help exports, then rebuild the caches. Use the existing database and retain every payment recorded after release. The previous version will enforce its original draft-entry validation.

Run manually from the approved application root after deploying the reviewed files.

```powershell
Set-Location 'D:\xampp\htdocs\markethub'
$php = 'D:\xampp\php\php.exe'
& $php artisan config:cache
if ($LASTEXITCODE -ne 0) { throw 'Configuration cache failed' }
& $php artisan view:cache
if ($LASTEXITCODE -ne 0) { throw 'Blade cache failed' }
```

## File summary

- `PaymentService.php` removes the blocking assignment-coverage comparison.
- `PaymentController.php` reports coverage outside the assignment, payment dates before the assignment, and missing bills as advisories. It continues to warn about overlaps.
- `resources/lang/en/payments.php`, the payment Blade views, and the source and compiled CSS/JS provide the amber messages.
- `IndependentRentalPaymentTest.php` covers eight save-and-post scenarios and validation and authorization failures.
- Chapter 8, the quick reference, the payment workflow, figure 85, coverage, Help configuration, export files and the project handoff document the updated behavior.


## Verification results

- Isolated SQLite on PHP 8.2.12 passed 345 tests and 3,027 assertions. The targeted native PHP 7.4.30 run passed 20 tests and 487 assertions.
- The historical scenario used a December 21, 2026 assignment and recorded PHP 1,778.73 paid December 22 for November 1–30. The saved and posted record retained all dates and the selected assignment. The tests also covered partial overlap with the assignment, coverage after an assignment ended, a payment date before assignment, current and future coverage, no bill, overlapping payments, and a deposit with no period. Invalid values, authorization failures and tenant/assignment mismatches still failed.
- Chrome verified the warning, both available save buttons and the existing posting action. The available Help assets passed a separate authenticated download and screenshot test with 26 assertions. Release artifacts include the updated manual, quick guide, screenshot, workflow and structurally verified DOCX.
- Production database, configuration and payment records were outside this development run. Perform the approved staging check and production read-only smoke check before release. Microsoft Word rendering remains pending.
