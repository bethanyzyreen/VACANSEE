
SELECT (SELECT count(*) FROM reservations WHERE status IN ('pending','approved')) AS active_in_reservations,
       (SELECT sum(active_bookings) FROM room_usage_daily)                      AS active_in_usage_table;

SELECT tgname AS trigger, tgrelid::regclass AS "table", tgenabled AS enabled
FROM pg_trigger WHERE NOT tgisinternal ORDER BY tgrelid::regclass::text, tgname;

SELECT audit_id, table_name, operation, record_id, changed_by, changed_at
FROM audit_log ORDER BY audit_id DESC LIMIT 10;
