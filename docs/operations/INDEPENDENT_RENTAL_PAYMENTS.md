# Independent rental payments

For the 22 December historical dates fix on an existing installation, use the [application-only hotfix procedure](HISTORICAL_RENTAL_PAYMENT_DATES.md). The migration instructions below apply to the initial independent-payment release.

## Assessment and implementation plan

Laravel 8.83 with PHP 7.4.30 as the Composer platform. Discover the actual PHP and database server versions on the approved staging and production hosts before rollout. Source migrations define InnoDB payments with a DECIMAL(14,2) amount, unique transaction reference and UUID, a unique nullable active receipt reservation, a nonunique receipt search index, and foreign keys for tenant, actor and correction lineage. There is no billing_statement_id in this checkout. The allocation table links payments and rental bills and has a unique payment/bill pair. Bills link to a historical assignment. No live schema or data was accessed.

1. Add one detail row per new typed payment, with nullable dates, a historical assignment foreign key and a receipt-root foreign key. Keep payments, original indexes and allocations intact. Leave legacy records unclassified and unmodified.
2. Record independent payments as drafts through the existing permissions and controls. Keep explicit allocations for regular rent. Posting without allocations does not change bill balances. Keep deposit records outside rental collections. Continue reading legacy allocations.
3. Group only when staff explicitly continue the same receipt. Keep the number as entered and use the root payment's ID to distinguish independent receipts with matching numbers. Preserve correction lineage and use the existing unique submission key.
4. Update payment entry, history and collection reporting, test against a disposable migrated schema, and provide record-level SQL comparison and operator rollout/recovery instructions.


## Operator deployment and recovery

The source migration is [2026_12_21_000001_create_payment_details.php](../../database/migrations/2026_12_21_000001_create_payment_details.php). It creates one InnoDB table with three restrictive foreign keys to existing rows, a primary key on `payment_id`, a receipt-root index, a payment-type index and an assignment/coverage index. It writes no historical rows and runs no backfill. Typed records leave the legacy unique `active_receipt_reference` reservation null. The existing search index on `payments.receipt_reference` and all existing constraints remain available. A receipt group is explicitly continued from a saved line, with both the exact original reference and actual transaction date validated at save.

### Deployment checklist

1. Confirm the deployed paths, vhost, PHP and database versions, login paths, schema, InnoDB engines, free space, backups and approved maintenance window. Prior server configuration recorded `D:\xampp\htdocs\markethub\public` as the Apache document root and `D:\xampp\php\php.exe` as the target PHP binary. Confirm both on the host before executing. The MySQL executable path, server version and active schema must be confirmed locally on the target server. Do not expose the unsupported stack to the public internet.
2. Rehearse with a protected, authorized production-like copy on an isolated host with no live credentials. Record any licensing restrictions, scrub identifiers if required, and compare the original and restored copy. Rehearse real table sizes, FK metadata locks, elapsed time, concurrent posting and duplicate form retries. Do not disable FK checks for the feature migration.
3. Place the web app in maintenance mode, pause this app's workers and Windows Task Scheduler jobs, and drain in-flight writes and external integrations. Prevent encoding during backups and both snapshots. Do not stop shared XAMPP services or unrelated applications.
4. Back up the deployed source, `.env`, Apache configuration, private storage and immutable source documents to an access-controlled backup outside the public tree. Preserve the existing `APP_KEY` exactly. Keep and test a restore of both application files and a complete consistent database dump. Keep `APP_DEBUG=false`.
5. Run preflight and the pre-migration snapshot. Compare the actual schema with the reviewed migration baseline and inspect pending Laravel migrations. Resolve missing prerequisites or unexpected schema differences on the staging copy first.
6. Deploy the tested release with lockfile-controlled vendor dependencies, built assets and Help exports. Preserve the server-specific Apache public document root and rewrite settings. Apply only the reviewed forward migration after its prerequisites have been verified. No role seed is required for this change.
7. Run the same snapshot again, then the postflight script. Compare row-level outputs while writes remain paused. Require zero unexpected orphan/duplicate counts, identical snapshot digests and zero new detail rows. Record backup references and the transaction cutoff in a private release log.
8. Rebuild Laravel caches. Use an approved maintenance-only session to verify Help, receipt history, an existing bill balance, assignment-scoped data and rental collection totals. Exercise actual payment creation, posting, grouping, duplication, reversal and reconciliation on staging against fictional transactions. Re-enable production encoding only after authorized sign-off.
9. Resume this app's scheduled tasks and workers and inspect application, PHP, Apache and database logs for failed writes, FK errors, duplicate key errors, metadata lock waits and unexpected report totals.

