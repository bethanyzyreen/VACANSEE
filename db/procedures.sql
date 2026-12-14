-- stored procedures every insert update
-- after functions sql then roles

SET client_encoding = 'UTF8';
BEGIN;

-- normalize php password hashes
UPDATE users SET password_hash = '$2a$' || substr(password_hash, 5) WHERE password_hash LIKE '$2y$%';

-- verify signed in caller
CREATE OR REPLACE FUNCTION fn_check_user(p_user_id text, p_role text DEFAULT NULL) RETURNS int
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
  v_role    users.role%TYPE;
  v_section users.section_id%TYPE;
BEGIN
  IF p_user_id IS DISTINCT FROM current_setting('vacansee.user_id', true) THEN
    RAISE EXCEPTION 'You can only act on your own account' USING ERRCODE = 'insufficient_privilege';
  END IF;
  SELECT role, section_id INTO v_role, v_section FROM users WHERE user_id = p_user_id;
  IF NOT FOUND OR (p_role IS NOT NULL AND v_role <> p_role) THEN
    RAISE EXCEPTION 'This account is not allowed to do that' USING ERRCODE = 'insufficient_privilege';
  END IF;
  RETURN v_section;
END $$;

-- notify section officers
CREATE OR REPLACE PROCEDURE sp_notify_section(IN p_section_id int, IN p_message text)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
  INSERT INTO notifications (user_id, message)
  SELECT user_id, left(p_message, 255) FROM users
  WHERE section_id = p_section_id OR role = 'admin';
END $$;

-- accounts database logic
CREATE OR REPLACE PROCEDURE sp_change_password(IN p_user_id text, IN p_hash text)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
  PERFORM fn_check_user(p_user_id);
  IF p_hash IS NULL OR length(p_hash) < 30 THEN
    RAISE EXCEPTION 'Invalid password hash';
  END IF;

  UPDATE users SET password_hash = regexp_replace(p_hash, '^\$2y\$', '$2a$'), must_change_password = FALSE
  WHERE user_id = p_user_id;
  INSERT INTO activity_logs (user_id, action) VALUES (p_user_id, 'Changed account password');
END $$;

-- reservations database logic
CREATE OR REPLACE PROCEDURE sp_create_reservation(
  IN p_user_id text, IN p_room_code text, IN p_date date, IN p_start time, IN p_end time,
  IN p_subject text, IN p_purpose text)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
  v_section int;
  v_room    int;
  v_name    sections.name%TYPE;
  v_when    text;
BEGIN
  v_section := fn_check_user(p_user_id, 'class_rep');
  IF p_date IS NULL OR p_start IS NULL OR p_end IS NULL OR p_end <= p_start THEN
    RAISE EXCEPTION 'Enter a date and an end time later than the start time';
  END IF;
  IF p_date < fn_now()::date THEN
    RAISE EXCEPTION 'The reservation date is in the past';
  END IF;
  IF p_end - p_start > INTERVAL '4 hours' THEN
    RAISE EXCEPTION 'A reservation cannot be longer than 4 hours';
  END IF;
  IF trim(coalesce(p_subject, '')) = '' OR trim(coalesce(p_purpose, '')) = '' THEN
    RAISE EXCEPTION 'Subject and purpose are required';
  END IF;

  SELECT classroom_id INTO v_room FROM classrooms WHERE code = p_room_code;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Room not found';
  END IF;
  IF room_status(v_room, p_date, p_start, p_end) NOT IN ('available', 'cancelled') THEN
    RAISE EXCEPTION 'Room is not available at that time' USING ERRCODE = 'exclusion_violation';
  END IF;

  INSERT INTO reservations (user_id, section_id, classroom_id, reservation_date, start_time, end_time,
                            subject, purpose, status)
  VALUES (p_user_id, v_section, v_room, p_date, p_start, p_end, trim(p_subject), trim(p_purpose), 'approved');

  SELECT name INTO v_name FROM sections WHERE section_id = v_section;
  v_when := fmt_when(p_room_code, p_date, p_start, p_end);
  INSERT INTO notifications (user_id, message)
  VALUES (p_user_id, left('Your reservation for ' || v_when || ' was approved automatically.', 255));
  INSERT INTO notifications (user_id, message)
  SELECT user_id, left(v_name || ' reserved ' || v_when || ' (' || p_subject || ').', 255) FROM users
  WHERE user_id <> p_user_id AND (role = 'admin' OR (section_id = v_section AND role = 'class_president'));
