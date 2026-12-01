# Tenant registration and account status

**Applied to the local MarketHub database on 2 December 2026.**

**Save Registration** creates an Active tenant and generates a Manila-date reference and registration timestamp. The registration, submitted businesses and any authorized assignments, helpers and assessments commit together. The form's submission key makes repeated saves return the same record. Direct integrations can send a UUID in `submission_key` for retry protection.

Super Administrators and Market Administrators with tenant view and management access can deactivate and reactivate. The confirmation shows an advisory about existing obligations. Deactivation sets Inactive and uses Laravel soft deletion. Reactivation restores the original row and reference. Activity history records the actor, action, prior and resulting status, date and optional reason. The tenant listing starts with Active accounts. Its Inactive and All Accounts filters require administrator access.

Historical stall, billing, payment and lease relationships load the retained tenant. Authorized staff can end existing occupancy, bill existing terms and collect posted balances. Creating a new assignment, transfer, renewal or lease requires an active account. Existing documents and transactions retain their stored values.

## Migration and rollout

The migration adds nullable `tenants.registered_at` and `tenants.deleted_at`. The existing database default is `active`. It activates non-deleted Draft rows, copies known creation timestamps when registration dates are missing, and uses the existing sequence for blank references. A previously archived or inactive row remains inactive. When such a row has no deletion timestamp, the migration records the time it established that state. Old draft payloads remain stored and are never replayed into occupancy. Unknown status values stop the migration for review.

For another installation, verify the database identity, status counts, schema and reference-sequence migration. Pause application writes and prepare a protected consistent backup. Deploy the PHP, views and built assets with the targeted migration.

```powershell
C:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_12_02_000001_simplify_tenant_accounts.php --force
```

Compare tenant totals, statuses, references and dependent records. The migration can resume after partially committed MySQL DDL and skips converted accounts. Use a forward correction for any later schema change to retain registered and deactivated accounts.

### Standalone MySQL activation

Use [activate_draft_tenants.sql](../../database/scripts/activate_draft_tenants.sql) when a DBA needs a separately journaled activation. It changes only rows with `tenants.status = 'draft'` and no `deleted_at`. Existing Active, Inactive, Archived and soft-deleted rows are outside its scope. The Laravel migration still performs the complete account rollout, including normalization of legacy inactive or archived rows. Run the standalone script **before** that migration if you need an opportunity to roll back just the activation.

The standalone script requires Oracle MySQL 8.0.29 or later and the existing `tenant_reference_sequences` migration. Use the Laravel path on older MySQL versions or when routine privileges are unavailable. Run in a new `mysql` client session with no open transaction. Use an approved account with the schema privileges for `CREATE ROUTINE`, `EXECUTE`, `CREATE`, `ALTER`, and the required table reads, inserts and updates. The procedure runs with the invoker's privileges. [MySQL routine syntax](https://dev.mysql.com/doc/refman/8.0/en/create-procedure.html)

1. Connect to the approved host and schema. Compare the read-only results below to the database inventory. Confirm InnoDB, the Active default, and the reference and status columns. Expected status values are `draft`, `active`, `inactive` and `archived`.

   ```sql
   SELECT DATABASE(), @@hostname, @@port, @@server_uuid, VERSION(), @@foreign_key_checks;
   SHOW CREATE TABLE tenants;
   SHOW CREATE TABLE tenant_reference_sequences;
   SELECT status, COUNT(*) AS accounts FROM tenants GROUP BY status;
   ```

2. Pause application, queue, scheduler and import writes to the target. Take a consistent private backup and verify that it is complete, readable, and belongs to the selected server and schema. Save its verification record. The SQL checks the expected target and records the supplied backup identifier. Backup verification itself is an operator step.

3. Set the expected target from the verified inventory. From the repository root, source the file in the same session to preview totals and eligible drafts. The preview installs the versioned routine and changes no tenant rows or table columns.

   ```sql
   SET @mh_expected_schema = '<verified schema>';
   SET @mh_expected_server_uuid = '<verified server UUID>';
   SET @mh_mode = 'preview';
   SOURCE database/scripts/activate_draft_tenants.sql;
   ```

