-- VACANSEE database. Run ONCE on an EMPTY database named vacansee, as postgres:
--   psql -U postgres -d vacansee -v ON_ERROR_STOP=1 -f schema.sql

SET client_encoding = 'UTF8';
BEGIN;  -- if anything fails, nothing is half-created

CREATE EXTENSION IF NOT EXISTS pgcrypto;    -- password hashes for test accounts
CREATE EXTENSION IF NOT EXISTS btree_gist;  -- used to block double booking

-- ========== TABLES ==========
CREATE TABLE sections (
  section_id  SERIAL PRIMARY KEY,
  name        VARCHAR(30) NOT NULL UNIQUE
);

CREATE TABLE users (
  user_id       VARCHAR(20)  PRIMARY KEY,
  full_name     VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          VARCHAR(20)  NOT NULL CHECK (role IN ('class_rep','class_president','admin')),
  section_id    INT REFERENCES sections,
  must_change_password BOOLEAN NOT NULL DEFAULT TRUE,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CHECK (role = 'admin' OR section_id IS NOT NULL),
  CHECK (user_id ~ (CASE role WHEN 'class_rep'       THEN '^REP-[0-9]{4}-ST-0$'
                              WHEN 'class_president' THEN '^PRES-[0-9]{4}-ST-0$'
                              ELSE '^AD-[0-9]{3}-0$' END))
);
CREATE UNIQUE INDEX one_officer_per_section ON users (section_id, role)
  WHERE role IN ('class_rep','class_president');

CREATE TABLE classrooms (
  classroom_id  SERIAL PRIMARY KEY,
  code          VARCHAR(10) NOT NULL UNIQUE CHECK (code ~ '^(NB|MB|CL)-[0-9]{3}$'),
  building_name VARCHAR(50) NOT NULL,
  floor         SMALLINT    NOT NULL CHECK (floor > 0)
);

CREATE TABLE class_schedules (
  schedule_id  SERIAL PRIMARY KEY,
  classroom_id INT NOT NULL REFERENCES classrooms,
  section_id   INT NOT NULL REFERENCES sections,
  semester     VARCHAR(30)  NOT NULL,
  day_of_week  SMALLINT     NOT NULL CHECK (day_of_week BETWEEN 1 AND 7), -- 1 = Monday
  start_time   TIME         NOT NULL,
  end_time     TIME         NOT NULL,
  subject      VARCHAR(100) NOT NULL,
  instructor   VARCHAR(100),
  is_active    BOOLEAN      NOT NULL DEFAULT TRUE,
  CHECK (end_time > start_time)
);

CREATE TABLE reservations (
  reservation_id   SERIAL PRIMARY KEY,
  user_id          VARCHAR(20) NOT NULL REFERENCES users,
  section_id       INT NOT NULL REFERENCES sections,
  classroom_id     INT NOT NULL REFERENCES classrooms,
  reservation_date DATE NOT NULL,
  start_time       TIME NOT NULL,
  end_time         TIME NOT NULL,
  subject          VARCHAR(100) NOT NULL,
  purpose          VARCHAR(255) NOT NULL,
  status           VARCHAR(10)  NOT NULL DEFAULT 'pending'
                   CHECK (status IN ('pending','approved','rejected','cancelled')),
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CHECK (end_time > start_time),
  EXCLUDE USING gist (
    classroom_id WITH =,
    tsrange(reservation_date + start_time, reservation_date + end_time) WITH &&
  ) WHERE (status IN ('pending','approved'))
);

CREATE TABLE cancellation_reports (
  report_id    SERIAL PRIMARY KEY,
  schedule_id  INT  NOT NULL REFERENCES class_schedules,
  class_date   DATE NOT NULL,
  user_id      VARCHAR(20) NOT NULL REFERENCES users,
  confirmed_by VARCHAR(20) REFERENCES users,
  reason       VARCHAR(255) NOT NULL,
  status       VARCHAR(10)  NOT NULL DEFAULT 'pending'
               CHECK (status IN ('pending','confirmed','rejected','expired')),
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at   TIMESTAMP
);
CREATE UNIQUE INDEX one_open_report ON cancellation_reports (schedule_id, class_date)
  WHERE status IN ('pending','confirmed');

