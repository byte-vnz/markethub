-- Run against the approved schema in its maintenance window.
SELECT VERSION() AS server_version, DATABASE() AS inspected_schema;
SHOW CREATE TABLE payments;
SHOW CREATE TABLE payment_allocations;
SHOW CREATE TABLE rental_bills;
SHOW CREATE TABLE stall_assignments;
SHOW INDEX FROM payments;
SELECT TABLE_NAME, ENGINE, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH
FROM INFORMATION_SCHEMA.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('tenants','businesses','stalls','stall_assignments','rental_bills','payments',
                     'payment_allocations','payment_reversals','payment_details')
ORDER BY TABLE_NAME;