4. Confirm the preview counts. Set the verified backup identifier and capture the run UUID before executing. Retain that UUID with the backup verification record and SQL output.

   ```sql
   SET @mh_mode = 'activate';
   SET @mh_backup_reference = '<verified backup identifier>';
   SET @mh_run_id = UUID();
   SELECT @mh_run_id AS activation_run;
   SOURCE database/scripts/activate_draft_tenants.sql;
   ```

5. Confirm the operation succeeded, tenant totals match, and eligible drafts are zero. Compare counts by status and deletion flag to the preview. The output reports activations and allocated references. Inspect the journal for this UUID. An existing reference or registration timestamp is retained. A missing registration timestamp uses the known creation time, and an unknown time stays blank. A missing reference uses the existing Manila-date sequence and collision rules. The script journals and activates rows in a single InnoDB transaction. When needed, it adds the two nullable timestamp columns and creates the journal before that transaction because MySQL DDL commits implicitly. [MySQL implicit commits](https://dev.mysql.com/doc/refman/8.0/en/implicit-commit.html)

   ```sql
   SELECT status, deleted_at IS NOT NULL AS soft_deleted, COUNT(*) AS accounts
   FROM tenants GROUP BY status, deleted_at IS NOT NULL;
   SELECT run_id, COUNT(*) AS affected,
          COUNT(rolled_back_at) AS restored FROM tenant_draft_activation_journal
   WHERE run_id = @mh_run_id GROUP BY run_id;
   ```

6. If you need to undo the activation, keep writers paused and use the original run UUID before completing the Laravel rollout. Verify the target and backup identifier again if opening a new session.

   ```sql
   SET @mh_mode = 'rollback';
   SET @mh_run_id = '<original activation run UUID>';
   SOURCE database/scripts/activate_draft_tenants.sql;
   ```

   Rollback restores the prior status, reference and registration timestamp for the journaled tenant IDs only. If an affected tenant was edited, deleted, or otherwise conflicts with the saved state, the whole rollback aborts. Verify the restored count against the journal and the status totals against the preview. The reference counter retains its high-water mark. Replaying a completed activation or rollback for a journaled run changes zero tenant rows. Run each intentional activation with a new UUID, including after a rollback. The audit journal and additive schema remain available.

7. To complete rollout, run the targeted Laravel migration above and verify its migration status. The standalone script leaves Laravel's migration history alone. Deploy the matching tenant model, controller, requests, services, routes, historical relationships, Blade views and built assets together with the database update. Smoke-test registration with missing optional details, a repeated submission, administrator deactivation/restoration, and existing billing and lease reads before resuming writes. New registrations use the Active default and the existing reference allocator.

The SQL was rehearsed on disposable MySQL 8.4.7 against both the prior schema and the schema with account timestamp columns. The rehearsal covered preview, missing references, missing dates, protected soft-deleted records, retained dependent records, repeated execution, conflicting rollback and sequence exhaustion. The production database was outside the rehearsal.

## Local migration result

A private 40-table InnoDB backup on local `markethub` (MySQL 8.4.7) passed structure and SHA-256 checks before batch 5 ran.

| Measure | Count |
| --- | ---: |
| Tenants before | 200 |
| Drafts found | 196 |
| Drafts activated | 196 |
| Drafts skipped | 0 |
| Accounts outside draft activation | 4 |
| Active afterward | 199 |
| Inactive afterward | 1 |
| Tenants afterward | 200 |
| Status and deletion timestamp mismatches | 0 |
| Migration errors | 0 |

The local database needed no reference allocations. Record fingerprints matched for protected tenant fields and dependent tables, including 161 businesses and 591 stalls. The repeat command reported no outstanding migration. Existing occupancy, lease, bill and payment scenarios were tested using disposable records.

The implementation updates `TenantController`, `TenantRequest`, `TenantDataService`, `Tenant`, tenant views and the migration. Related assignment, payment, billing, business, override and lease paths apply account state or historical lookup as appropriate. The release uses the existing role grants and dependencies.
