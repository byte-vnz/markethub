# Stall category hierarchy and direct billing rollout

## Behavior and data model

`business_categories` remains the owner of `business_category_rental_rates`, including the existing minimum, maximum, approvals, references and effective dates. Its nullable `stall_rental_rate_id` designates one of its own rate rows. A sole row can be inherited without a designation. `stall_categories.business_category_id` links one or more child categories to that parent. Existing `stalls.stall_category_id` references the child. The hierarchy migration also adds description, active status and audit actor references to stall categories. Legacy categories retain their original identifiers and names, with their parent unset until reviewed.

New occupancy uses the stall classification. The Inner base rate is the parent minimum and the Outer rate is the maximum. MarketHub multiplies by verified floor area and rounds the daily total half-up to centavos. It freezes a new assessment for the agreement. Subsequent changes in category, rate, area and location affect new direct bills without changing saved assessments, agreements, bills or original leases. A reviewed tenant business correction on a stall-based initial assessment preserves the rental amounts. The prior reviewed correction rules continue to apply to legacy assessments.

Direct Create Billing requires both `billing.generate` and `billing.post`. Either role grant can be configured as before. A direct bill may cover past, current or future dates within the recorded assignment. The selected dates are inclusive. Advance Rental starts in the future. An approved assignment-specific override supplies its recorded approved daily amount only for days it covers. The bill lists each segment and the final adjustment, when entered. Direct rental excludes CUSA. Legacy monthly and fixed-day CUSA and approval rules continue to apply to legacy billing.

The existing `rental_bills` row carries the final amount, assignment, tenant, stall, actor, posting time, coverage dates and due date. The new one-to-one `rental_bill_details` row stores particulars, computed amount, days, amount override flag, remarks, submission key and a frozen snapshot of the rates, area, location, category names and IDs, and override segments. A direct bill uses an internal period key to preserve the legacy assignment/period unique index. The date filters and exports use recorded coverage. The due date is Period To, or the save date for a deposit without a period.

A security deposit is a separate obligation listed under **Rental Billing → Particulars → Security Deposit**. Its manually entered amount has no computed suggestion. Advance and deposit payments remain independent, with no allocation rule to these obligations. Existing explicit regular rent allocations are preserved. Posted independent rent in the same period triggers a warning. Identical rental periods and overlaps involving Advance Rental are blocked. A partial overlap between two regular rental bills displays an advisory. The legacy draft and posting paths check direct-bill coverage to protect scheduled or manual legacy billing.

## Release files

| Area | New files | Updated files |
| --- | --- | --- |
| Schema and reconciliation | `database/migrations/2026_12_24_000001_add_stall_category_hierarchy.php`, `database/migrations/2026_12_24_000002_create_rental_bill_details.php`, `app/Console/Commands/MapStallCategories.php`, `docs/operations/sql/stall-billing-snapshot.sql` | `app/Console/Commands/ReconcileSections.php`, `database/seeders/DemoSeeder.php` |
| Models and validation | `app/Models/RentalBillDetail.php`, `app/Http/Requests/DirectBillingRequest.php` | `app/Models/{BusinessCategory,RentalBill,StallCategory}.php`, `app/Http/Requests/{BusinessCategoryRequest,RecordRequest}.php`, `app/Support/Resources.php` |
| Application | `app/Services/DirectBillingService.php` | `routes/web.php`, `app/Http/Controllers/{Assignment,Billing,BusinessCategory,Payment,Record,Tenant}Controller.php`, `app/Services/{AssignmentService,Audit,BillingService,BusinessCategoryService,InitialAssignmentCorrectionService,Ledger,PaymentService,RentalCalculationService,RentalOverrideService,Reports,TenantDataService}.php` |
| UI | `resources/views/billing/{direct-create,direct-summary}.blade.php`, `resources/js/{direct-billing,stall-rental-preview}.js` and matching `public/assets` | Assignment, billing, business category, record, stall and tenant registration Blade views. `resources/js/{stall-assignment,tenant-registration}.js`, matching `public/assets` and `scripts/build-assets.js`. |
| Tests | `tests/Feature/DirectBillingTest.php` | `tests/Feature/{FixedDayBillingTest,FixedDayBillingWorkflowTest,LeaseContractWorkflowTest,RentalAssessmentTest,RentalOverrideTest,TenantAccountLifecycleTest,UnifiedTenantRegistrationTest}.php` and `tests/Fixtures/ApprovedRentalConfiguration.php` |
| Documentation | This runbook, the [implementation plan](../superpowers/plans/2026-12-24-stall-categories-direct-billing.md), Help figures 86–87 and browser verification evidence | `AGENTS.md`, `docs/MASTER_SPEC.md`, the four `docs/codex` handoff files, Help configuration, `scripts/build-user-manual.py`, manual and quick guide sources, screenshots 05, 27, 36 and 82, workflow diagrams, coverage, exports and generated QA pages. |