EXCEPTION
-- two people booking same slot
  WHEN exclusion_violation THEN
    RAISE EXCEPTION 'Someone just reserved this room at that time' USING ERRCODE = 'exclusion_violation';
END $$;

CREATE OR REPLACE PROCEDURE sp_withdraw_reservation(
  IN p_reservation_id int, IN p_user_id text, INOUT p_result text DEFAULT NULL)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
  v_section int;
  v_name    sections.name%TYPE;
  v_res     reservations%ROWTYPE;
  v_code    classrooms.code%TYPE;
  v_when    text;
BEGIN
  v_section := fn_check_user(p_user_id, 'class_rep');

  UPDATE reservations SET status = 'cancelled'
  WHERE reservation_id = p_reservation_id AND user_id = p_user_id
    AND status IN ('pending', 'approved') AND (reservation_date + start_time) > fn_now()
  RETURNING * INTO v_res;
  IF NOT FOUND THEN
    p_result := NULL;
    RETURN;
  END IF;

  SELECT code INTO v_code FROM classrooms WHERE classroom_id = v_res.classroom_id;
  SELECT name INTO v_name FROM sections WHERE section_id = v_section;
  v_when := fmt_when(v_code, v_res.reservation_date, v_res.start_time, v_res.end_time);
  INSERT INTO notifications (user_id, message)
  VALUES (p_user_id, 'You withdraw your reservation for ' || v_when || '.');
  INSERT INTO notifications (user_id, message)
  SELECT user_id, left('Class Rep · ' || v_name || ' withdraw the reservation for ' || v_when || '.', 255) FROM users
  WHERE user_id <> p_user_id AND (role = 'admin' OR (section_id = v_section AND role = 'class_president'));

  p_result := 'Withdraw request for ' || replace(v_code, '-', ' ') || ' ('
    || to_char(v_res.reservation_date, 'Mon FMDD, YYYY') || ', ' || fmt_slot(v_res.start_time, v_res.end_time) || ').';
END $$;

-- real delete past closed reservations
CREATE OR REPLACE PROCEDURE sp_delete_reservation(IN p_reservation_id int, IN p_admin text)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
  PERFORM fn_check_user(p_admin, 'admin');

  DELETE FROM reservations
  WHERE reservation_id = p_reservation_id
    AND (status IN ('cancelled', 'rejected') OR reservation_date < fn_now()::date);
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Only an existing past or closed reservation can be deleted';
  END IF;

  INSERT INTO activity_logs (user_id, action) VALUES (p_admin, 'Deleted reservation #' || p_reservation_id);
END $$;

-- cancellation reports database
CREATE OR REPLACE PROCEDURE sp_submit_cancellation_report(
  IN p_schedule_id int, IN p_user_id text, IN p_date date, IN p_reason text,
  INOUT p_result text DEFAULT NULL)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
  v_section int;
  v_name    sections.name%TYPE;
  v_class   class_schedules%ROWTYPE;
  v_code    classrooms.code%TYPE;
  v_when    text;
BEGIN
  v_section := fn_check_user(p_user_id, 'class_rep');

  SELECT * INTO v_class FROM class_schedules
  WHERE schedule_id = p_schedule_id AND section_id = v_section AND is_active
    AND day_of_week = EXTRACT(ISODOW FROM p_date);
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Class not found in your section';
  END IF;
  IF (p_date + v_class.start_time) <= fn_now() THEN
    RAISE EXCEPTION 'You can only report a cancellation before the class starts';
  END IF;

  INSERT INTO cancellation_reports (schedule_id, class_date, user_id, reason)
  VALUES (p_schedule_id, p_date, p_user_id, coalesce(nullif(left(trim(p_reason), 255), ''), 'No reason given'));

  SELECT code INTO v_code FROM classrooms WHERE classroom_id = v_class.classroom_id;
  SELECT name INTO v_name FROM sections WHERE section_id = v_section;
  v_when := fmt_when(v_code, p_date, v_class.start_time, v_class.end_time);
  CALL sp_notify_section(v_section, v_name || ' sent a cancellation report for ' || v_when
    || '. Waiting for the class president to confirm or reject it before the class starts.');
  INSERT INTO activity_logs (user_id, action)
  VALUES (p_user_id, left('Submitted cancellation report (' || v_name || ', ' || v_when || ')', 255));
  p_result := v_when;
