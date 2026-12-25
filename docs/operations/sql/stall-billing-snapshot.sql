-- Capture from the approved schema before migration, after migration and after category mapping.
-- Run with financial writes paused. Compare output files outside the web root.
SELECT 'stalls', COUNT(*), MIN(id), MAX(id) FROM stalls;
SELECT 'stall_categories', COUNT(*), MIN(id), MAX(id) FROM stall_categories;
SELECT 'businesses', COUNT(*), MIN(id), MAX(id) FROM businesses;
SELECT 'assignments', COUNT(*), MIN(id), MAX(id) FROM stall_assignments;
SELECT 'agreements', COUNT(*), COALESCE(SUM(monthly_amount), 0) FROM rental_agreements;
SELECT 'assessment', purpose, COUNT(*), COALESCE(SUM(total_monthly_rental_cusa), 0)
FROM rental_assessments GROUP BY purpose ORDER BY purpose;
SELECT 'bills', status, COUNT(*), COALESCE(SUM(amount), 0) FROM rental_bills GROUP BY status ORDER BY status;
SELECT 'bill_items', COUNT(*), COALESCE(SUM(amount), 0) FROM rental_bill_items;
SELECT 'billing_adjustments', COUNT(*), COALESCE(SUM(amount), 0) FROM billing_adjustments;
SELECT 'payments', status, COUNT(*), COALESCE(SUM(amount), 0) FROM payments GROUP BY status ORDER BY status;
SELECT 'payment_details', payment_type, COUNT(*) FROM payment_details GROUP BY payment_type ORDER BY payment_type;
SELECT 'payment_allocations', COUNT(*), COALESCE(SUM(amount), 0) FROM payment_allocations;
SELECT 'payment_reversals', COUNT(*), COALESCE(SUM(p.amount), 0)
FROM payment_reversals r JOIN payments p ON p.id = r.payment_id;
SELECT 'posted_balances', COUNT(*), COALESCE(SUM(b.amount + COALESCE(ad.correction, 0) - COALESCE(pa.paid, 0)), 0)
FROM rental_bills b
LEFT JOIN (SELECT rental_bill_id, SUM(amount) AS correction FROM billing_adjustments GROUP BY rental_bill_id) ad ON ad.rental_bill_id = b.id
LEFT JOIN (
    SELECT a.rental_bill_id, SUM(a.amount) AS paid
    FROM payment_allocations a JOIN payments p ON p.id = a.payment_id
    LEFT JOIN payment_reversals r ON r.payment_id = p.id
    WHERE p.status = 'posted' AND r.payment_id IS NULL GROUP BY a.rental_bill_id
) pa ON pa.rental_bill_id = b.id
WHERE b.status = 'posted';
SELECT 'overrides', status, COUNT(*) FROM rental_overrides GROUP BY status ORDER BY status;
SELECT 'lease_contracts', status, COUNT(*) FROM lease_contracts GROUP BY status ORDER BY status;
