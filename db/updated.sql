-- Run after schema.sql
BEGIN;

-- Room availability check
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

-- Message formatting helpers
CREATE OR REPLACE FUNCTION fmt_time12(p_time time) RETURNS text
LANGUAGE sql STABLE AS $$
  SELECT to_char(DATE '2000-01-01' + p_time, 'FMHH12:MI AM')
$$;

CREATE OR REPLACE FUNCTION fmt_slot(p_start time, p_end time) RETURNS text
LANGUAGE sql STABLE AS $$
  SELECT CASE
    WHEN to_char(DATE '2000-01-01' + p_start, 'AM') = to_char(DATE '2000-01-01' + p_end, 'AM')
      THEN to_char(DATE '2000-01-01' + p_start, 'FMHH12:MI') || ' – ' || fmt_time12(p_end)
    ELSE fmt_time12(p_start) || ' – ' || fmt_time12(p_end)
  END
$$;

CREATE OR REPLACE FUNCTION fmt_when(p_code text, p_date date, p_start time, p_end time) RETURNS text
LANGUAGE sql STABLE AS $$
  SELECT replace(p_code, '-', ' ') || ' on ' || to_char(p_date, 'Mon FMDD') || ', ' || fmt_slot(p_start, p_end)
$$;

CREATE OR REPLACE FUNCTION fmt_class(p_subject text, p_code text, p_day int, p_start time, p_end time) RETURNS text
LANGUAGE sql STABLE AS $$
  SELECT p_subject || ' (' || replace(p_code, '-', ' ') || ', '
      || (ARRAY['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'])[p_day] || ' '
      || fmt_time12(p_start) || ' - ' || fmt_time12(p_end) || ')'
$$;

-- Drop old function versions
DO $$
DECLARE f regprocedure;
BEGIN
  FOR f IN SELECT oid FROM pg_proc WHERE prokind = 'f' AND pronamespace = 'public'::regnamespace
           AND proname IN ('change_password', 'create_reservation', 'withdraw_reservation', 'president_cancel_reservation', 'decide_cancellation_report', 'save_class_schedule', 'delete_class_schedule', 'add_class_schedule', 'record_schedule_upload', 'add_section', 'submit_cancellation_report')
  LOOP
    EXECUTE 'DROP FUNCTION ' || f;
  END LOOP;
END $$;

-- Stored procedures for PHP
CREATE OR REPLACE PROCEDURE change_password(p_user_id users.user_id%TYPE, p_hash text)
LANGUAGE plpgsql AS $$
BEGIN
  UPDATE users SET password_hash = p_hash, must_change_password = FALSE
  WHERE user_id = p_user_id;
END $$;

CREATE OR REPLACE PROCEDURE create_reservation(
  p_user_id users.user_id%TYPE, p_room_code classrooms.code%TYPE, p_date date,
  p_start time, p_end time, p_subject text, p_purpose text
)
LANGUAGE plpgsql AS $$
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

  -- Cancelled classes are bookable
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

CREATE OR REPLACE PROCEDURE withdraw_reservation(
  p_reservation_id int, p_user_id users.user_id%TYPE, p_label text, p_now timestamp, INOUT p_result text DEFAULT NULL)
LANGUAGE plpgsql AS $$
DECLARE
  v_code    classrooms.code%TYPE;
  v_date    reservations.reservation_date%TYPE;
  v_start   reservations.start_time%TYPE;
  v_end     reservations.end_time%TYPE;
  v_section reservations.section_id%TYPE;
  v_when    text;