EXCEPTION
  WHEN unique_violation THEN
    RAISE EXCEPTION 'A report for this class on that date already exists' USING ERRCODE = 'unique_violation';
END $$;

CREATE OR REPLACE PROCEDURE sp_decide_cancellation_report(
  IN p_report_id int, IN p_president text, IN p_decision text, INOUT p_result text DEFAULT NULL)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
  v_section  int;
  v_reporter cancellation_reports.user_id%TYPE;
  v_date     date;
  v_code     classrooms.code%TYPE;
  v_what     text;
BEGIN
  v_section := fn_check_user(p_president, 'class_president');
  IF p_decision NOT IN ('confirmed', 'rejected') THEN
    RAISE EXCEPTION 'Invalid decision';
  END IF;

  UPDATE cancellation_reports cr
  SET status = p_decision, confirmed_by = p_president, decided_at = fn_now()
  FROM class_schedules s JOIN classrooms c ON c.classroom_id = s.classroom_id
  WHERE s.schedule_id = cr.schedule_id AND cr.report_id = p_report_id AND cr.status = 'pending'
    AND s.section_id = v_section AND (cr.class_date + s.start_time) > fn_now()
  RETURNING cr.user_id, cr.class_date, c.code INTO v_reporter, v_date, v_code;
  IF NOT FOUND THEN
    p_result := NULL;
    RETURN;
  END IF;

  v_what := replace(v_code, '-', ' ') || ' on ' || to_char(v_date, 'Mon FMDD');
  INSERT INTO notifications (user_id, message)
  VALUES (v_reporter, 'Your cancellation report for ' || v_what || ' was ' || p_decision || ' by your class president.');
  INSERT INTO activity_logs (user_id, action)
  VALUES (p_president, initcap(p_decision) || ' cancellation report #' || p_report_id || ' (' || v_what || ')');
  p_result := 'Report for ' || v_what || ' was ' || p_decision || '.';
END $$;

-- close reports that were not
CREATE OR REPLACE PROCEDURE sp_expire_cancellation_reports()
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
  WITH expired AS (
    UPDATE cancellation_reports cr SET status = 'expired', decided_at = fn_now()
    FROM class_schedules s JOIN classrooms c ON c.classroom_id = s.classroom_id
    WHERE s.schedule_id = cr.schedule_id AND cr.status = 'pending' AND (cr.class_date + s.start_time) <= fn_now()
    RETURNING cr.user_id, s.section_id, fmt_when(c.code, cr.class_date, s.start_time, s.end_time) AS w
  )
  INSERT INTO notifications (user_id, message)
  SELECT u.user_id, left('The cancellation report for ' || e.w
         || ' expired because it was not decided before the class started. The original schedule stays.', 255)
  FROM expired e
  JOIN users u ON u.user_id = e.user_id OR (u.section_id = e.section_id AND u.role = 'class_president');
END $$;

