-- database trigger definitions

SET client_encoding = 'UTF8';
BEGIN;

-- stop writes during rebuild
LOCK TABLE reservations IN SHARE ROW EXCLUSIVE MODE;

-- tables used triggers
CREATE TABLE IF NOT EXISTS audit_log (
  audit_id    BIGSERIAL PRIMARY KEY,
  table_name  TEXT        NOT NULL,
  operation   TEXT        NOT NULL CHECK (operation IN ('INSERT','UPDATE','DELETE')),
  record_id   TEXT        NOT NULL,
-- changed columns for updates
  old_data    JSONB,
-- complete data for inserts
  new_data    JSONB,
  changed_by  TEXT        NOT NULL,
  changed_at  TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp()
);

CREATE TABLE IF NOT EXISTS room_usage_daily (
  classroom_id    INT  NOT NULL REFERENCES classrooms,
  usage_date      DATE NOT NULL,
  active_bookings INT  NOT NULL DEFAULT 0 CHECK (active_bookings >= 0),
  booked_minutes  INT  NOT NULL DEFAULT 0 CHECK (booked_minutes  >= 0),
  updated_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
  PRIMARY KEY (classroom_id, usage_date)
);

-- reservation validation trigger
CREATE OR REPLACE FUNCTION trg_reservations_validate() RETURNS trigger
LANGUAGE plpgsql AS $$
DECLARE
  v_section users.section_id%TYPE;
BEGIN
  IF TG_OP = 'INSERT' THEN
    IF NEW.status IN ('pending','approved') AND NEW.reservation_date < CURRENT_DATE THEN
      RAISE EXCEPTION 'Reservation date % is in the past', NEW.reservation_date
        USING ERRCODE = 'check_violation';
    END IF;

    IF NEW.end_time - NEW.start_time > INTERVAL '4 hours' THEN
      RAISE EXCEPTION 'A reservation cannot be longer than 4 hours'
        USING ERRCODE = 'check_violation';
    END IF;

    SELECT section_id INTO v_section FROM users WHERE user_id = NEW.user_id;
    IF v_section IS DISTINCT FROM NEW.section_id THEN
      RAISE EXCEPTION 'Reservation section does not match the section of user %', NEW.user_id
        USING ERRCODE = 'check_violation';
    END IF;

-- handle reservation updates
  ELSE
    IF OLD.status IN ('cancelled','rejected') AND NEW.status IS DISTINCT FROM OLD.status THEN
      RAISE EXCEPTION 'A % reservation cannot be reopened', OLD.status
        USING ERRCODE = 'check_violation';
    END IF;

    IF NEW.user_id IS DISTINCT FROM OLD.user_id
       OR NEW.section_id IS DISTINCT FROM OLD.section_id THEN
      RAISE EXCEPTION 'The owner of a reservation cannot be changed'
        USING ERRCODE = 'check_violation';
    END IF;
  END IF;
  RETURN NEW;
END $$;

DROP TRIGGER IF EXISTS trg_reservations_validate ON reservations;
CREATE TRIGGER trg_reservations_validate
BEFORE INSERT OR UPDATE ON reservations
FOR EACH ROW EXECUTE FUNCTION trg_reservations_validate();

-- reservation audit trigger
CREATE OR REPLACE FUNCTION trg_audit_row() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
  v_old   JSONB;
  v_new   JSONB;
  v_actor TEXT := COALESCE(NULLIF(current_setting('vacansee.user_id', true), ''), session_user);
BEGIN
  IF TG_OP = 'INSERT' THEN
    v_new := to_jsonb(NEW);
    INSERT INTO audit_log (table_name, operation, record_id, new_data, changed_by)
    VALUES (TG_TABLE_NAME, TG_OP, v_new ->> TG_ARGV[0], v_new, v_actor);

  ELSIF TG_OP = 'UPDATE' THEN
-- skip unchanged records
    IF NEW IS NOT DISTINCT FROM OLD THEN RETURN NULL; END IF;
    SELECT jsonb_object_agg(n.key, n.value), jsonb_object_agg(n.key, to_jsonb(OLD) -> n.key)
    INTO v_new, v_old
    FROM jsonb_each(to_jsonb(NEW)) n
