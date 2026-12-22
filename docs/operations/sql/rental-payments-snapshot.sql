-- Run identically before and after while business writes are paused.
-- Keep the output private. It includes receipt references in reversible HEX form.
SET TRANSACTION ISOLATION LEVEL REPEATABLE READ;
START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY;
SELECT 'count' AS record_kind, 'tenants' AS item, COUNT(*) AS value FROM tenants
UNION ALL SELECT 'count', 'businesses', COUNT(*) FROM businesses
UNION ALL SELECT 'count', 'stalls', COUNT(*) FROM stalls
UNION ALL SELECT 'count', 'assignments', COUNT(*) FROM stall_assignments
UNION ALL SELECT 'count', 'bills', COUNT(*) FROM rental_bills
UNION ALL SELECT 'count', 'payments', COUNT(*) FROM payments
UNION ALL SELECT 'count', 'allocations', COUNT(*) FROM payment_allocations
UNION ALL SELECT 'count', 'reversals', COUNT(*) FROM payment_reversals
UNION ALL SELECT 'amount', 'all_recorded', COALESCE(SUM(amount), 0) FROM payments
UNION ALL SELECT 'amount', 'effective_posted', COALESCE(SUM(p.amount),0)
    FROM payments p LEFT JOIN payment_reversals r ON r.payment_id=p.id
    WHERE p.status='posted' AND r.id IS NULL
UNION ALL SELECT 'amount', 'all_allocations', COALESCE(SUM(amount), 0) FROM payment_allocations
UNION ALL SELECT 'orphan', 'assignment_parent', COUNT(*)
    FROM stall_assignments a LEFT JOIN tenants t ON t.id=a.tenant_id
    LEFT JOIN stalls s ON s.id=a.stall_id LEFT JOIN businesses b ON b.id=a.business_id
    WHERE t.id IS NULL OR s.id IS NULL OR (a.business_id IS NOT NULL AND b.id IS NULL)
UNION ALL SELECT 'orphan', 'bill_parent', COUNT(*)
    FROM rental_bills b LEFT JOIN stall_assignments a ON a.id=b.stall_assignment_id
    LEFT JOIN tenants t ON t.id=b.tenant_id LEFT JOIN stalls s ON s.id=b.stall_id
    WHERE a.id IS NULL OR t.id IS NULL OR s.id IS NULL
UNION ALL SELECT 'orphan', 'payment_parent', COUNT(*)
    FROM payments p LEFT JOIN tenants t ON t.id=p.tenant_id
    LEFT JOIN users u ON u.id=p.recorded_by LEFT JOIN payments o ON o.id=p.replacement_of_id
    WHERE t.id IS NULL OR u.id IS NULL OR (p.replacement_of_id IS NOT NULL AND o.id IS NULL)
UNION ALL SELECT 'orphan', 'allocation_parent', COUNT(*)
    FROM payment_allocations a LEFT JOIN payments p ON p.id=a.payment_id
    LEFT JOIN rental_bills b ON b.id=a.rental_bill_id
    WHERE p.id IS NULL OR b.id IS NULL
UNION ALL SELECT 'orphan', 'reversal_parent', COUNT(*)
    FROM payment_reversals r LEFT JOIN payments p ON p.id=r.payment_id
    LEFT JOIN users u ON u.id=r.reversed_by WHERE p.id IS NULL OR u.id IS NULL
UNION ALL SELECT 'duplicate', 'payment_reference', COUNT(*)-COUNT(DISTINCT reference) FROM payments
UNION ALL SELECT 'duplicate', 'payment_submission', COUNT(*)-COUNT(DISTINCT idempotency_key) FROM payments
UNION ALL SELECT 'duplicate', 'payment_bill_allocation', COUNT(*)-COUNT(DISTINCT payment_id, rental_bill_id)
    FROM payment_allocations
ORDER BY record_kind,item;

SELECT 'tenant', id, SHA2(JSON_ARRAY(reference,name,status,deleted_at,created_at,updated_at),256)
FROM tenants ORDER BY id;
SELECT 'business', id, tenant_id, SHA2(JSON_ARRAY(name,status,created_at,updated_at),256)
FROM businesses ORDER BY id;
SELECT 'stall', id, SHA2(JSON_ARRAY(market_id,market_section_id,code,status,created_at,updated_at),256)
FROM stalls ORDER BY id;
SELECT 'assignment', id, tenant_id, stall_id, business_id,
       SHA2(JSON_ARRAY(active_stall_id,status,start_date,end_date,authorized_by,created_at,updated_at),256)
FROM stall_assignments ORDER BY id;
SELECT 'bill', id, stall_assignment_id, tenant_id, stall_id,
       SHA2(JSON_ARRAY(reference,period,due_date,amount,status,created_at,updated_at),256)
FROM rental_bills ORDER BY id;
SELECT 'payment', id, tenant_id, HEX(receipt_reference), amount,
       SHA2(JSON_ARRAY(reference,payment_date,method,active_receipt_reference,replacement_of_id,
                      idempotency_key,request_hash,status,reconciliation_status,recorded_by,
                      posted_by,posted_at,reconciled_by,reconciled_at,remarks,created_at,updated_at),256)
FROM payments ORDER BY id;
SELECT 'allocation', a.id, a.payment_id, a.rental_bill_id, b.stall_id, b.stall_assignment_id, a.amount, b.tenant_id
FROM payment_allocations a LEFT JOIN rental_bills b ON b.id=a.rental_bill_id ORDER BY a.id;
SELECT 'reversal', id, payment_id, SHA2(JSON_ARRAY(reason,reversed_by,created_at,updated_at),256)
FROM payment_reversals ORDER BY id;
COMMIT;