## Preparation and backup

1. Obtain authorization for the staging rehearsal and separate written authorization for production changes. Verify the deployed application root, PHP executable, MySQL server and database name. Check the migration status through the approved maintenance procedure. Confirm the independent-payment schema and existing assignment and lease migrations. Confirm InnoDB and available disk space in both the backup and restore environments.
2. Pause operator financial writes, scheduled jobs and application workers during the backup and migration window. Capture [the read-only count and total snapshot](sql/stall-billing-snapshot.sql). Preserve the application version, `.env`, `APP_KEY`, private storage, issued files and Apache public-only mapping. Protect the backup and configuration with the LGU’s approved access and retention controls.
3. Use the installed `mysqldump` with an approved protected option file or interactive password prompt. Capture exit status and a file hash. Restore into a new, empty, access-restricted MySQL schema on a staging server. Check the restored schema and compare the count and total snapshot. Verify representative bill, allocation, assessment and lease records, including identifiers and financial fields. Treat a restore and comparison as the backup acceptance test. [MySQL backup utility](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html)

Example command for an approved maintenance workstation after substituting verified paths and database name. Keep the option file and output outside `public/`.

```powershell
& 'D:/mysql/bin/mysqldump.exe' --defaults-extra-file=D:/Secure/markethub-backup.cnf --single-transaction --skip-add-drop-table --no-tablespaces --result-file=D:/MarketHubBackup/markethub-before-stall-billing.sql APPROVED_SCHEMA
if ($LASTEXITCODE -ne 0) { throw 'Database backup failed' }
Get-FileHash D:/MarketHubBackup/markethub-before-stall-billing.sql
```

## Migration and reviewed category mapping