CREATE TABLE notifications (
  notification_id SERIAL PRIMARY KEY,
  user_id    VARCHAR(20) NOT NULL REFERENCES users,
  message    VARCHAR(255) NOT NULL,
  is_read    BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE activity_logs (
  log_id     SERIAL PRIMARY KEY,
  user_id    VARCHAR(20) NOT NULL REFERENCES users,
  action     VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ========== TRIGGER: no overlapping classes ==========
CREATE FUNCTION check_schedule_overlap() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF NOT NEW.is_active THEN RETURN NEW; END IF;
  PERFORM pg_advisory_xact_lock(NEW.classroom_id);

  IF EXISTS (SELECT 1 FROM class_schedules s
             WHERE s.is_active AND s.schedule_id <> NEW.schedule_id
               AND s.semester = NEW.semester AND s.day_of_week = NEW.day_of_week
               AND (s.classroom_id = NEW.classroom_id OR s.section_id = NEW.section_id)
               AND s.start_time < NEW.end_time AND s.end_time > NEW.start_time) THEN
    RAISE EXCEPTION 'Schedule conflict: the room or section already has a class at that time';
  END IF;

  IF EXISTS (SELECT 1 FROM reservations r
             WHERE r.status = 'approved' AND r.classroom_id = NEW.classroom_id
               AND r.reservation_date >= CURRENT_DATE
               AND EXTRACT(ISODOW FROM r.reservation_date) = NEW.day_of_week
               AND r.start_time < NEW.end_time AND r.end_time > NEW.start_time) THEN
    RAISE EXCEPTION 'Schedule conflict: the room has an approved reservation at that time';
  END IF;
  RETURN NEW;
END $$;

CREATE TRIGGER trg_schedule_overlap BEFORE INSERT OR UPDATE ON class_schedules
FOR EACH ROW EXECUTE FUNCTION check_schedule_overlap();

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

-- ========== MESSAGE FORMATTING ==========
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

-- ========== STORED PROCEDURES CALLED BY PHP ==========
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

CREATE OR REPLACE PROCEDURE decide_cancellation_report(
  p_report_id int, p_president users.user_id%TYPE, p_decision cancellation_reports.status%TYPE, INOUT p_result text DEFAULT NULL)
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
  WHERE cr.report_id = p_report_id AND cr.status = 'pending' AND s.section_id = v_section;
  IF NOT FOUND THEN p_result := NULL; RETURN; END IF;

  v_room := replace(v_code, '-', ' ');
  v_day  := to_char(v_date, 'Mon FMDD');

  UPDATE cancellation_reports
  SET status = p_decision, confirmed_by = p_president, decided_at = CURRENT_TIMESTAMP
  WHERE report_id = p_report_id;

  INSERT INTO notifications (user_id, message)
  VALUES (v_reporter, 'Your cancellation report for ' || v_room || ' on ' || v_day
                      || ' was ' || p_decision::text || ' by your class president.');
  INSERT INTO activity_logs (user_id, action)
  VALUES (p_president, initcap(p_decision::text) || ' cancellation report #' || p_report_id
                       || ' (' || v_room || ', ' || v_day || ')');

  p_result := 'Report for ' || v_room || ' on ' || v_day || ' was ' || p_decision::text || '.'; RETURN;
END $$;

-- p_schedule_id = 0 adds a class; otherwise updates it.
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
    UPDATE class_schedules
    SET classroom_id = v_room, day_of_week = p_day, start_time = p_start, end_time = p_end,
        subject = p_subject, instructor = p_instructor, semester = p_semester
    WHERE schedule_id = p_schedule_id AND section_id = v_section;
    IF NOT FOUND THEN RAISE EXCEPTION 'Class not found in your section'; END IF;
    v_id := p_schedule_id;
    v_verb := 'updated';
  END IF;

  v_what := fmt_class(p_subject, p_room_code, p_day, p_start, p_end);
  INSERT INTO activity_logs (user_id, action)
  VALUES (p_president, initcap(v_verb) || ' class ' || v_what || ' of ' || v_section_name);
  INSERT INTO notifications (user_id, message)
  SELECT user_id, v_section_name || ' class ' || v_verb || ': ' || v_what
  FROM users WHERE section_id = v_section AND role = 'class_rep';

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
  INSERT INTO notifications (user_id, message)
  SELECT user_id, v_section_name || ' class removed from the schedule: ' || v_what
  FROM users WHERE section_id = v_section AND role = 'class_rep';
END $$;

-- CSV upload: returns '' when saved, otherwise why the class was skipped.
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
BEGIN
  INSERT INTO activity_logs (user_id, action)
  VALUES (p_user_id, 'Added ' || p_saved || ' class(es) to the ' || p_section || ' schedule');
  IF p_conflicts > 0 THEN
    INSERT INTO notifications (user_id, message)
    VALUES (p_user_id, p_conflicts || ' class(es) in your schedule upload were not added because of conflicts.');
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

-- ========== SEED DATA ==========
INSERT INTO sections (name) VALUES ('BSIT 3-1'), ('BSIT 3-2'), ('BSIT 2-1');

INSERT INTO classrooms (code, building_name, floor)
SELECT v.prefix || '-' || (v.floor * 100 + n), v.building, v.floor
FROM (VALUES
  ('NB','New Building',1,1,3), ('NB','New Building',2,1,7),
  ('NB','New Building',3,1,7), ('NB','New Building',4,1,7),
  ('MB','Main Building',1,1,4), ('MB','Main Building',2,1,3),
  ('CL','Computer Laboratory',2,5,7)
) AS v(prefix, building, floor, first_no, last_no),
LATERAL generate_series(v.first_no, v.last_no) AS n;

-- ========== DATABASE ROLES ==========
DO $$ BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'vacansee_app') THEN
    CREATE ROLE vacansee_app NOLOGIN;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'vacansee_viewer') THEN
    CREATE ROLE vacansee_viewer NOLOGIN;
  END IF;
  -- login used by PHP. Set its password afterwards: \password vacansee_web
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'vacansee_web') THEN
    CREATE ROLE vacansee_web LOGIN IN ROLE vacansee_app;
  END IF;
