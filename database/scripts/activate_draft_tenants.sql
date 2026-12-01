-- MarketHub draft activation and scoped rollback. MySQL 8.0.29+.
-- Source this file with the mysql client in a dedicated session.
-- See docs/operations/TENANT_ACCOUNT_STATUS.md for the session inputs and rollout order.
-- Routine installation and additive schema changes are outside the data transaction.

DELIMITER $$

CREATE PROCEDURE IF NOT EXISTS markethub_draft_activation_v1(
    IN p_mode VARCHAR(12),
    IN p_schema VARCHAR(64),
    IN p_server_uuid CHAR(36),
    IN p_backup_reference VARCHAR(255),
    IN p_run_id CHAR(36)
)
SQL SECURITY INVOKER
activation: BEGIN
    DECLARE v_has_deleted BOOLEAN DEFAULT FALSE;
    DECLARE v_locked BOOLEAN DEFAULT FALSE;
    DECLARE v_in_transaction BOOLEAN DEFAULT FALSE;
    DECLARE v_lock_name VARCHAR(64);
    DECLARE v_total_before BIGINT UNSIGNED;
    DECLARE v_eligible BIGINT UNSIGNED;
    DECLARE v_journal_rows BIGINT UNSIGNED DEFAULT 0;
    DECLARE v_changed BIGINT UNSIGNED DEFAULT 0;
    DECLARE v_references BIGINT UNSIGNED DEFAULT 0;
    DECLARE v_missing_id BIGINT UNSIGNED;
    DECLARE v_day DATE;
    DECLARE v_prefix CHAR(15);
    DECLARE v_candidate VARCHAR(60);
    DECLARE v_last INT UNSIGNED;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        IF v_in_transaction THEN
            ROLLBACK;
        END IF;
        IF v_locked THEN
            DO RELEASE_LOCK(v_lock_name);
        END IF;
        RESIGNAL;
    END;

    IF p_schema IS NULL OR p_server_uuid IS NULL
        OR NOT (CAST(DATABASE() AS BINARY) <=> CAST(p_schema AS BINARY))
        OR @@server_uuid <> p_server_uuid THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Selected database or server UUID does not match the verified target';
    END IF;
    IF p_mode IS NULL OR p_mode NOT IN ('preview', 'activate', 'rollback') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Use preview, activate, or rollback';
    END IF;
    IF p_mode <> 'preview' AND
        (NULLIF(TRIM(p_backup_reference), '') IS NULL OR COALESCE(IS_UUID(p_run_id), 0) <> 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Provide a verified backup identifier and a run UUID';
    END IF;
    SET p_run_id = LOWER(p_run_id);

    IF @@foreign_key_checks <> 1 OR NOT EXISTS (
        SELECT 1 FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = 'tenants' AND engine = 'InnoDB'
    ) OR (SELECT COUNT(*) FROM information_schema.columns
          WHERE table_schema = DATABASE() AND table_name = 'tenants'
          AND ((column_name = 'id' AND column_key = 'PRI' AND column_type = 'bigint unsigned')
              OR (column_name = 'reference' AND data_type = 'varchar' AND character_maximum_length = 60 AND column_key = 'UNI')
              OR (column_name = 'status' AND data_type = 'varchar' AND column_default = 'active' AND is_nullable = 'NO')
              OR (column_name IN ('created_at', 'updated_at') AND data_type = 'timestamp'))) <> 5
        OR EXISTS (SELECT 1 FROM information_schema.columns
                   WHERE table_schema = DATABASE() AND table_name = 'tenants'
                     AND column_name IN ('registered_at', 'deleted_at')
                     AND (data_type <> 'timestamp' OR is_nullable <> 'YES' OR extra <> '')) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tenant schema, active default, or foreign key settings are incompatible';
    END IF;
    IF EXISTS (SELECT 1 FROM tenants WHERE CAST(status AS BINARY) NOT IN ('draft', 'active', 'inactive', 'archived')) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Resolve unrecognized tenant status values before running';
    END IF;

    SET v_has_deleted = EXISTS (SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'tenants' AND column_name = 'deleted_at');
    IF p_mode <> 'preview' THEN
        SET v_lock_name = CONCAT('markethub.draft.', LEFT(SHA2(DATABASE(), 256), 32));
        SET v_locked = COALESCE(GET_LOCK(v_lock_name, 10), 0);
        IF NOT v_locked THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Another draft activation or rollback is running for this schema';
        END IF;
    END IF;

    IF p_mode = 'activate' THEN
        IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE()
            AND table_name = 'tenant_reference_sequences' AND engine = 'InnoDB')
            OR (SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'tenant_reference_sequences'
                AND ((column_name = 'sequence_date' AND data_type = 'date' AND column_key = 'UNI')
                     OR (column_name = 'last_number' AND column_type = 'int unsigned')
                     OR (column_name IN ('created_at', 'updated_at') AND data_type = 'timestamp'))) <> 4 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Apply the existing tenant reference sequence migration first';
        END IF;
        IF NOT v_has_deleted THEN
            ALTER TABLE tenants ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL;
            SET v_has_deleted = TRUE;
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE()
            AND table_name = 'tenants' AND column_name = 'registered_at') THEN
            ALTER TABLE tenants ADD COLUMN registered_at TIMESTAMP NULL DEFAULT NULL;
        END IF;
        CREATE TABLE IF NOT EXISTS tenant_draft_activation_journal (
            run_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            tenant_id BIGINT UNSIGNED NOT NULL,
            backup_reference VARCHAR(255) NOT NULL,
            before_reference VARCHAR(60) NULL,
            after_reference VARCHAR(60) NULL,
            before_registered_at TIMESTAMP(6) NULL DEFAULT NULL,
            after_registered_at TIMESTAMP(6) NULL DEFAULT NULL,
            before_updated_at TIMESTAMP(6) NULL DEFAULT NULL,
            activated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
            rolled_back_at TIMESTAMP(6) NULL DEFAULT NULL,
            PRIMARY KEY (run_id, tenant_id)
        ) ENGINE = InnoDB DEFAULT CHARACTER SET = utf8mb4;
    END IF;

    IF p_mode <> 'preview' AND NOT EXISTS (SELECT 1 FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = 'tenant_draft_activation_journal' AND engine = 'InnoDB') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A transactional activation journal is required';
    END IF;

    START TRANSACTION;
    SET v_in_transaction = TRUE;
    IF v_has_deleted THEN
        SELECT COUNT(*), COUNT(CASE WHEN status = 'draft' AND deleted_at IS NULL THEN 1 END)
        INTO v_total_before, v_eligible FROM tenants;
        SELECT 'before' AS stage, status, deleted_at IS NOT NULL AS soft_deleted, COUNT(*) AS accounts
        FROM tenants GROUP BY status, deleted_at IS NOT NULL ORDER BY status, soft_deleted;
    ELSE
        SELECT COUNT(*), COUNT(CASE WHEN status = 'draft' THEN 1 END)
        INTO v_total_before, v_eligible FROM tenants;
        SELECT 'before' AS stage, status, 0 AS soft_deleted, COUNT(*) AS accounts
        FROM tenants GROUP BY status ORDER BY status;
    END IF;
    SELECT v_total_before AS tenant_total_before, v_eligible AS eligible_drafts_before;

    IF p_mode = 'preview' THEN
        ROLLBACK;
        SET v_in_transaction = FALSE;
        LEAVE activation;
    END IF;

    SELECT COUNT(*) INTO v_journal_rows FROM tenant_draft_activation_journal WHERE run_id = p_run_id;
    IF p_mode = 'activate' AND v_journal_rows = 0 THEN
        INSERT INTO tenant_draft_activation_journal
            (run_id, tenant_id, backup_reference, before_reference, after_reference,
             before_registered_at, after_registered_at, before_updated_at)
        SELECT p_run_id, id, p_backup_reference, reference, reference,
               registered_at, COALESCE(registered_at, created_at), updated_at
        FROM tenants WHERE status = 'draft' AND deleted_at IS NULL FOR UPDATE;

        IF ROW_COUNT() <> v_eligible THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Draft scope changed during activation';
        END IF;

        SELECT MIN(tenant_id) INTO v_missing_id FROM tenant_draft_activation_journal
        WHERE run_id = p_run_id AND (after_reference IS NULL OR TRIM(after_reference) = '');
        IF v_missing_id IS NOT NULL THEN
            -- Use the application's sequence row, current Manila date, high-water mark and collision rule.
            SET v_day = DATE(UTC_TIMESTAMP() + INTERVAL 8 HOUR);
            SET v_prefix = CONCAT('SPPM', DATE_FORMAT(v_day, '%Y-%m-%d'), '-');
            INSERT IGNORE INTO tenant_reference_sequences (sequence_date, last_number, created_at, updated_at)
            VALUES (v_day, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP);
            IF ROW_COUNT() = 1 THEN
                SELECT COALESCE(MAX(CAST(RIGHT(reference, 4) AS UNSIGNED)), 0) INTO v_last
                FROM tenants WHERE reference LIKE CONCAT(v_prefix, '%') AND CHAR_LENGTH(reference) = 19
                    AND REGEXP_LIKE(reference, CONCAT('^', v_prefix, '[0-9]{4}$'), 'c');
            ELSE
                SELECT last_number INTO v_last FROM tenant_reference_sequences WHERE sequence_date = v_day FOR UPDATE;
            END IF;
            WHILE v_missing_id IS NOT NULL DO
                REPEAT
                    IF v_last >= 9999 THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The Manila-date tenant reference sequence is exhausted';
                    END IF;
                    SET v_last = v_last + 1;
                    SET v_candidate = CONCAT(v_prefix, LPAD(v_last, 4, '0'));
                UNTIL NOT EXISTS (SELECT 1 FROM tenants WHERE reference = v_candidate) END REPEAT;
                UPDATE tenant_draft_activation_journal
                SET after_reference = v_candidate WHERE run_id = p_run_id AND tenant_id = v_missing_id;
                SET v_references = v_references + 1;
                SELECT MIN(tenant_id) INTO v_missing_id FROM tenant_draft_activation_journal
                WHERE run_id = p_run_id AND (after_reference IS NULL OR TRIM(after_reference) = '');
            END WHILE;
            UPDATE tenant_reference_sequences SET last_number = v_last, updated_at = CURRENT_TIMESTAMP
            WHERE sequence_date = v_day;
        END IF;

        UPDATE tenants AS t JOIN tenant_draft_activation_journal AS j ON j.tenant_id = t.id AND j.run_id = p_run_id
        SET t.status = 'active', t.reference = j.after_reference, t.registered_at = j.after_registered_at
        WHERE t.status = 'draft' AND t.deleted_at IS NULL;
        SET v_changed = ROW_COUNT();
        IF v_changed <> v_eligible OR EXISTS (
            SELECT 1 FROM tenant_draft_activation_journal AS j JOIN tenants AS t ON t.id = j.tenant_id
            WHERE j.run_id = p_run_id AND (t.status <> 'active' OR t.deleted_at IS NOT NULL
                OR NOT (CAST(t.reference AS BINARY) <=> CAST(j.after_reference AS BINARY))
                OR NOT (t.registered_at <=> j.after_registered_at) OR NOT (t.updated_at <=> j.before_updated_at))
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The activation did not match the journal';
        END IF;
    ELSEIF p_mode = 'rollback' THEN
        IF v_journal_rows = 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No tenant rows were journaled for this run UUID';
        END IF;
        SELECT COUNT(*) INTO v_eligible FROM tenant_draft_activation_journal
        WHERE run_id = p_run_id AND rolled_back_at IS NULL;
        UPDATE tenants AS t JOIN tenant_draft_activation_journal AS j ON j.tenant_id = t.id AND j.run_id = p_run_id
        SET t.status = 'draft', t.reference = j.before_reference, t.registered_at = j.before_registered_at
        WHERE j.rolled_back_at IS NULL AND t.status = 'active' AND t.deleted_at IS NULL
          AND CAST(t.reference AS BINARY) <=> CAST(j.after_reference AS BINARY)
          AND t.registered_at <=> j.after_registered_at AND t.updated_at <=> j.before_updated_at;
        SET v_changed = ROW_COUNT();
        IF v_changed <> v_eligible OR EXISTS (
            SELECT 1 FROM tenant_draft_activation_journal AS j JOIN tenants AS t ON t.id = j.tenant_id
            WHERE j.run_id = p_run_id AND j.rolled_back_at IS NULL AND
                (t.status <> 'draft' OR t.deleted_at IS NOT NULL
                 OR NOT (CAST(t.reference AS BINARY) <=> CAST(j.before_reference AS BINARY))
                 OR NOT (t.registered_at <=> j.before_registered_at) OR NOT (t.updated_at <=> j.before_updated_at))
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rollback conflicts with later changes; no tenant rows were restored';
        END IF;
        UPDATE tenant_draft_activation_journal SET rolled_back_at = CURRENT_TIMESTAMP(6)
        WHERE run_id = p_run_id AND rolled_back_at IS NULL;
        -- Keep the sequence high-water mark to avoid reusing references.
    END IF;

    IF (SELECT COUNT(*) FROM tenants) <> v_total_before THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tenant count changed during the operation';
    END IF;
    SELECT 'after' AS stage, status, deleted_at IS NOT NULL AS soft_deleted, COUNT(*) AS accounts
    FROM tenants GROUP BY status, deleted_at IS NOT NULL ORDER BY status, soft_deleted;
    SELECT p_mode AS operation, p_run_id AS run_id, v_changed AS tenant_rows_changed,
           v_references AS references_allocated, COUNT(*) AS tenant_total_after,
           COUNT(CASE WHEN status = 'draft' AND deleted_at IS NULL THEN 1 END) AS eligible_drafts_after
    FROM tenants;

    COMMIT;
    SET v_in_transaction = FALSE;
    DO RELEASE_LOCK(v_lock_name);
    SET v_locked = FALSE;
END$$

DELIMITER ;

CALL markethub_draft_activation_v1(
    COALESCE(@mh_mode, 'preview'), @mh_expected_schema, @mh_expected_server_uuid,
    @mh_backup_reference, @mh_run_id
);
