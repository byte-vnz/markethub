# Initial lease assignment correction — source and operator handoff

## Root cause

`LeaseContractService::create()` compared the current business model with the encrypted initial rental-assessment snapshot using strict PHP array equality. A genuine correction before the first contract, or representational differences such as `NULL`, blank text and spacing, reached one generic “Renew this assignment” error. The check did not distinguish a first lease from an assignment with contract history. The assessment and agreement basis were intentionally frozen for billing and legal history.

## Implemented source behavior

Material changes to business name, trade, permitted goods or business category block a new draft with the original/current values and the next action. Blank and `NULL` values and harmless whitespace normalize equally. Permit and registration references are administrative: updating only those fields does not offer or permit reassessment, or change an issued contract. The original contract and financial snapshots remain as recorded.

An authorized assignment manager can open **Review and Update Assignment Details** from the lease draft screen when material details differ. The review shows saved/current business values and saved/proposed rental amounts. The service validates the one approved category rate and market policy effective on the agreement start, checks goods length, and recomputes exact rent using the original monthly billing terms. Confirmation requires a reason, CSRF-protected POST, and a fingerprint recomputed while tenant, assignment, agreement, business, market and stall rows are locked in a compatible order. A changed stall area, location or market invalidates the comparison; stale reviews fail.

If there is an active draft, ready, approved, issued or executed contract, a bill, billing assessment or rental override, the reassessment is blocked. A voided unapproved draft may be followed by correction; the draft and its assessment remain. Any approved, issued or signed contract blocks correction even after voiding. The current application has an authorized renewal path; a legal amendment needs its own approval and is not created by this correction action. Financial obligations require their existing authorized correction/renewal process. This workflow never edits a posted bill or payment.

On confirmation, a new immutable `initial` rental assessment with incremented revision is saved; the old assessment remains. The current rental agreement is atomically pointed to the new assessment and amount, and an encrypted immutable correction record retains old/new business and amount values. The ordinary audit log records actor, reason, old/new assessment IDs, category and amounts without exposing trade details in generic audit payloads. New contract/billing assessments use the current revision; old voided contract assessments retain their original revision.

## Migration and rollout

`2026_11_26_000002_add_initial_assignment_corrections.php` adds `rental_assessments.revision` (existing rows are 0), replaces only the assessment uniqueness index with one including revision, and creates `assignment_basis_corrections` with foreign keys and encrypted values. It does not rewrite tenant, business, assessment, contract, bill or payment rows. The migration is prepared in source **and was not run against live data**.

Before production rollout: back up the database, private documents and APP_KEY; verify the current tenant-reference sequence migration and all prior migrations on a separately named disposable MySQL copy; rehearse correction, duplicate confirmation and parallel contract creation; run native PHP 7.4 lint/tests; then schedule a controlled code-and-schema deployment. From the application root, the operator command after approval is `C:\xampp\php\php.exe artisan migrate --force`. Use `C:\xampp\php\php.exe artisan optimize:clear` after deployment. Do not run `migrate:fresh`, `db:wipe` or an aggregate production seeder.

Rollback after corrections: retain the new table, revision column, all assessments and the agreement's current pointer; apply a reviewed forward repair or compatible code release. The migration's `down()` refuses to remove populated correction history. Do not restore an older database over newer bills, payments or contracts. No automatic contract approval or issuance is part of this change.

## Verification limits

Disposable SQLite feature tests cover first lease, trade and category changes, normalized blanks, missing snapshots, voided draft and approved history, bill preservation, stale confirmation, authorization and multiple-stall scoping. Native MySQL concurrency, actual PHP 7.4 execution, Word rendering and production deployment require operator verification. See `docs/user-manual/VERIFICATION.md` for exact results.
