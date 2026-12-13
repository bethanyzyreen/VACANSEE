-- For a database you ALREADY have. Keeps your data. Run as postgres.
BEGIN;

-- ========== ROOM AVAILABILITY ==========
-- 'available', 'pending', 'unavailable' or 'cancelled' (class confirmed cancelled).
CREATE OR REPLACE FUNCTION room_status(p_room INT, p_date DATE, p_start TIME, p_end TIME)
RETURNS TEXT LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  WITH classes AS (
    SELECT EXISTS (SELECT 1 FROM cancellation_reports c
                   WHERE c.schedule_id = s.schedule_id AND c.class_date = p_date
                     AND c.status = 'confirmed') AS cancelled
    FROM class_schedules s
    WHERE s.is_active AND s.classroom_id = p_room
      AND s.day_of_week = EXTRACT(ISODOW FROM p_date)
      AND s.start_time < p_end AND s.end_time > p_start
  ), bookings AS (
    SELECT status FROM reservations
    WHERE classroom_id = p_room AND reservation_date = p_date
      AND status IN ('pending','approved')
      AND start_time < p_end AND end_time > p_start
  )
  SELECT CASE
    WHEN EXISTS (SELECT 1 FROM classes WHERE NOT cancelled)
      OR EXISTS (SELECT 1 FROM bookings WHERE status = 'approved') THEN 'unavailable'
    WHEN EXISTS (SELECT 1 FROM bookings) THEN 'pending'
    WHEN EXISTS (SELECT 1 FROM classes) THEN 'cancelled'
    ELSE 'available'
  END
$$;

CREATE OR REPLACE FUNCTION create_reservation(
  p_user_id users.user_id%TYPE, p_room_code classrooms.code%TYPE, p_date date,
  p_start time, p_end time, p_subject text, p_purpose text
) RETURNS void LANGUAGE plpgsql AS $$
DECLARE
  v_room         classrooms.classroom_id%TYPE;
  v_section      users.section_id%TYPE;
  v_section_name sections.name%TYPE;
  v_when         text;
BEGIN
  SELECT classroom_id INTO v_room FROM classrooms WHERE code = p_room_code;
  IF NOT FOUND THEN RAISE EXCEPTION 'Room not found'; END IF;

  SELECT u.section_id, s.name INTO v_section, v_section_name
  FROM users u LEFT JOIN sections s ON s.section_id = u.section_id
  WHERE u.user_id = p_user_id;
  IF NOT FOUND THEN RAISE EXCEPTION 'Account not found'; END IF;

  -- a room freed by a confirmed cancellation can be reserved too
  IF room_status(v_room, p_date, p_start, p_end) NOT IN ('available', 'cancelled') THEN
    RAISE EXCEPTION 'Room is no longer available at that time';
  END IF;

  INSERT INTO reservations (user_id, section_id, classroom_id, reservation_date, start_time, end_time, subject, purpose, status)
  VALUES (p_user_id, v_section, v_room, p_date, p_start, p_end, p_subject, p_purpose, 'approved');

  v_when := fmt_when(p_room_code, p_date, p_start, p_end);

  INSERT INTO notifications (user_id, message)
  VALUES (p_user_id, left('Your reservation for ' || v_when || ' was approved automatically.', 255));

  INSERT INTO notifications (user_id, message)
  SELECT user_id, left(v_section_name || ' reserved ' || v_when || ' (' || p_subject || ').', 255)
  FROM users
  WHERE user_id <> p_user_id AND (role = 'admin' OR (section_id = v_section AND role = 'class_president'));
END $$;

COMMIT;
