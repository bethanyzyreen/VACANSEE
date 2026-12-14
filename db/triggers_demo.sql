-- =====================================================================
-- VACANSEE | Requirement 6 demo: shows every trigger firing.
--   pgAdmin : Query Tool -> open this file -> press F5, then open the
--             "Messages" tab (next to "Data Output") to read the demo.
--   psql    : psql -U postgres -d vacansee -f triggers_demo.sql
--
-- Everything is rolled back at the end, so you can run it as many times
-- as you like without changing any data. It uses the real stored
-- procedures (create_reservation, withdraw_reservation).
-- =====================================================================
DO $demo$
DECLARE
  v_id  int;
  v_res text;
  r     record;
BEGIN
  BEGIN  -- inner block = a sub-transaction that is rolled back at the end
    PERFORM set_config('vacansee.user_id', 'REP-0301-ST-0', true);  -- who the audit log credits

    RAISE NOTICE '';
    RAISE NOTICE '=== 1. Create a reservation through the stored procedure ===';
    CALL create_reservation('REP-0301-ST-0', 'NB-101', CURRENT_DATE + 500,
                            '09:00', '10:30', 'Database Management Systems', 'Demo');
    SELECT max(reservation_id) INTO v_id FROM reservations WHERE user_id = 'REP-0301-ST-0';

    SELECT * INTO r FROM audit_log WHERE table_name = 'reservations' ORDER BY audit_id DESC LIMIT 1;
    RAISE NOTICE 'AUDIT TRIGGER   -> % on % #%, by %, status=%',
                 r.operation, r.table_name, r.record_id, r.changed_by, r.new_data ->> 'status';

    SELECT u.active_bookings AS b, u.booked_minutes AS m INTO r
    FROM room_usage_daily u JOIN classrooms c USING (classroom_id)
    WHERE c.code = 'NB-101' AND u.usage_date = CURRENT_DATE + 500;
    RAISE NOTICE 'USAGE TRIGGER   -> NB-101 on demo date: % booking(s), % minutes (expect 1 and 90)', r.b, r.m;

    RAISE NOTICE '';
    RAISE NOTICE '=== 2. Withdraw it (status approved -> cancelled) ===';
    CALL withdraw_reservation(v_id, 'REP-0301-ST-0', 'Class Representative', now()::timestamp, v_res);

    SELECT * INTO r FROM audit_log WHERE table_name = 'reservations' ORDER BY audit_id DESC LIMIT 1;
    RAISE NOTICE 'AUDIT TRIGGER   -> % : changed columns only: % -> %', r.operation, r.old_data, r.new_data;

    SELECT u.active_bookings AS b, u.booked_minutes AS m INTO r
    FROM room_usage_daily u JOIN classrooms c USING (classroom_id)
    WHERE c.code = 'NB-101' AND u.usage_date = CURRENT_DATE + 500;
    RAISE NOTICE 'USAGE TRIGGER   -> NB-101 on demo date: % booking(s), % minutes (expect 0 and 0)', r.b, r.m;

    RAISE NOTICE '';
    RAISE NOTICE '=== 3. Validation trigger blocks bad data ===';

    BEGIN
      UPDATE reservations SET status = 'approved' WHERE reservation_id = v_id;
      RAISE NOTICE 'a) NOT BLOCKED (unexpected)';
    EXCEPTION WHEN check_violation THEN
      RAISE NOTICE 'a) reopen a cancelled reservation  -> BLOCKED: %', SQLERRM;
    END;

    BEGIN
      INSERT INTO reservations (user_id, section_id, classroom_id, reservation_date, start_time, end_time, subject, purpose, status)
      SELECT 'REP-0301-ST-0', section_id, 1, CURRENT_DATE + 501, '07:00', '12:00', 'Demo', 'Too long', 'approved'
      FROM users WHERE user_id = 'REP-0301-ST-0';
      RAISE NOTICE 'b) NOT BLOCKED (unexpected)';
    EXCEPTION WHEN check_violation THEN
      RAISE NOTICE 'b) 5-hour reservation              -> BLOCKED: %', SQLERRM;
    END;

    BEGIN
      INSERT INTO reservations (user_id, section_id, classroom_id, reservation_date, start_time, end_time, subject, purpose, status)
      SELECT 'REP-0301-ST-0', section_id, 1, CURRENT_DATE - 3, '07:00', '08:00', 'Demo', 'Past', 'approved'
      FROM users WHERE user_id = 'REP-0301-ST-0';
      RAISE NOTICE 'c) NOT BLOCKED (unexpected)';
    EXCEPTION WHEN check_violation THEN
      RAISE NOTICE 'c) active booking in the past      -> BLOCKED: %', SQLERRM;
    END;

    BEGIN
      INSERT INTO reservations (user_id, section_id, classroom_id, reservation_date, start_time, end_time, subject, purpose, status)
      VALUES ('REP-0301-ST-0', 2, 1, CURRENT_DATE + 502, '07:00', '08:00', 'Demo', 'Wrong section', 'approved');
      RAISE NOTICE 'd) NOT BLOCKED (unexpected)';
    EXCEPTION WHEN check_violation THEN
      RAISE NOTICE 'd) section not owned by the user   -> BLOCKED: %', SQLERRM;
    END;

    RAISE NOTICE '';
    RAISE NOTICE '=== 4. audit_log rows written during this demo ===';
    FOR r IN SELECT audit_id, table_name, operation, record_id, changed_by
             FROM audit_log ORDER BY audit_id DESC LIMIT 5 LOOP
      RAISE NOTICE '#% % % record % by %', r.audit_id, r.operation, r.table_name, r.record_id, r.changed_by;
    END LOOP;

    RAISE EXCEPTION 'demo_rollback';        -- undo everything done above
  EXCEPTION WHEN raise_exception THEN
    IF SQLERRM <> 'demo_rollback' THEN RAISE; END IF;   -- a real error: do not hide it
    RAISE NOTICE '';
    RAISE NOTICE 'Demo finished. All demo changes were rolled back.';
  END;
END $demo$;