BEGIN
  UPDATE reservations r SET status = 'cancelled'
  FROM classrooms c
  WHERE c.classroom_id = r.classroom_id
    AND r.reservation_id = p_reservation_id AND r.user_id = p_user_id
    AND r.status IN ('pending', 'approved')
    AND (r.reservation_date + r.start_time) > p_now
  RETURNING c.code, r.reservation_date, r.start_time, r.end_time, r.section_id
  INTO v_code, v_date, v_start, v_end, v_section;
  IF NOT FOUND THEN p_result := NULL; RETURN; END IF;

  v_when := fmt_when(v_code, v_date, v_start, v_end);

  INSERT INTO notifications (user_id, message)
  VALUES (p_user_id, 'You withdraw your reservation for ' || v_when || '.');

  INSERT INTO notifications (user_id, message)
  SELECT user_id, p_label || ' withdraw the reservation for ' || v_when || '.'
  FROM users
  WHERE user_id <> p_user_id AND (role = 'admin' OR (section_id = v_section AND role = 'class_president'));

  p_result := 'Withdraw request for ' || replace(v_code, '-', ' ')
      || ' (' || to_char(v_date, 'Mon FMDD, YYYY') || ', ' || fmt_slot(v_start, v_end) || ').'; RETURN;
END $$;

CREATE OR REPLACE PROCEDURE president_cancel_reservation(
  p_reservation_id int, p_president users.user_id%TYPE, p_now timestamp, INOUT p_result text DEFAULT NULL)
LANGUAGE plpgsql AS $$
DECLARE
  v_section users.section_id%TYPE;
  v_rep     reservations.user_id%TYPE;
  v_code    classrooms.code%TYPE;
  v_date    reservations.reservation_date%TYPE;
  v_start   reservations.start_time%TYPE;
  v_end     reservations.end_time%TYPE;
  v_when    text;
BEGIN
  SELECT section_id INTO v_section FROM users WHERE user_id = p_president;

  UPDATE reservations r SET status = 'cancelled'
  FROM classrooms c
  WHERE c.classroom_id = r.classroom_id
    AND r.reservation_id = p_reservation_id AND r.section_id = v_section
    AND r.status = 'approved'
    AND (r.reservation_date + r.start_time) > p_now
  RETURNING r.user_id, c.code, r.reservation_date, r.start_time, r.end_time
  INTO v_rep, v_code, v_date, v_start, v_end;
  IF NOT FOUND THEN p_result := NULL; RETURN; END IF;

  v_when := fmt_when(v_code, v_date, v_start, v_end);

  INSERT INTO notifications (user_id, message)
  VALUES (v_rep, 'Your reservation for ' || v_when || ' was cancelled by your class president.');
  INSERT INTO notifications (user_id, message)
  VALUES (p_president, 'The reservation for ' || v_when || ' was cancelled by you.');
  INSERT INTO notifications (user_id, message)
  SELECT user_id, 'The reservation for ' || v_when || ' was cancelled by the class president.'
  FROM users WHERE role = 'admin';

  p_result := 'Reservation for ' || v_when || ' was cancelled.'; RETURN;
END $$;

-- Decide before class starts
DROP PROCEDURE IF EXISTS decide_cancellation_report(int, varchar, varchar, text);

CREATE OR REPLACE PROCEDURE decide_cancellation_report(
  p_report_id int, p_president users.user_id%TYPE, p_decision cancellation_reports.status%TYPE,
  p_now timestamp, INOUT p_result text DEFAULT NULL)
LANGUAGE plpgsql AS $$
DECLARE
  v_section  users.section_id%TYPE;
  v_reporter cancellation_reports.user_id%TYPE;
  v_date     cancellation_reports.class_date%TYPE;
  v_code     classrooms.code%TYPE;
  v_room     text;
  v_day      text;