-- class schedules database
-- id 0 adds class any
CREATE OR REPLACE PROCEDURE sp_save_class_schedule(
  IN p_schedule_id int, IN p_president text, IN p_room_code text, IN p_day int, IN p_start time,
  IN p_end time, IN p_subject text, IN p_instructor text, IN p_semester text, INOUT p_result int DEFAULT NULL)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
  v_section int;
  v_name    sections.name%TYPE;
  v_room    int;
  v_old     record;
  v_message text;
  v_days    text[] := ARRAY['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
BEGIN
  v_section := fn_check_user(p_president, 'class_president');
  IF p_day IS NULL OR p_day NOT BETWEEN 1 AND 7 THEN
    RAISE EXCEPTION 'Choose a valid day';
  END IF;
  IF p_start IS NULL OR p_end IS NULL OR p_end - p_start NOT BETWEEN INTERVAL '1 hour' AND INTERVAL '5 hours' THEN
    RAISE EXCEPTION 'A class must be between 1 and 5 hours long';
  END IF;
  IF trim(coalesce(p_subject, '')) = '' OR trim(coalesce(p_semester, '')) = '' THEN
    RAISE EXCEPTION 'Subject and semester are required';
  END IF;

  SELECT classroom_id INTO v_room FROM classrooms WHERE code = p_room_code;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Room not found';
  END IF;
  SELECT name INTO v_name FROM sections WHERE section_id = v_section;

  IF p_schedule_id = 0 THEN
    INSERT INTO class_schedules (classroom_id, section_id, day_of_week, start_time, end_time, subject, instructor, semester)
    VALUES (v_room, v_section, p_day, p_start, p_end, trim(p_subject), p_instructor, p_semester)
    RETURNING schedule_id INTO p_result;
    v_message := 'Added class ' || fmt_class(p_subject, p_room_code, p_day, p_start, p_end);
  ELSE
    SELECT s.*, c.code INTO v_old
    FROM class_schedules s JOIN classrooms c ON c.classroom_id = s.classroom_id
    WHERE s.schedule_id = p_schedule_id AND s.section_id = v_section AND s.is_active;
    IF NOT FOUND THEN
      RAISE EXCEPTION 'Class not found in your section';
    END IF;

    UPDATE class_schedules
    SET classroom_id = v_room, day_of_week = p_day, start_time = p_start, end_time = p_end,
        subject = trim(p_subject), instructor = p_instructor, semester = p_semester
    WHERE schedule_id = p_schedule_id;
    p_result := p_schedule_id;

-- list what changed concat ws
    v_message := 'Updated class ' || p_subject || ' | ' || concat_ws('; ',
      CASE WHEN v_old.subject <> p_subject THEN 'Subject: ' || v_old.subject || ' → ' || p_subject END,
      CASE WHEN v_old.code <> p_room_code THEN 'Room: ' || v_old.code || ' → ' || p_room_code END,
      CASE WHEN v_old.day_of_week <> p_day THEN 'Day: ' || v_days[v_old.day_of_week] || ' → ' || v_days[p_day] END,
      CASE WHEN (v_old.start_time, v_old.end_time) <> (p_start, p_end)
        THEN 'Time: ' || fmt_slot(v_old.start_time, v_old.end_time) || ' → ' || fmt_slot(p_start, p_end) END,
      CASE WHEN v_old.instructor IS DISTINCT FROM p_instructor
        THEN 'Instructor: ' || coalesce(nullif(v_old.instructor, ''), 'none') || ' → ' || coalesce(nullif(p_instructor, ''), 'none') END);
  END IF;

  INSERT INTO activity_logs (user_id, action) VALUES (p_president, left(v_message || ' of ' || v_name, 255));
-- notifications page looks words class
  CALL sp_notify_section(v_section, v_name || ' class '
    || CASE WHEN p_schedule_id = 0 THEN 'added: ' ELSE 'updated: ' END
    || regexp_replace(v_message, '^(Added|Updated) class ', ''));
END $$;

-- soft delete row stays history
CREATE OR REPLACE PROCEDURE sp_delete_class_schedule(IN p_schedule_id int, IN p_president text)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
  v_section int;
  v_name    sections.name%TYPE;
  v_class   class_schedules%ROWTYPE;
  v_what    text;
BEGIN
  v_section := fn_check_user(p_president, 'class_president');

  UPDATE class_schedules SET is_active = FALSE
  WHERE schedule_id = p_schedule_id AND section_id = v_section AND is_active
  RETURNING * INTO v_class;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Class not found in your section';
  END IF;

  UPDATE cancellation_reports SET status = 'expired', decided_at = fn_now()
  WHERE schedule_id = p_schedule_id AND status = 'pending';

  SELECT name INTO v_name FROM sections WHERE section_id = v_section;
  SELECT fmt_class(v_class.subject, code, v_class.day_of_week, v_class.start_time, v_class.end_time)
  INTO v_what FROM classrooms WHERE classroom_id = v_class.classroom_id;
  INSERT INTO activity_logs (user_id, action)
  VALUES (p_president, left('Deleted class ' || v_what || ' of ' || v_name, 255));
  CALL sp_notify_section(v_section, v_name || ' class removed from the schedule: ' || v_what);
END $$;

-- president adds one class returns
CREATE OR REPLACE PROCEDURE sp_add_my_class_schedule(
  IN p_president text, IN p_room_code text, IN p_semester text, IN p_day int, IN p_start time,
  IN p_end time, IN p_subject text, IN p_instructor text, INOUT p_result text DEFAULT NULL)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
  v_section int;
  v_room    int;
BEGIN
  v_section := fn_check_user(p_president, 'class_president');
  SELECT classroom_id INTO v_room FROM classrooms WHERE code = p_room_code;
  IF NOT FOUND THEN
    p_result := 'Room not found';
    RETURN;
  END IF;
  IF p_end - p_start NOT BETWEEN INTERVAL '1 hour' AND INTERVAL '5 hours' THEN
    p_result := 'A class must be between 1 and 5 hours long';
    RETURN;
  END IF;

  INSERT INTO class_schedules (classroom_id, section_id, semester, day_of_week, start_time, end_time, subject, instructor)
  VALUES (v_room, v_section, p_semester, p_day, p_start, p_end, trim(p_subject), p_instructor);
  p_result := '';
EXCEPTION
-- raise exception overlap trigger
  WHEN raise_exception THEN p_result := SQLERRM;
  WHEN check_violation OR not_null_violation THEN p_result := 'Could not save this class';
END $$;

-- log announce finished multi class
CREATE OR REPLACE PROCEDURE sp_record_schedule_upload(IN p_president text, IN p_saved int)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
  v_section int;
  v_name    sections.name%TYPE;
BEGIN
  v_section := fn_check_user(p_president, 'class_president');
  IF p_saved IS NULL OR p_saved < 1 THEN
    RAISE EXCEPTION 'Nothing was saved';
  END IF;

  SELECT name INTO v_name FROM sections WHERE section_id = v_section;
  INSERT INTO activity_logs (user_id, action)
  VALUES (p_president, 'Added ' || p_saved || ' class(es) to the ' || v_name || ' schedule');
  CALL sp_notify_section(v_section, v_name || ' class added: ' || p_saved || ' class(es) added to the schedule.');
END $$;

CREATE OR REPLACE PROCEDURE sp_add_classroom(IN p_user_id text, IN p_code text, IN p_building text, IN p_floor int)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
  PERFORM fn_check_user(p_user_id, 'class_president');
  IF trim(coalesce(p_building, '')) = '' THEN
    RAISE EXCEPTION 'Building name is required';
  END IF;

  INSERT INTO classrooms (code, building_name, floor) VALUES (p_code, trim(p_building), p_floor);
  INSERT INTO activity_logs (user_id, action) VALUES (p_user_id, 'Added classroom ' || p_code);
EXCEPTION
  WHEN unique_violation THEN
    RAISE EXCEPTION 'Room % already exists', p_code;
  WHEN check_violation THEN
    RAISE EXCEPTION 'Room code must look like NB-101, MB-101 or CL-201';
END $$;

-- seeding database logic
CREATE OR REPLACE PROCEDURE sp_add_section(IN p_name text)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
  IF p_name IS NULL OR p_name !~ '^[A-Za-z-]+ [0-9]+-[0-9]+$' THEN
    RAISE EXCEPTION 'Section name must look like BSIT 3-1';
  END IF;
  INSERT INTO sections (name) VALUES (p_name) ON CONFLICT (name) DO NOTHING;
END $$;

CREATE OR REPLACE PROCEDURE sp_add_class_schedule(
  IN p_classroom_id int, IN p_section_id int, IN p_semester text, IN p_day int, IN p_start time,
  IN p_end time, IN p_subject text, IN p_instructor text, INOUT p_result text DEFAULT NULL)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
  INSERT INTO class_schedules (classroom_id, section_id, semester, day_of_week, start_time, end_time, subject, instructor)
  VALUES (p_classroom_id, p_section_id, p_semester, p_day, p_start, p_end, p_subject, p_instructor);
  p_result := '';
EXCEPTION
  WHEN raise_exception THEN p_result := SQLERRM;
  WHEN check_violation OR not_null_violation OR foreign_key_violation THEN p_result := 'Could not save this class';
END $$;

COMMIT;
