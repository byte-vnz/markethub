# Independent stall assignment rollout

Staff previously saved one stall at a time from Stall Assignments. They can now select up to 50 stalls for one existing business and review each initial rent before saving. Either all assignments, their assessments and agreements, and the occupancy updates are committed, or the whole batch is rolled back. A supplied agreement reference is accepted for a single stall. Batch saves generate a separate reference for each stall.

The batch uses the existing authorization and single-stall rules. It locks the tenant and then the selected stalls in ID order before saving. The existing unique `active_stall_id` key and overlap checks protect each stall. Neither tenant ID nor business ID is unique on the assignment table. Existing agreements and bills point to the assignment, and payment allocations point to bills. No migration, seed, backfill, data rewrite, or SQL deployment script is needed for this release.

Inner uses the minimum tagged rate and Outer uses the maximum. Each assignment freezes its own area and financial basis. Existing effective monthly policy and fixed-day fallback rules still apply. Open **Assigned Stalls → Manage rental rate** to request a permitted prospective monthly override for the chosen assignment. This retains the existing requester and approver controls.

Use **Assigned Stalls** for scoped billing and payment history, lease generation, and ending a specific assignment. Payment entry can filter by assignment and checks that its selected bills belong to that assignment. Authorized staff can still explicitly allocate a receipt to multiple bills. The allocation is the source of the stall amount in payment history and collection reports. Tenant balances sum posted bills with adjustments less effective payments. Rental totals distinguish monthly amounts, legacy terms and fixed-day intervals. The v04 lease working copy uses the selected assignment through the existing DOCX and PDF routes.

Application changes are in the assignment, tenant, record, billing, payment and report controllers, the assignment and payment requests and services, Ledger and Reports, and the corresponding views and locally compiled assets. The focused workflow fixture is in `tests/Feature/FixedDayBillingWorkflowTest.php`. See the [implementation plan](../superpowers/plans/2026-12-10-independent-stall-assignments.md) and [manual verification](../user-manual/VERIFICATION.md).

| Area | Changed files |
| --- | --- |
| Availability and batch saves | `Stall.php`, `AssignmentRequest.php`, `AssignmentController.php`, `AssignmentService.php`, `assignments/form.blade.php`, `resources/js/stall-assignment.js` |
| Stall and tenant detail | `RecordController.php`, `TenantController.php`, `stalls/assignment-summary.blade.php`, `tenants/show.blade.php` |
| Bills and payments | `BillingController.php`, `PaymentController.php`, `PaymentRequest.php`, `PaymentService.php`, billing index and payment entry/history views |
| Dashboard and reports | `Ledger.php`, `Reports.php`, `ReportController.php`, dashboard and report catalog views |
| Release files | Compiled CSS and assignment JavaScript, Help configuration, manual sources and exports, Figures 82–83 and workflow images 04 and 06 |
| Regression tests | `FixedDayBillingWorkflowTest.php`, `RentalOverrideTest.php`, `UnifiedIntegrationTest.php` |

## Authorized rollout and rollback

1. On authorized staging, verify the existing fixed-day and tenant account migrations with `php artisan migrate:status`. Confirm a restorable database backup and retain the current source release, compiled assets, Help exports, private lease source, and generated files.
2. Publish the reviewed PHP, Blade, built assets and Help exports together through the existing deployment procedure. From the release directory, run `php artisan view:clear` and `php artisan view:cache` as the deployment account. If configuration is cached, rebuild it with `php artisan config:cache` so Help can load the new screenshot entries. Existing route and permission names are reused. Build the assets on the authoring workstation with `npm run build`.
3. Check native target PHP compatibility. With fictional staging data, select two vacant Inner and Outer stalls for one existing tenant and business. Confirm independent previews, a successful batch, and rollback of every selection if one stall becomes occupied before submission. Submit competing requests from two sessions for the same vacant stall and verify only one committed occupancy.
4. Post separate draft bills, retry generation for the same period, post a partial payment to the first bill, and compare the second balance and tenant total. Review both collection reports and generate a separate v04 lease for each eligible assignment. End one assignment and verify history and remaining occupancy.
5. If rollback is needed, redeploy the previous source, assets and Help exports together and rebuild the Blade cache. New assignments and payments use the existing schema. Keep all committed records and use authorized corrections if required.

## Rehearsal result

The complete disposable SQLite suite passed 340 tests and 2,826 assertions before the final review fixes. After review, the affected workflow, override, report and receivables checks passed 18 tests and 347 assertions. They verify the preserved override permission boundary, selected-stall balances and histories, all-tenant sums from one ledger read, and split receipts showing the allocated amount in stall history and the full amount on the receipt.

The earlier disposable MySQL 8.4.7 rehearsal passed 47 assertions. In the separate same-stall race, one two-stall batch committed, one returned an occupancy conflict, and only the winning assignments remained.

### Native Windows PHP 7.4.30 rehearsal — 2026-12-10

The fictional workflow passed one integrated Laravel HTTP test with 113 assertions on the official Windows x64 PHP 7.4.30 CLI build and loopback-only MySQL 8.4.7. Native lint passed for 160 PHP files. The staging harness checked the database name, port and data directory before running migrations. It used an empty, dedicated schema and a separate private storage directory.

- A batch with one occupied stall rolled back the earlier vacant selection, its agreement and its rental assessment. The successful batch retained one tenant and one business.
- The two stalls generated separate seven-day bills for PHP 166.25 and PHP 525.00. Repeating the billing request yielded two bills in total. A PHP 50.00 payment to the first reduced its balance to PHP 116.25 and left the second at PHP 525.00. The test also rejected a cross-stall allocation from a scoped payment form and checked an explicitly split receipt.
- The existing v04 generator produced two distinct unissued DOCX files and two inline PDFs. Each had its own fictional stall code and recorded rent. Both PDFs were nine pages at 612 × 936 points. Selecting only the multi-stall tenant identified no default stall. The original template hash was unchanged and no formal lease record was issued.

The test cleanup left zero tenants, assignments, bills, payments and formal leases in the dedicated schema. The disposable MySQL server was shut down. The local test log, fixture and document hashes are in `.qa/native74-staging/`. This exercised Laravel and LibreOffice from CLI on Windows. The target Apache service account and production deployment were outside the rehearsal.
