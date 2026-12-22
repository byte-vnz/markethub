-- Run after migration, before reopening payment entry.
SELECT VERSION() AS server_version, DATABASE() AS inspected_schema;
SHOW CREATE TABLE payment_details;
SHOW INDEX FROM payments;
SELECT COUNT(*) AS detail_rows_before_reopening FROM payment_details;
SELECT COUNT(*) AS invalid_payment_details
FROM payment_details d
LEFT JOIN payments p ON p.id = d.payment_id
LEFT JOIN payments root ON root.id = d.receipt_root_id
LEFT JOIN stall_assignments a ON a.id = d.stall_assignment_id
LEFT JOIN payment_details root_detail ON root_detail.payment_id = root.id
WHERE p.id IS NULL OR a.id IS NULL OR root.id IS NULL
   OR p.tenant_id <> a.tenant_id
   OR BINARY p.receipt_reference <> BINARY root.receipt_reference
   OR p.payment_date <> root.payment_date
   OR (root_detail.receipt_root_id IS NOT NULL AND root_detail.receipt_root_id <> root.id)
   OR d.payment_type NOT IN ('regular_rent', 'advance_rent', 'security_deposit')
   OR ((d.period_from IS NULL) <> (d.period_to IS NULL))
   OR (d.payment_type <> 'security_deposit' AND d.period_from IS NULL)
   OR d.period_from > d.period_to
   OR (d.payment_type <> 'regular_rent' AND EXISTS (
        SELECT 1 FROM payment_allocations pa WHERE pa.payment_id = d.payment_id
   ));
