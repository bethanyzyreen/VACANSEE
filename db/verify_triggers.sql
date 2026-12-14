-- =====================================================================
-- VACANSEE | Verification of the triggers (requirement 6)
-- Run AFTER triggers.sql. In pgAdmin, highlight one query at a time and
-- press F5 (pgAdmin only shows the last result of a script).
-- =====================================================================

-- A) The summary table matches the real data (both numbers must be equal)
SELECT (SELECT count(*) FROM reservations WHERE status IN ('pending','approved')) AS active_in_reservations,
       (SELECT sum(active_bookings) FROM room_usage_daily)                      AS active_in_usage_table;

-- B) All triggers are installed and enabled ('O' = enabled)
SELECT tgname AS trigger, tgrelid::regclass AS "table", tgenabled AS enabled
FROM pg_trigger WHERE NOT tgisinternal ORDER BY tgrelid::regclass::text, tgname;

-- C) Latest audit entries (empty until a reservation changes after the
--    triggers were created; the demo rolls its own rows back)
SELECT audit_id, table_name, operation, record_id, changed_by, changed_at
FROM audit_log ORDER BY audit_id DESC LIMIT 10;