END $$;

REVOKE ALL ON ALL TABLES IN SCHEMA public FROM PUBLIC;
REVOKE ALL ON FUNCTION room_status(INT, DATE, TIME, TIME) FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO vacansee_app, vacansee_viewer;
GRANT SELECT, INSERT, UPDATE ON ALL TABLES IN SCHEMA public TO vacansee_app; -- no DELETE
GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO vacansee_app;
GRANT SELECT ON sections, classrooms, class_schedules TO vacansee_viewer;
GRANT EXECUTE ON FUNCTION room_status(INT, DATE, TIME, TIME) TO vacansee_app, vacansee_viewer;

-- ========== ACCOUNTS ==========
-- New section later:  SELECT * FROM create_section_accounts('BSIT 4-1');
CREATE FUNCTION create_section_accounts(p_section TEXT)
RETURNS TABLE (section TEXT, user_id TEXT, temp_password TEXT)
LANGUAGE plpgsql AS $$
#variable_conflict use_column
DECLARE
  v_section INT;
  v_role TEXT;
  v_code TEXT;
BEGIN
  v_code := lpad(substring(p_section FROM '([0-9]+)-[0-9]+$'), 2, '0')
         || lpad(substring(p_section FROM '[0-9]+-([0-9]+)$'), 2, '0');
  IF v_code IS NULL THEN RAISE EXCEPTION 'Section name must end like 3-1'; END IF;
  INSERT INTO sections (name) VALUES (p_section) ON CONFLICT (name) DO NOTHING;
  SELECT s.section_id INTO v_section FROM sections s WHERE s.name = p_section;

  FOREACH v_role IN ARRAY ARRAY['class_rep','class_president'] LOOP
    section := p_section;
    user_id := CASE v_role WHEN 'class_rep' THEN 'REP' ELSE 'PRES' END || '-' || v_code || '-ST-0';
    temp_password := encode(gen_random_bytes(5), 'hex');
    INSERT INTO users (user_id, full_name, password_hash, role, section_id)
    VALUES (user_id, p_section || ' ' || CASE v_role WHEN 'class_rep' THEN 'Representative' ELSE 'President' END,
            crypt(temp_password, gen_salt('bf')), v_role, v_section);
    RETURN NEXT;
  END LOOP;
END $$;
REVOKE ALL ON FUNCTION create_section_accounts(TEXT) FROM PUBLIC;

INSERT INTO users (user_id, full_name, password_hash, role)
VALUES ('AD-001-0', 'Administrator', crypt('admin_1313', gen_salt('bf')), 'admin');

DO $$ BEGIN
  PERFORM create_section_accounts(name) FROM sections ORDER BY section_id;
END $$;

-- Temporary passwords for development; changed at first login.
UPDATE users SET password_hash = crypt(CASE user_id
      WHEN 'PRES-0301-ST-0' THEN 'cpres_1313' ELSE 'crep_1313' END, gen_salt('bf'))
WHERE user_id IN ('PRES-0301-ST-0', 'REP-0301-ST-0');
UPDATE users SET full_name = 'Class Representative' WHERE user_id = 'REP-0301-ST-0';

COMMIT;

SELECT user_id, full_name, role, must_change_password FROM users ORDER BY user_id;