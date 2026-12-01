# Tenant encryption incident and recovery — 2026-12-01

**2 December 2026 update:** The [tenant account migration](TENANT_ACCOUNT_STATUS.md) activates eligible legacy drafts and preserves the original encrypted payloads. Profile editing no longer reads them. MIS can still audit or stage a retained payload with an authorized historical key. The incident below describes the earlier workflow.

## Finding

On the configured local MySQL 8.4.7 database, `GET /manage/tenants/136/edit` returned 500. The sanitized trace ran from `TenantController::form()` through `Tenant::__isset()`, Eloquent's `encrypted:array` cast, and Laravel's `Encrypter::getJsonPayload()`. The saved value in `tenants.registration_draft` failed authentication under the active key. Tenant 136's `government_id_number` was empty. The original exception was reproduced through the authorized route using an in-memory session and a read-only database transaction.

All 196 draft tenants were affected, IDs 5, 6, 8, 11 and 12–203. The other four tenant records had no saved registration payload. All 200 government ID number fields were empty. The maximum saved draft was 372 bytes. MySQL reports `MEDIUMTEXT` for drafts and `TEXT` for government ID numbers, both with ample capacity. All 196 draft payloads appeared byte for byte in the verified database backup taken before the assignment correction migration. That migration did not cause the failure.

The saved values have Laravel envelope structure and fail MAC verification. A previous key is consistent with the result, but a specific key change or independently damaged MAC cannot be proven without a historical key that authenticates one of the values. The active Laravel key matched the project's current dotenv config and there was no cached config. The available project copies, private backup directory and Apache configuration did not contain an authorized historical application key. No real draft could be recovered. The inspection found no active-key evidence of double encryption or a recognized alternate format.

## Application behavior

- The tenant edit loads an unavailable draft in profile-only mode. Tenant status stays draft. Saving verified profile fields is permitted. Registration confirmation, draft replacement and changes that would invalidate the saved registration are blocked while it is unreadable.
- An unreadable ID is shown as unavailable in the tenant profile and its input is absent from edit mode. The save service checks the current encrypted record under lock and rejects a submitted replacement. A blank submission keeps the original bytes. New values still use the existing encrypted Eloquent casts.
- Active or historical values are interpreted only after Laravel authenticates them and their shape is verified. Missing values continue to work. Unrecognized or nested ciphertext is preserved for review.
- A working copy can leave an unavailable ID blank and warns when it cannot read assessed business details. Formal lease preparation requires readable frozen assessment data and generation requires verified identification. If a saved lease snapshot is unreadable, the lease summary marks its frozen identity unavailable and keeps the authorized, checksum-verified original download and print controls.

## Authorized recovery

Use an authorized historical dotenv backup acquired through the approved secret escrow. Restrict access to the file and keep it outside public storage and source control. Keep the currently configured application key. Take a current consistent database backup before any later repair. Use a restricted, isolated restoration for testing historical keys where possible. The command compares keys in memory and prints only the comparison result, tenant IDs, field names and counts.

```powershell
C:\xampp\php\php.exe artisan tenants:audit-encryption
C:\xampp\php\php.exe artisan tenants:audit-encryption --tenant=136 --historical-env="C:\secure\approved-markethub.env"
```

Run another approved candidate separately if multiple keys were used. An authenticated match must also decode to the expected draft or ID format. For a match, add `--stage` with one tenant ID. This verifies a round trip under the active key and creates a uniquely named encrypted review file under `storage/app/private/tenant-encryption-recovery`. The command does not update tenant records. Protect the staged file with the same access restrictions as the original data, and apply the organization's retention procedure. A reviewer can use the current environment's Laravel encrypter inside the isolated restoration to inspect the staged fields and compare the original record, business ownership and linked requirements. Any later write to an affected record needs separately authorized recovery, a fresh backup and preservation of the original ciphertext. No operator should infer missing draft selections or paste ciphertext into the ID form.

If no historical key authenticates a value, retain the original ciphertext and escalate to the deployment or backup owner. Keep drafts blocked from confirmation until recovered or addressed through a separately authorized records procedure.

## Implementation and verification

Changed `Tenant`, `TenantController`, `TenantDataService`, `BusinessService`, the tenant edit and personal-information views, the formal and working-copy contract services, the lease detail controller and view, and the new `tenants:audit-encryption` command. Added targeted tenant and lease regressions and updated the manual and Help package.

The authorized read-only application probe for tenant 136 returned HTTP 200, the recovery warning and **Save profile changes**. Two unaffected tenant edit pages returned 200. The fictional Chrome fixture saved an ordinary profile edit, reopened it with the warning still present and fit 320, 375, 768 and 1440 pixel viewports. Automated cases tested preservation of the original ciphertext, blocked confirmation and replacement, historical-key staging with a fictional key, and DOCX download with an unreadable ID. No database repair or migration ran in this incident. The latest existing migration remained applied in batch 4. The local database contained no assignments, assessments, payments or contracts at inspection, so related workflow checks used disposable data.

The final full SQLite suite passed 325 tests and 2,545 assertions on PHP 8.2.12. Seven focused incident and original document cases passed 81 assertions. These include an unreadable frozen assessment and the authorized print download of an unchanged original when its saved snapshot is unreadable. The best-effort PHP 7.4 syntax scan passed. Native PHP 7.4, MariaDB, actual PDF conversion, Word rendering and physical printing remain unverified.