BEGIN
  IF p_decision::text NOT IN ('confirmed', 'rejected') THEN
    RAISE EXCEPTION 'Invalid decision';
  END IF;

  SELECT section_id INTO v_section FROM users WHERE user_id = p_president;

  SELECT cr.user_id, cr.class_date, c.code INTO v_reporter, v_date, v_code
  FROM cancellation_reports cr
  JOIN class_schedules s ON s.schedule_id = cr.schedule_id
  JOIN classrooms c ON c.classroom_id = s.classroom_id
  WHERE cr.report_id = p_report_id AND cr.status = 'pending' AND s.section_id = v_section
    AND (cr.class_date + s.start_time) > p_now;
  IF NOT FOUND THEN p_result := NULL; RETURN; END IF;

  v_room := replace(v_code, '-', ' ');
  v_day  := to_char(v_date, 'Mon FMDD');

  UPDATE cancellation_reports
  SET status = p_decision, confirmed_by = p_president, decided_at = p_now
  WHERE report_id = p_report_id;

  INSERT INTO notifications (user_id, message)
  VALUES (v_reporter, 'Your cancellation report for ' || v_room || ' on ' || v_day
                      || ' was ' || p_decision::text || ' by your class president.');
  INSERT INTO activity_logs (user_id, action)
  VALUES (p_president, initcap(p_decision::text) || ' cancellation report #' || p_report_id
                       || ' (' || v_room || ', ' || v_day || ')');

  p_result := 'Report for ' || v_room || ' on ' || v_day || ' was ' || p_decision::text || '.'; RETURN;
END $$;

-- Expire undecided reports
CREATE OR REPLACE PROCEDURE expire_cancellation_reports(p_now timestamp)
LANGUAGE plpgsql AS $$
BEGIN
  WITH expired AS (
    UPDATE cancellation_reports cr
    SET status = 'expired', decided_at = p_now
    FROM class_schedules s
    WHERE s.schedule_id = cr.schedule_id AND cr.status = 'pending'
      AND (cr.class_date + s.start_time) <= p_now
    RETURNING cr.user_id, s.section_id, s.classroom_id, cr.class_date, s.start_time, s.end_time
  ), msgs AS (
    SELECT e.user_id, e.section_id, fmt_when(c.code, e.class_date, e.start_time, e.end_time) AS w
    FROM expired e JOIN classrooms c ON c.classroom_id = e.classroom_id
  ), to_rep AS (
    INSERT INTO notifications (user_id, message)
    SELECT user_id, left('Your cancellation report for ' || w || ' expired because it was not decided before the class started. The original schedule stays.', 255)
    FROM msgs
  )
  INSERT INTO notifications (user_id, message)
  SELECT u.user_id, left('The cancellation report for ' || m.w || ' expired because it was not decided before the class started.', 255)
  FROM msgs m JOIN users u ON u.section_id = m.section_id AND u.role = 'class_president' AND u.user_id <> m.user_id;
END $$;

-- Notify section and admins
CREATE OR REPLACE PROCEDURE notify_section_and_admins(p_section int, p_message text)
LANGUAGE plpgsql AS $$
BEGIN
  INSERT INTO notifications (user_id, message)
  SELECT user_id, left(p_message, 255)
  FROM users
  WHERE (section_id = p_section AND role IN ('class_rep', 'class_president')) OR role = 'admin';
END $$;

-- ID 0 adds class
CREATE OR REPLACE PROCEDURE save_class_schedule(
  p_schedule_id int, p_president users.user_id%TYPE, p_room_code classrooms.code%TYPE,
  p_day int, p_start time, p_end time, p_subject text, p_instructor text, p_semester text, INOUT p_result int DEFAULT NULL)
LANGUAGE plpgsql AS $$
DECLARE
  v_section      users.section_id%TYPE;
  v_section_name sections.name%TYPE;
  v_room         classrooms.classroom_id%TYPE;
  v_id           int;
  v_verb         text;
  v_what         text;
  v_old          record;
  v_changes      text;
