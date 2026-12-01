# Initial lease assignment correction — source and operator handoff

## Root cause

`LeaseContractService::create()` compared the current business model with the encrypted initial rental-assessment snapshot using strict PHP array equality. A genuine correction before the first contract, or representational differences such as `NULL`, blank text and spacing, reached one generic “Renew this assignment” error. The check did not distinguish a first lease from an assignment with contract history. The assessment and agreement basis were intentionally frozen for billing and legal history.

## Implemented source behavior

Material changes to business name, trade, permitted goods or business category block a new draft with the original/current values and the next action. Blank and `NULL` values and harmless whitespace normalize equally. Permit and registration references are administrative: updating only those fields does not offer or permit reassessment, or change an issued contract. The original contract and financial snapshots remain as recorded.

An authorized assignment manager can open **Review and Update Assignment Details** from the lease draft screen when material details differ. The review shows saved/current business values and saved/proposed rental amounts. The service validates the one approved category rate and market policy effective on the agreement start, checks goods length, and recomputes exact rent using the original monthly billing terms. Confirmation requires a reason, CSRF-protected POST, and a fingerprint recomputed while tenant, assignment, agreement, business, market and stall rows are locked in a compatible order. A changed stall area, location or market invalidates the comparison; stale reviews fail.

If there is an active draft, ready, approved, issued or executed contract, a bill, billing assessment or rental override, the reassessment is blocked. A voided unapproved draft may be followed by correction; the draft and its assessment remain. Any approved, issued or signed contract blocks correction even after voiding. The current application has an authorized renewal path; a legal amendment needs its own approval and is not created by this correction action. Financial obligations require their existing authorized correction/renewal process. This workflow never edits a posted bill or payment.

On confirmation, a new immutable `initial` rental assessment with incremented revision is saved; the old assessment remains. The current rental agreement is atomically pointed to the new assessment and amount, and an encrypted immutable correction record retains old/new business and amount values. The ordinary audit log records actor, reason, old/new assessment IDs, category and amounts without exposing trade details in generic audit payloads. New contract/billing assessments use the current revision; old voided contract assessments retain their original revision.

## Migration and rollout

`2026_11_26_000002_add_initial_assignment_corrections.php` adds `rental_assessments.revision` with a default of 0, changes assessment uniqueness to assignment, period, purpose and revision, and creates `assignment_basis_corrections` with four foreign keys and encrypted values.

### MySQL error 1553 repair — 2026-12-01

The original migration added the revision column and then tried to drop `rental_assessment_assignment_period_purpose` before adding its replacement. InnoDB used that unique index for `rental_assessments_stall_assignment_id_foreign` because `stall_assignment_id` was its first column. The configured MySQL 8.4.7 database `markethub` had committed the column but still had the old index, no correction table and no matching migration entry.

The revised `up()` adds `assessment_assignment_period_purpose_revision` before dropping the original index. Its leading `stall_assignment_id` supplies the same foreign key support, so no separate supporting index is required. Each step checks which schema objects already exist, including individual correction foreign keys if a prior DDL sequence was interrupted. `down()` checks that there is no correction history or nonzero revision, restores the original key before dropping the revised key, then removes the unused column and empty table. SQLite uses its native column drop, as in the preceding fixed-day migration.

On this workstation, a consistent InnoDB dump of all 39 pre-migration tables passed file, structure and SHA-256 checks. It is in private backup storage. Laravel applied only the repaired migration to `markethub` as batch 4. The four new correction foreign keys are present and the existing foreign key definitions and referential actions match the preflight. Foreign key checks stayed enabled. Row fingerprints matched for all 200 tenants, 591 stalls and the assignment, payment and assessment tables. The last three tables had zero rows both before and after, so populated assessment history was verified separately with fictional data.

For other installations, identify the target and verify a consistent backup first. With prior migrations applied, run this migration from the application root:

```powershell
C:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_11_26_000002_add_initial_assignment_corrections.php --force
C:\xampp\php\php.exe artisan migrate:status
```

Check the revised unique key, the existing assessment foreign keys and the four correction foreign keys after the run. MySQL DDL can wait on metadata locks. Schedule the change for a quiet period where operational writes can be paused. See [Backup and recovery](operations/BACKUP_RECOVERY.md) for handling the private dump.

Rollback after corrections: retain the new table, revision column, all assessments and the agreement's current pointer; apply a reviewed forward repair or compatible code release. The migration's `down()` refuses to remove populated correction history. Do not restore an older database over newer bills, payments or contracts. No automatic contract approval or issuance is part of this change.

## Verification limits

The original migration reproduced error 1553 on a clean disposable MySQL 8.4.7 schema. The repaired opt-in MySQL regression passed 32 assertions for fresh installation, rollback with a saved assessment, retry with the revision column already present, completion of a partially created correction table, and rollback refusal once history exists. It assigned a fictional tenant, calculated a monthly total of 6,300.00, applied a reviewed category change, preserved the original 6,300.00 assessment and saved a 9,300.00 revision linked to the agreement.

To repeat the MySQL test, create a new, empty schema named `markethub_migration_test_<12 lowercase hexadecimal digits>`, set `MARKETHUB_MIGRATION_TEST_DATABASE` to that name and run:

```powershell
C:\xampp\php\php.exe vendor/bin/phpunit -c phpunit.mysql.xml --filter InitialAssignmentCorrectionMigrationTest
```

The full disposable SQLite suite passed 319 tests and 2,480 assertions on PHP 8.2.12. It covers first lease, trade and category changes, normalized blanks, missing snapshots, voided draft and approved history, bill preservation, stale confirmation, authorization and multiple-stall scoping. The new SQLite rollback regression verifies retained history and foreign key checks. The best-effort PHP 7.4 syntax scan parsed 339 files with zero failures. Native PHP 7.4, MariaDB, concurrent MySQL operations, and an actual restore of the private backup remain unverified.