### PowerShell operator commands

Set `$mysqlBin`, `$schema`, `$restoreSchema`, and `$backup` from the verified server inventory. Choose a distinct, empty restore schema on an isolated database server. Use MySQL client login paths `mh-release` and `mh-restore` configured by the DBA for their respective hosts. Use least-privilege accounts, with the DBA handling backup options that need elevated privileges. Paths used with the MySQL `source` command below are absolute, forward-slash paths without spaces. Stop if any command fails.

```powershell
Set-Location 'D:\xampp\htdocs\markethub'
$php = 'D:\xampp\php\php.exe'
# Examples only. Replace with values verified on the target deployment.
$mysqlBin = 'D:/mysql/bin'
$schema = 'markethub_lgu'
$restoreSchema = 'markethub_restore_check'
$backup = 'E:/restricted/markethub/payment-release'
$sql = (Resolve-Path 'docs/operations/sql').Path.Replace('\','/')
$dump = "$backup/database.sql"

function Require-Success { if ($LASTEXITCODE -ne 0) { throw "Command failed ($LASTEXITCODE)" } }
function Invoke-MarketSql($login, $database, $script, $output) {
    & "$mysqlBin/mysql.exe" "--login-path=$login" "--database=$database" --batch --raw --skip-column-names --default-character-set=utf8mb4 -e "source $script" |
        Set-Content -LiteralPath $output -Encoding utf8
    Require-Success
}

& $php -v
Require-Success
& $php -m
Require-Success
& $php artisan down --retry=120
Require-Success
& $php artisan migrate:status
Require-Success

# After workers and encoders are paused, back up without DROP TABLE clauses.
& "$mysqlBin/mysqldump.exe" --login-path=mh-release --single-transaction --quick --routines --triggers --events --no-tablespaces --set-gtid-purged=OFF --skip-add-drop-table "--result-file=$dump" $schema
Require-Success
Get-FileHash -Algorithm SHA256 -LiteralPath $dump

Invoke-MarketSql mh-release $schema "$sql/rental-payments-pre.sql" "$backup/preflight.tsv"
Invoke-MarketSql mh-release $schema "$sql/rental-payments-snapshot.sql" "$backup/before.tsv"

# Restore only to a separately confirmed empty schema on the isolated restore host.
& "$mysqlBin/mysql.exe" --login-path=mh-restore "--database=$restoreSchema" -e 'SELECT @@hostname, DATABASE(), VERSION(); SHOW TABLES'
Require-Success
# Pause to verify the output and target before proceeding.
& "$mysqlBin/mysql.exe" --login-path=mh-restore "--database=$restoreSchema" -e "source $dump"
Require-Success
Invoke-MarketSql mh-restore $restoreSchema "$sql/rental-payments-snapshot.sql" "$backup/restored.tsv"
if ((Get-FileHash "$backup/before.tsv").Hash -ne (Get-FileHash "$backup/restored.tsv").Hash) {
    throw 'Backup restore comparison failed'
}

# After deploying the reviewed release files under maintenance mode.
& $php artisan migrate:status
Require-Success
& $php artisan migrate --path=database/migrations/2026_12_21_000001_create_payment_details.php --force
Require-Success
Invoke-MarketSql mh-release $schema "$sql/rental-payments-post.sql" "$backup/postflight.tsv"
Invoke-MarketSql mh-release $schema "$sql/rental-payments-snapshot.sql" "$backup/after.tsv"
if ((Get-FileHash "$backup/before.tsv").Hash -ne (Get-FileHash "$backup/after.tsv").Hash) {
    throw 'Post-migration preservation comparison failed'
}

& $php artisan config:cache
Require-Success
& $php artisan route:cache
Require-Success
& $php artisan view:cache
Require-Success
# After manual postflight review and approved smoke tests:
& $php artisan up
Require-Success
```