BEGIN
  SELECT u.section_id, s.name INTO v_section, v_section_name
  FROM users u JOIN sections s ON s.section_id = u.section_id
  WHERE u.user_id = p_president;

  SELECT classroom_id INTO v_room FROM classrooms WHERE code = p_room_code;
  IF NOT FOUND THEN RAISE EXCEPTION 'Room not found'; END IF;

  IF p_schedule_id = 0 THEN
    INSERT INTO class_schedules (classroom_id, day_of_week, start_time, end_time, subject, instructor, semester, section_id)
    VALUES (v_room, p_day, p_start, p_end, p_subject, p_instructor, p_semester, v_section)
    RETURNING schedule_id INTO v_id;
    v_verb := 'added';
  ELSE
    -- Keep the old values to compare
    SELECT cs.*, c.code INTO v_old
    FROM class_schedules cs JOIN classrooms c ON c.classroom_id = cs.classroom_id
    WHERE cs.schedule_id = p_schedule_id AND cs.section_id = v_section;

    UPDATE class_schedules
    SET classroom_id = v_room, day_of_week = p_day, start_time = p_start, end_time = p_end,
        subject = p_subject, instructor = p_instructor, semester = p_semester
    WHERE schedule_id = p_schedule_id AND section_id = v_section;
    IF NOT FOUND THEN RAISE EXCEPTION 'Class not found in your section'; END IF;
    v_id := p_schedule_id;
    v_verb := 'updated';
  END IF;

  v_what := fmt_class(p_subject, p_room_code, p_day, p_start, p_end);
  IF v_verb = 'updated' THEN
    -- concat_ws skips unchanged (NULL) parts
    v_changes := concat_ws('; ',
      CASE WHEN v_old.subject IS DISTINCT FROM p_subject THEN 'Subject: ' || v_old.subject || ' → ' || p_subject END,
      CASE WHEN v_old.code IS DISTINCT FROM p_room_code THEN 'Room: ' || v_old.code || ' → ' || p_room_code END,
      CASE WHEN v_old.day_of_week IS DISTINCT FROM p_day THEN 'Day: '
        || (ARRAY['Mon','Tue','Wed','Thu','Fri','Sat','Sun'])[v_old.day_of_week] || ' → '
        || (ARRAY['Mon','Tue','Wed','Thu','Fri','Sat','Sun'])[p_day] END,
      CASE WHEN v_old.start_time IS DISTINCT FROM p_start OR v_old.end_time IS DISTINCT FROM p_end
        THEN 'Time: ' || fmt_slot(v_old.start_time, v_old.end_time) || ' → ' || fmt_slot(p_start, p_end) END,
      CASE WHEN v_old.instructor IS DISTINCT FROM p_instructor
        THEN 'Instructor: ' || coalesce(v_old.instructor, 'none') || ' → ' || coalesce(p_instructor, 'none') END,
      CASE WHEN v_old.semester IS DISTINCT FROM p_semester THEN 'Semester: ' || v_old.semester || ' → ' || p_semester END);
  END IF;

  INSERT INTO activity_logs (user_id, action)
  VALUES (p_president, left(initcap(v_verb) || ' class ' || v_what || ' of ' || v_section_name, 255));
  CALL notify_section_and_admins(v_section, v_section_name || ' class ' || v_verb || ': '
    || coalesce(p_subject || ' | ' || nullif(v_changes, ''), v_what));

  p_result := v_id; RETURN;
END $$;

CREATE OR REPLACE PROCEDURE delete_class_schedule(p_schedule_id int, p_president users.user_id%TYPE)
LANGUAGE plpgsql AS $$
DECLARE
  v_section      users.section_id%TYPE;
  v_section_name sections.name%TYPE;
  v_subject      class_schedules.subject%TYPE;
  v_code         classrooms.code%TYPE;
  v_day          class_schedules.day_of_week%TYPE;
  v_start        class_schedules.start_time%TYPE;
  v_end          class_schedules.end_time%TYPE;
  v_what         text;
BEGIN
  SELECT u.section_id, s.name INTO v_section, v_section_name
  FROM users u JOIN sections s ON s.section_id = u.section_id
  WHERE u.user_id = p_president;

  UPDATE class_schedules cs SET is_active = FALSE
  FROM classrooms c
  WHERE c.classroom_id = cs.classroom_id
    AND cs.schedule_id = p_schedule_id AND cs.section_id = v_section
  RETURNING cs.subject, c.code, cs.day_of_week, cs.start_time, cs.end_time
  INTO v_subject, v_code, v_day, v_start, v_end;
  IF NOT FOUND THEN RAISE EXCEPTION 'Class not found in your section'; END IF;

  v_what := fmt_class(v_subject, v_code, v_day, v_start, v_end);
  INSERT INTO activity_logs (user_id, action)
  VALUES (p_president, 'Deleted class ' || v_what || ' of ' || v_section_name);
  CALL notify_section_and_admins(v_section, v_section_name || ' class removed from the schedule: ' || v_what);