1. Deploy the reviewed release in maintenance mode, including compiled assets and matching Help exports. Run only the forward migrations after checking the expected pending list. The new migrations are `2026_12_24_000001_add_stall_category_hierarchy` and `2026_12_24_000002_create_rental_bill_details`.
2. Check the parent and bill-detail foreign keys, the unique submission index and migration status. MySQL commits individual DDL statements. If the deployment stops partway, keep the application in maintenance mode, inspect the actual columns, indexes and constraints, then resume the reviewed forward migration. [MySQL implicit commits](https://dev.mysql.com/doc/refman/8.4/en/implicit-commit.html)
3. Compare financial reports and [the count and total snapshot](sql/stall-billing-snapshot.sql) while writes are paused. The new schema and category mapping should leave existing financial amounts and linked rows identical. Compare ordered, restricted baseline exports of immutable financial rows for a per-record check.
4. Use `php artisan stalls:map-categories` for a read-only list of incomplete classifications. Verify the actual stall inventory and rental category with the authorized records custodian. Create any missing child category explicitly in Stall Categories. Designate an existing rate from the parent in Business Categories when it has multiple rate rows. Keep uncertain stalls unmapped until reviewed.
5. Write a JSON mapping of confirmed IDs only. Each row states the expected current value. Use `null` for a previously unset value. The preview shows the IDs it would modify. Save and review that preview before applying in a separate authorized action. The command applies the whole reviewed set in one transaction, includes before/after IDs and actor in the audit, and safely reports already-applied matches on rerun.

```json
{
  "parents": [{"stall_category_id": 101, "expected_business_category_id": null, "business_category_id": 201}],
  "stalls": [{"stall_id": 301, "expected_stall_category_id": null, "stall_category_id": 101}]
}
```

IDs above are fictional. On the approved application target, after verifying the connection:

```powershell
php artisan stalls:map-categories --mapping=D:/Secure/stall-map.json
php artisan stalls:map-categories --mapping=D:/Secure/stall-map.json --apply --actor=APPROVED_USER_ID --reason="Verified stall inventory mapping"
php artisan stalls:map-categories
```

6. Recheck the same financial snapshot after applying the mappings. Review missing parents, missing stall tags, inactive records and parents with multiple undesignated rates. Incomplete rent classifications block new rental assessments and direct rental bills and remain accessible for review. Rebuild production configuration and Blade caches using the established deployment procedure before resuming access.

From the approved production application root, verify the correct PHP executable first. Run the migration command only after confirming the pending list against the reviewed release. Use the existing `/billing/legacy/create` route for authorized maintenance of legacy monthly or fixed-day draft generation.

```powershell
php artisan migrate:status
php artisan migrate --force
if ($LASTEXITCODE -ne 0) { throw 'Forward migration failed' }
php artisan config:cache
if ($LASTEXITCODE -ne 0) { throw 'Configuration cache failed' }
php artisan view:cache
if ($LASTEXITCODE -ne 0) { throw 'Blade cache failed' }
```

## Post-deployment verification

- Check the approved PHP and MySQL versions, migration status, FKs, private lease storage and authenticated Help downloads.
- Confirm an authorized user sees Create Billing. Check a user missing either create permission receives a denial and retains authorized historical access.
- On staging, select two stalls assigned to the same tenant and verify independent Inner and Outer rents. Save a past regular bill, future advance bill and a deposit without dates. Verify the calculation snapshot, manual final amount, due date, posting actor and exact repeat behavior.
- On staging, confirm a regular partial overlap produces a warning and advance overlap is rejected in both direct and legacy workflows. Verify a period spanning an approved override shows distinct base and override lines.
- Verify payments, including existing unallocated collections, are unchanged. Confirm deposit bills stay outside rental receivables and rental dashboard totals and can be found through the Billing particulars filter. Review old bills, payment allocations, map detail, assignment history and saved lease files.
- Compare financial counts, sums and selected original records before releasing the maintenance window. Validate any subsequent production smoke checks with existing records and read-only views.

## Recovery

Keep the verified backup and restored staging copy. Before any direct bill is saved, the previous application can be redeployed with its matching assets while retaining the additive schema and approved mappings. Once direct bills exist, keep readers that understand coverage and deposit particulars in service. The earlier release treats every posted bill as rent and could offer a deposit or advance bill for allocation. Pause affected operations and use a forward fix, or recover to an approved point with the operator reconciling all transactions after that point. Preserve the current schema and files before any recovery. Restore to a new schema and verify counts, totals, foreign keys, application behavior and private files before switching the application to that schema. The rollout includes no destructive schema rollback. [Project backup and recovery](BACKUP_RECOVERY.md)

## Development verification

On disposable MySQL 8.4.7, a fictional copy went through backup, restoration into an empty schema, both forward migrations, a forward retry, mapping preview and explicit mapping. Before and after each step it retained one posted bill of PHP 8,364.00, two posted payments totaling PHP 350.50 including one independent advance payment, and the original PHP 100.00 allocation. The posted balance stayed PHP 8,264.00. Ordered financial row hashes matched the baseline. Two parallel submissions on PHP 7.4.30 both returned the same posted bill and preserved the existing payment allocation. This fixture used synthetic records. Reconcile an authorized production copy before migration and repeat the comparisons on the approved rollout target.

Chrome covered two independent stall rental previews, the manual amount and reset, a direct save at 390 CSS pixels and a deposit without dates. The fixture captured six screens and recorded zero console or HTTP 5xx errors. [Browser evidence](../user-manual/verification/stall-category-direct-billing-browser.json)

The full PHP 8.2.12 SQLite suite passed 352 tests and 3,147 assertions. The focused PHP 7.4.30 SQLite run passed 13 tests and 299 assertions. The broader PHP 7.4.30 SQLite run found 18 failures and three errors. Repeating all 21 cases on the pre-change revision `0eac2c6` reproduced the same failing cases, including differences in SQLite scalar types and an unsupported historical SQLite rollback syntax. The forward migration and bill replay also ran on PHP 7.4.30 against MySQL 8.4.7. The authenticated Help check passed 33 assertions for the real exports and new figures.