Use an approved storage snapshot or a protected file-copy backup for the application. A `robocopy <app-root> <empty-protected-backup-directory> /E /COPY:DAT /DCOPY:DAT /XJ /R:2 /W:2` copy includes the environment file and private local storage. Treat robocopy exit codes of 8 or higher as failures. Inventory separately mounted storage and Apache config copies explicitly. Confirm all opted-in routines and events in the dump belong to the selected database and keep the restore environment isolated with the event scheduler off. Encrypt and restrict dump and snapshot storage according to LGU policy. [MySQL backup options](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html)

The additive table avoids altering the existing payments table. Foreign key creation still takes metadata locks on referenced tables. Measure contention in staging, and keep the write pause brief but sufficient. [MySQL metadata locking](https://dev.mysql.com/doc/refman/8.4/en/metadata-locking.html)

### Recovery

- Keep maintenance mode enabled after an error. Save the failing command, current migration status, table definition, pre/post comparison files and relevant logs. Check whether MySQL committed the new table before a failed migration journal write. Do not rerun a partially recorded DDL operation blindly. Review the table definition and journal on a clone, then use an approved corrective release.
- If no new typed entries exist, the prior application can run with the additive table present. Restore its known-good application files only, preserve production configuration and database, rebuild caches, and verify the prior release.
- After typed records exist, keep them and the FK table. Older code cannot post independent drafts or present their full receipt groups, coverage and collections. Prefer a roll-forward fix or maintenance mode over operating the prior code against those transactions.
- If physical restoration becomes unavoidable, obtain explicit approval, take a second protected dump, restore the verified backup to a separate database, reconcile all transactions since the backup by ID and actual Treasury receipt, and review before any cutover. Preserve audit, reversals and reconciliation history; never overwrite it with a stale backup.


## Verification and remaining release gates

- Full isolated SQLite suite on PHP 8.2.12 passed 343 tests and 2,914 assertions. Native PHP 7.4.30 passed the focused payment, fixed-day billing and Help suite with 18 tests and 374 assertions, plus syntax checks on changed PHP sources.
- On a separate loopback MySQL 8.4.7 instance using native PHP 7.4.30, the baseline included a fictional active receipt reservation, posted payment, original stall assignment, bill and allocation. The DB dump restored into a distinct database and matched the baseline snapshot. Post-migration record-level snapshots matched byte for byte, including IDs, exact receipt bytes, allocation links and decimal amounts. The new detail table was empty after migration. The feature migration took approximately 3.5 seconds on this small fixture.
- A new independent PHP 1,500.00 payment using the same printed number as a separate legacy receipt kept its own total. Effective collections were PHP 1,600.00 and the legacy bill balance remained PHP 8,264.00. Two MySQL workers submitting the same UUID received the same transaction ID and produced one row. The isolated instance was shut down.
- Chrome at 1600 and 390 CSS pixels verified receipt continuation, another stall and deposit, posting and filtered history. Tailwind, Laravel configuration/route/view caches and the documentation source checks passed. The v1.17 manual PDF and quick reference passed automated print bounds. The affected payment figures and workflow were inspected in the generated PDF. The DOCX and source archive passed structural checks. An authenticated test exercised the three actual Help exports and the new screenshot with 26 assertions.
- The rehearsal used fictional data. An authorized representative production copy, production schema and credentials, actual data volume and report timing, and production smoke tests were outside this run. Microsoft Word pagination and physical print verification remain open. Resolve the staging and operator checks in the deployment checklist before enabling live encoding.

## Release files

- Updated `app/Http/Controllers/DashboardController.php`
- Updated `app/Http/Controllers/MapController.php`
- Updated `app/Http/Controllers/PaymentController.php`
- Updated `app/Http/Controllers/RecordController.php`
- Updated `app/Http/Middleware/TrimStrings.php`
- Updated `app/Http/Requests/PaymentRequest.php`
- Updated `app/Models/Payment.php`
- Updated `app/Services/Audit.php`
- Updated `app/Services/Ledger.php`
- Updated `app/Services/PaymentService.php`
- Updated `app/Services/Reports.php`
- Updated `config/help-screenshots.php`
- Updated `config/help.php`
- Updated `docs/codex/CURRENT_STATE.md`
- Updated `docs/codex/DECISIONS.md`
- Updated `docs/codex/HANDOFF.md`
- Updated `docs/codex/PROJECT_MEMORY.md`
- Updated `docs/user-manual/BUILD.md`
- Updated `docs/user-manual/COVERAGE_MATRIX.md`
- Updated `docs/user-manual/QUICK_REFERENCE_GUIDE.md`
- Updated `docs/user-manual/SCREENSHOT_INDEX.md`
- Updated `docs/user-manual/USER_MANUAL.md`
- Updated `docs/user-manual/VERIFICATION.md`
- Updated `docs/user-manual/exports/Documentation_Assets.zip`
- Updated `docs/user-manual/exports/Market_Stall_User_Manual.docx`
- Updated `docs/user-manual/exports/Market_Stall_User_Manual.pdf`
- Updated `docs/user-manual/exports/Quick_Reference_Guide.pdf`
- Updated `docs/user-manual/exports/build-manifest.json`
- Updated `docs/user-manual/screenshots/payments/17-payment-form.png`
- Updated `docs/user-manual/screenshots/payments/18-payment-draft.png`
- Updated `docs/user-manual/screenshots/payments/19-payment-posted.png`
- Updated `docs/user-manual/screenshots/payments/32-post-confirmation.png`
- Updated `docs/user-manual/verification/source-cross-check.json`
- Updated `docs/user-manual/workflows/01-overall.mmd`
- Updated `docs/user-manual/workflows/01-overall.png`
- Updated `docs/user-manual/workflows/06-payment.mmd`
- Updated `docs/user-manual/workflows/06-payment.png`
- Updated `docs/user-manual/workflows/10-lifecycle.mmd`
- Updated `docs/user-manual/workflows/10-lifecycle.png`
- Updated `docs/user-manual/workflows/flows.json`
- Updated `public/assets/app.css`
- Updated `resources/views/map/details.blade.php`
- Updated `resources/views/payments/create.blade.php`
- Updated `resources/views/payments/index.blade.php`
- Updated `resources/views/payments/show.blade.php`
- Updated `resources/views/stalls/assignment-summary.blade.php`
- Updated `scripts/build-user-manual.py`
- New `app/Models/PaymentDetail.php`
- New `database/migrations/2026_12_21_000001_create_payment_details.php`
- New `docs/operations/INDEPENDENT_RENTAL_PAYMENTS.md`
- New `docs/operations/sql/rental-payments-post.sql`
- New `docs/operations/sql/rental-payments-pre.sql`
- New `docs/operations/sql/rental-payments-snapshot.sql`
- New `docs/user-manual/screenshots/payments/84-payment-history.png`
- New `docs/user-manual/verification/independent-rental-payments-browser.json`
- New `resources/views/payments/warnings.blade.php`
- New `tests/Feature/IndependentRentalPaymentTest.php`

Generated documentation QA renders were also refreshed. These include manual pages 001–108 and contact sheets 01–09, quick reference pages 001–006 and contact sheet 01, and the enlarged payment form under `docs/user-manual/qa/`. Pages 107 and 108 are new.