END $$;

-- Add one class to a section schedule
CREATE OR REPLACE PROCEDURE add_class_schedule(
  p_classroom_id classrooms.classroom_id%TYPE, p_section_id sections.section_id%TYPE,
  p_semester text, p_day int, p_start time, p_end time, p_subject text, p_instructor text, INOUT p_result text DEFAULT NULL)
LANGUAGE plpgsql AS $$
DECLARE
  v_msg      text;
  v_conflict text;
BEGIN
  INSERT INTO class_schedules (classroom_id, section_id, semester, day_of_week, start_time, end_time, subject, instructor)
  VALUES (p_classroom_id, p_section_id, p_semester, p_day, p_start, p_end, p_subject, p_instructor);
  p_result := ''; RETURN;
EXCEPTION WHEN OTHERS THEN
  GET STACKED DIAGNOSTICS v_msg = MESSAGE_TEXT;
  v_conflict := substring(v_msg from 'Schedule conflict: ([^\n]+)');
  IF v_conflict IS NULL THEN p_result := 'Could not save this class'; RETURN; END IF;
  p_result := upper(left(v_conflict, 1)) || substr(v_conflict, 2); RETURN;
END $$;

CREATE OR REPLACE PROCEDURE record_schedule_upload(
  p_user_id users.user_id%TYPE, p_section text, p_saved int, p_conflicts int
)
LANGUAGE plpgsql AS $$
DECLARE
  v_section users.section_id%TYPE;
BEGIN
  SELECT section_id INTO v_section FROM users WHERE user_id = p_user_id;

  INSERT INTO activity_logs (user_id, action)
  VALUES (p_user_id, 'Added ' || p_saved || ' class(es) to the ' || p_section || ' schedule');
  IF p_saved > 0 THEN
    CALL notify_section_and_admins(v_section, p_section || ' class added: ' || p_saved || ' class(es) added to the schedule.');
  END IF;
  IF p_conflicts > 0 THEN
    INSERT INTO notifications (user_id, message)
    VALUES (p_user_id, p_conflicts || ' class(es) in your schedule were not added because of conflicts.');
  END IF;
END $$;

CREATE OR REPLACE PROCEDURE add_section(p_name sections.name%TYPE)
LANGUAGE plpgsql AS $$
BEGIN
  INSERT INTO sections (name) VALUES (p_name) ON CONFLICT (name) DO NOTHING;
END $$;

CREATE OR REPLACE PROCEDURE submit_cancellation_report(
  p_schedule_id int, p_user_id users.user_id%TYPE, p_date date, p_reason text
) LANGUAGE plpgsql AS $$
BEGIN
  IF p_date < CURRENT_DATE THEN RAISE EXCEPTION 'Date is in the past'; END IF;
  IF NOT EXISTS (SELECT 1 FROM class_schedules s JOIN users u ON u.section_id = s.section_id
                 WHERE s.schedule_id = p_schedule_id AND s.is_active AND u.user_id = p_user_id
                   AND s.day_of_week = EXTRACT(ISODOW FROM p_date)) THEN
    RAISE EXCEPTION 'Class not found in your section';
  END IF;
  INSERT INTO cancellation_reports (schedule_id, user_id, class_date, reason, status)
  VALUES (p_schedule_id, p_user_id, p_date, left(p_reason, 255), 'pending');
END $$;

UPDATE users
SET password_hash = crypt('admin_1313', gen_salt('bf')),
    must_change_password = TRUE
WHERE user_id = 'AD-001-0';

COMMIT;