-- VACANSEE database (tables, trigger, seed data, roles, accounts).

SET client_encoding = 'UTF8';
BEGIN;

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
GRANT USAGE ON SCHEMA public TO vacansee_app, vacansee_viewer;
GRANT SELECT, INSERT, UPDATE ON ALL TABLES IN SCHEMA public TO vacansee_app; -- no DELETE
GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO vacansee_app;
GRANT SELECT ON sections, classrooms, class_schedules TO vacansee_viewer;

-- ========== ACCOUNTS ==========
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