-- changed columns only
    WHERE to_jsonb(OLD) -> n.key IS DISTINCT FROM n.value;
    INSERT INTO audit_log (table_name, operation, record_id, old_data, new_data, changed_by)
    VALUES (TG_TABLE_NAME, TG_OP, to_jsonb(NEW) ->> TG_ARGV[0], v_old, v_new, v_actor);

-- handle deleted records
  ELSE
    v_old := to_jsonb(OLD);
    INSERT INTO audit_log (table_name, operation, record_id, old_data, changed_by)
    VALUES (TG_TABLE_NAME, TG_OP, v_old ->> TG_ARGV[0], v_old, v_actor);
  END IF;
  RETURN NULL;
END $$;

DROP TRIGGER IF EXISTS trg_reservations_audit ON reservations;
CREATE TRIGGER trg_reservations_audit
AFTER INSERT OR UPDATE OR DELETE ON reservations
FOR EACH ROW EXECUTE FUNCTION trg_audit_row('reservation_id');

DROP TRIGGER IF EXISTS trg_schedules_audit ON class_schedules;
CREATE TRIGGER trg_schedules_audit
AFTER INSERT OR UPDATE OR DELETE ON class_schedules
FOR EACH ROW EXECUTE FUNCTION trg_audit_row('schedule_id');

DROP TRIGGER IF EXISTS trg_reports_audit ON cancellation_reports;
CREATE TRIGGER trg_reports_audit
AFTER INSERT OR UPDATE OR DELETE ON cancellation_reports
FOR EACH ROW EXECUTE FUNCTION trg_audit_row('report_id');

-- usage calculation trigger
CREATE OR REPLACE FUNCTION trg_reservations_usage() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
  IF TG_OP IN ('UPDATE','DELETE') AND OLD.status IN ('pending','approved') THEN
    UPDATE room_usage_daily
    SET active_bookings = active_bookings - 1,
        booked_minutes  = booked_minutes - (EXTRACT(EPOCH FROM OLD.end_time - OLD.start_time) / 60)::int,
        updated_at      = now()
    WHERE classroom_id = OLD.classroom_id AND usage_date = OLD.reservation_date;
  END IF;

  IF TG_OP IN ('INSERT','UPDATE') AND NEW.status IN ('pending','approved') THEN
    INSERT INTO room_usage_daily AS u (classroom_id, usage_date, active_bookings, booked_minutes)
    VALUES (NEW.classroom_id, NEW.reservation_date, 1,
            (EXTRACT(EPOCH FROM NEW.end_time - NEW.start_time) / 60)::int)
    ON CONFLICT (classroom_id, usage_date) DO UPDATE
    SET active_bookings = u.active_bookings + 1,
        booked_minutes  = u.booked_minutes + EXCLUDED.booked_minutes,
        updated_at      = now();
  END IF;
  RETURN NULL;
END $$;

DROP TRIGGER IF EXISTS trg_reservations_usage ON reservations;
CREATE TRIGGER trg_reservations_usage
AFTER INSERT OR DELETE OR UPDATE OF status, classroom_id, reservation_date, start_time, end_time
ON reservations
FOR EACH ROW EXECUTE FUNCTION trg_reservations_usage();

-- rebuild existing usage summary
TRUNCATE room_usage_daily;
INSERT INTO room_usage_daily (classroom_id, usage_date, active_bookings, booked_minutes)
SELECT classroom_id, reservation_date, count(*),
       (sum(EXTRACT(EPOCH FROM end_time - start_time)) / 60)::int
FROM reservations
WHERE status IN ('pending','approved')
GROUP BY classroom_id, reservation_date;

-- control audit table access
REVOKE ALL ON audit_log, room_usage_daily FROM PUBLIC;
DO $$ BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'vacansee_app') THEN
    GRANT SELECT ON room_usage_daily TO vacansee_app;
  END IF;
END $$;

COMMIT;
ANALYZE room_usage_daily;

SELECT tgname AS trigger, tgrelid::regclass AS "table", tgenabled AS enabled
FROM pg_trigger WHERE NOT tgisinternal ORDER BY tgrelid::regclass::text, tgname;
