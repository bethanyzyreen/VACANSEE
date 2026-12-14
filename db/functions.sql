-- stored functions retrieval search calculation
-- order schema updated triggers indexes
-- security definer grants access

SET client_encoding = 'UTF8';
BEGIN;

-- remove old routines replaced fn
DROP ROUTINE IF EXISTS
  manila_now, login_account, verify_password, get_account, get_classrooms, get_sections,
  get_unscheduled_rooms, get_room_overview, get_room_busy_slots, get_room_slot_details,
  get_available_rooms, get_room_free_minutes, get_activity_feed, get_dashboard_counts,
  get_all_schedules, get_notifications, get_my_requests, get_section_schedule,
  get_class_day_schedule, get_section_time_slots, get_reportable_classes, get_subject_options,
  get_all_subjects, get_instructor_options, get_pending_reports, get_room_day_timeline,
  building_exists, search_reservations, reservation_summary_report, room_utilization_report,
  get_audit_log, assert_user, change_password, create_reservation, withdraw_reservation,
  president_cancel_reservation, decide_cancellation_report, expire_cancellation_reports,
  notify_section_and_admins, save_class_schedule, delete_class_schedule, add_class_schedule,
  add_my_class_schedule, record_schedule_upload, add_section, submit_cancellation_report,
  add_classroom, delete_reservation, purge_old_notifications, mark_notifications_read;

-- indexes search report functions
CREATE INDEX IF NOT EXISTS idx_res_date_id ON reservations (reservation_date DESC, reservation_id DESC);
CREATE INDEX IF NOT EXISTS idx_usage_date ON room_usage_daily (usage_date, classroom_id);

-- current philippine time
CREATE OR REPLACE FUNCTION fn_now() RETURNS timestamp
LANGUAGE sql STABLE AS $$ SELECT now() AT TIME ZONE 'Asia/Manila' $$;

-- accounts database logic
CREATE OR REPLACE FUNCTION fn_login(p_user_id text, p_password text)
RETURNS TABLE (user_id varchar, role varchar, must_change_password boolean)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT u.user_id, u.role, u.must_change_password FROM users u
  WHERE u.user_id = upper(trim(p_user_id)) AND u.password_hash = crypt(p_password, u.password_hash)
$$;

CREATE OR REPLACE FUNCTION fn_check_password(p_user_id text, p_password text) RETURNS boolean
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT EXISTS (SELECT 1 FROM users u
                 WHERE u.user_id = p_user_id AND u.password_hash = crypt(p_password, u.password_hash))
$$;

CREATE OR REPLACE FUNCTION fn_account(p_user_id text)
RETURNS TABLE (full_name varchar, role varchar, must_change_password boolean, section_id int, section varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT u.full_name, u.role, u.must_change_password, u.section_id, s.name
  FROM users u LEFT JOIN sections s ON s.section_id = u.section_id
  WHERE u.user_id = p_user_id
$$;

CREATE OR REPLACE FUNCTION fn_notifications(p_user_id text)
RETURNS TABLE (message varchar, created_at timestamptz)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT n.message, n.created_at FROM notifications n
  WHERE n.user_id = p_user_id ORDER BY n.created_at DESC LIMIT 50
$$;

-- rooms database logic
CREATE OR REPLACE FUNCTION fn_classrooms()
RETURNS TABLE (classroom_id int, code varchar, building_name varchar, floor smallint)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT c.classroom_id, c.code, c.building_name, c.floor FROM classrooms c ORDER BY c.code
$$;

-- status every room one hour
CREATE OR REPLACE FUNCTION fn_room_overview(p_date date, p_time time)
RETURNS TABLE (code varchar, floor smallint, status text, ends_at time, who varchar, next_start time)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT c.code, c.floor,
         room_status(c.classroom_id, p_date, p_time,
           CASE WHEN p_time >= '23:00' THEN TIME '23:59:59' ELSE p_time + INTERVAL '1 hour' END),
         cur.end_time, cur.who, nxt.next_start
  FROM classrooms c
  LEFT JOIN LATERAL (
    SELECT s.end_time, sec.name AS who
    FROM class_schedules s JOIN sections sec ON sec.section_id = s.section_id
    WHERE s.is_active AND s.classroom_id = c.classroom_id
      AND s.day_of_week = EXTRACT(ISODOW FROM p_date)
      AND s.start_time <= p_time AND s.end_time > p_time
    LIMIT 1
  ) cur ON TRUE
  LEFT JOIN LATERAL (
    SELECT MIN(x.t) AS next_start FROM (
      SELECT s.start_time AS t FROM class_schedules s
      WHERE s.is_active AND s.classroom_id = c.classroom_id
        AND s.day_of_week = EXTRACT(ISODOW FROM p_date) AND s.start_time > p_time
      UNION ALL
      SELECT r.start_time FROM reservations r
      WHERE r.classroom_id = c.classroom_id AND r.reservation_date = p_date
        AND r.status IN ('pending', 'approved') AND r.start_time > p_time
    ) x
  ) nxt ON TRUE
  ORDER BY c.code
$$;

CREATE OR REPLACE FUNCTION fn_room_busy_slots(p_code text, p_date date)
RETURNS TABLE (start_time time, end_time time)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT s.start_time, s.end_time FROM class_schedules s JOIN classrooms c USING (classroom_id)
  WHERE c.code = p_code AND s.is_active AND s.day_of_week = EXTRACT(ISODOW FROM p_date)
  UNION
  SELECT r.start_time, r.end_time FROM reservations r JOIN classrooms c USING (classroom_id)
  WHERE c.code = p_code AND r.reservation_date = p_date AND r.status IN ('pending', 'approved')
  ORDER BY 1, 2
$$;

-- what happening one room during
CREATE OR REPLACE FUNCTION fn_room_slot_details(p_code text, p_date date, p_start time, p_end time)
RETURNS TABLE (status text, subject varchar, who varchar, class_start time, class_end time,
               res_subject varchar, res_who varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT room_status(c.classroom_id, p_date, p_start, p_end),
         cls.subject, cls.who, cls.start_time, cls.end_time, res.subject, res.who
  FROM classrooms c
  LEFT JOIN LATERAL (
    SELECT s.subject, sec.name AS who, s.start_time, s.end_time
    FROM class_schedules s JOIN sections sec ON sec.section_id = s.section_id
    WHERE s.is_active AND s.classroom_id = c.classroom_id
      AND s.day_of_week = EXTRACT(ISODOW FROM p_date)
      AND s.start_time < p_end AND s.end_time > p_start
    LIMIT 1
  ) cls ON TRUE
  LEFT JOIN LATERAL (
    SELECT r.subject, sec.name AS who
    FROM reservations r JOIN sections sec ON sec.section_id = r.section_id
    WHERE r.classroom_id = c.classroom_id AND r.reservation_date = p_date
      AND r.status IN ('pending', 'approved') AND r.start_time < p_end AND r.end_time > p_start
    LIMIT 1
  ) res ON TRUE
  WHERE c.code = p_code
$$;

CREATE OR REPLACE FUNCTION fn_room_day_timeline(p_code text, p_day int)
RETURNS TABLE (schedule_id int, start_time time, end_time time, subject varchar, who varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT s.schedule_id, s.start_time, s.end_time, s.subject, sec.name
  FROM class_schedules s JOIN classrooms c USING (classroom_id) JOIN sections sec ON sec.section_id = s.section_id
  WHERE s.is_active AND c.code = p_code AND s.day_of_week = p_day
  ORDER BY s.start_time
$$;

CREATE OR REPLACE FUNCTION fn_building_exists(p_prefix text, p_name text) RETURNS boolean
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT EXISTS (SELECT 1 FROM classrooms c
                 WHERE c.code LIKE p_prefix || '-%' OR lower(c.building_name) = lower(p_name))
$$;

-- schedules database logic
CREATE OR REPLACE FUNCTION fn_section_schedule(p_user_id text)
RETURNS TABLE (schedule_id int, subject varchar, instructor varchar, semester varchar,
               day_of_week smallint, start_time time, end_time time, code varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT s.schedule_id, s.subject, s.instructor, s.semester, s.day_of_week, s.start_time, s.end_time, c.code
  FROM users u
  JOIN class_schedules s ON s.section_id = u.section_id AND s.is_active
  JOIN classrooms c ON c.classroom_id = s.classroom_id
  WHERE u.user_id = p_user_id
  ORDER BY s.semester, s.day_of_week, s.start_time
$$;

-- classes rep s section one
CREATE OR REPLACE FUNCTION fn_class_day_schedule(p_user_id text, p_date date)
RETURNS TABLE (schedule_id int, subject varchar, instructor varchar, start_time time,
               end_time time, code varchar, report varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT s.schedule_id, s.subject, s.instructor, s.start_time, s.end_time, c.code, cr.status
  FROM users u
  JOIN class_schedules s ON s.section_id = u.section_id AND s.is_active
  JOIN classrooms c ON c.classroom_id = s.classroom_id
  LEFT JOIN LATERAL (
    SELECT x.status FROM cancellation_reports x
    WHERE x.schedule_id = s.schedule_id AND x.class_date = p_date
    ORDER BY x.report_id DESC LIMIT 1
  ) cr ON TRUE
  WHERE u.user_id = p_user_id AND s.day_of_week = EXTRACT(ISODOW FROM p_date)
  ORDER BY s.start_time
$$;

CREATE OR REPLACE FUNCTION fn_section_time_slots(p_user_id text)
RETURNS TABLE (start_time time, end_time time)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT DISTINCT s.start_time, s.end_time
  FROM users u JOIN class_schedules s ON s.section_id = u.section_id AND s.is_active
  WHERE u.user_id = p_user_id ORDER BY 1, 2
$$;

CREATE OR REPLACE FUNCTION fn_reportable_classes(p_user_id text, p_room_code text, p_date date)
RETURNS TABLE (schedule_id int, start_time time, end_time time)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT s.schedule_id, s.start_time, s.end_time
  FROM users u
  JOIN class_schedules s ON s.section_id = u.section_id AND s.is_active
  JOIN classrooms c ON c.classroom_id = s.classroom_id
  WHERE u.user_id = p_user_id AND c.code = p_room_code AND s.day_of_week = EXTRACT(ISODOW FROM p_date)
  ORDER BY s.start_time
$$;

-- section s subjects every subject
CREATE OR REPLACE FUNCTION fn_subject_options(p_user_id text)
RETURNS TABLE (subject varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  WITH mine AS (
    SELECT DISTINCT s.subject FROM class_schedules s JOIN users u ON u.section_id = s.section_id
    WHERE s.is_active AND u.user_id = p_user_id
  )
  SELECT m.subject FROM mine m
  UNION ALL
  SELECT DISTINCT s.subject FROM class_schedules s WHERE s.is_active AND NOT EXISTS (SELECT 1 FROM mine)
  ORDER BY 1
$$;

CREATE OR REPLACE FUNCTION fn_all_subjects() RETURNS TABLE (subject varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT DISTINCT s.subject FROM class_schedules s WHERE s.is_active ORDER BY 1
$$;

CREATE OR REPLACE FUNCTION fn_instructor_options() RETURNS TABLE (instructor varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT DISTINCT s.instructor FROM class_schedules s
  WHERE s.is_active AND s.instructor <> '' ORDER BY 1
$$;

-- requests reports database
CREATE OR REPLACE FUNCTION fn_my_requests(p_user_id text)
RETURNS TABLE (request_id int, code varchar, d date, start_time time, end_time time,
               type text, status text, created_at timestamp)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  (SELECT r.reservation_id, c.code, r.reservation_date, r.start_time, r.end_time,
          'Reservation', r.status::text, r.created_at
   FROM reservations r JOIN classrooms c USING (classroom_id)
   WHERE r.user_id = p_user_id ORDER BY r.created_at DESC LIMIT 100)
  UNION ALL
  (SELECT 0, c.code, cr.class_date, s.start_time, s.end_time,
          'Cancellation report', cr.status::text, cr.created_at
   FROM cancellation_reports cr JOIN class_schedules s USING (schedule_id)
   JOIN classrooms c ON c.classroom_id = s.classroom_id
   WHERE cr.user_id = p_user_id ORDER BY cr.created_at DESC LIMIT 100)
  ORDER BY 8 DESC LIMIT 100
$$;

CREATE OR REPLACE FUNCTION fn_pending_reports(p_user_id text)
RETURNS TABLE (report_id int, code varchar, class_date date, start_time time, end_time time,
               section varchar, reason varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT cr.report_id, c.code, cr.class_date, s.start_time, s.end_time, sec.name, cr.reason
  FROM users u
  JOIN class_schedules s ON s.section_id = u.section_id
  JOIN cancellation_reports cr ON cr.schedule_id = s.schedule_id AND cr.status = 'pending'
  JOIN classrooms c ON c.classroom_id = s.classroom_id
  JOIN sections sec ON sec.section_id = s.section_id
  WHERE u.user_id = p_user_id AND (cr.class_date + s.start_time) > fn_now()
  ORDER BY cr.class_date, s.start_time
$$;

-- admin database logic
CREATE OR REPLACE FUNCTION fn_sections() RETURNS TABLE (section_id int, name varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT s.section_id, s.name FROM sections s ORDER BY s.name
$$;

-- rooms no active class used
CREATE OR REPLACE FUNCTION fn_unscheduled_rooms() RETURNS TABLE (classroom_id int, code varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT c.classroom_id, c.code FROM classrooms c
  WHERE NOT EXISTS (SELECT 1 FROM class_schedules s WHERE s.classroom_id = c.classroom_id AND s.is_active)
  ORDER BY c.code
$$;

CREATE OR REPLACE FUNCTION fn_activity_feed(p_past_only boolean, p_limit int)
RETURNS TABLE (code varchar, d date, start_time time, end_time time, section varchar,
               type text, status text, created_at timestamp)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  (SELECT c.code, r.reservation_date, r.start_time, r.end_time, sec.name,
          'Reservation', r.status::text, r.created_at
   FROM reservations r JOIN classrooms c USING (classroom_id) JOIN sections sec ON sec.section_id = r.section_id
   WHERE NOT p_past_only OR (r.reservation_date + r.end_time) < fn_now()
   ORDER BY r.created_at DESC LIMIT p_limit)
  UNION ALL
  (SELECT c.code, cr.class_date, s.start_time, s.end_time, sec.name,
          'Cancellation report', cr.status::text, cr.created_at
   FROM cancellation_reports cr JOIN class_schedules s USING (schedule_id)
   JOIN classrooms c ON c.classroom_id = s.classroom_id JOIN sections sec ON sec.section_id = s.section_id
   WHERE NOT p_past_only OR (cr.class_date + s.end_time) < fn_now()
   ORDER BY cr.created_at DESC LIMIT p_limit)
  ORDER BY 8 DESC LIMIT p_limit
$$;

CREATE OR REPLACE FUNCTION fn_dashboard_counts(p_date date)
RETURNS TABLE (reservations_today bigint, cancelled_today bigint)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT (SELECT count(*) FROM reservations WHERE reservation_date = p_date AND status IN ('pending', 'approved')),
         (SELECT count(*) FROM cancellation_reports WHERE class_date = p_date AND status = 'confirmed')
$$;

CREATE OR REPLACE FUNCTION fn_all_schedules()
RETURNS TABLE (code varchar, day_of_week smallint, start_time time, end_time time,
               subject varchar, instructor varchar, section varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT c.code, s.day_of_week, s.start_time, s.end_time, s.subject, s.instructor, sec.name
  FROM class_schedules s JOIN classrooms c USING (classroom_id) JOIN sections sec ON sec.section_id = s.section_id
  WHERE s.is_active ORDER BY c.code, s.day_of_week, s.start_time
$$;

-- search filter reservations one page
CREATE OR REPLACE FUNCTION fn_search_reservations(
  p_search text, p_status text, p_section_id int, p_from date, p_to date, p_limit int, p_offset int)
RETURNS TABLE (reservation_id int, code varchar, section varchar, reservation_date date,
               start_time time, end_time time, subject varchar, status varchar, total_count bigint)
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
  IF p_from IS NULL OR p_to IS NULL OR p_to < p_from THEN
    RAISE EXCEPTION 'Choose a start date that is not after the end date';
  END IF;

  RETURN QUERY
  SELECT r.reservation_id, c.code, sec.name, r.reservation_date, r.start_time, r.end_time,
         r.subject, r.status, count(*) OVER ()
  FROM reservations r
  JOIN classrooms c ON c.classroom_id = r.classroom_id
  JOIN sections sec ON sec.section_id = r.section_id
  WHERE r.reservation_date BETWEEN p_from AND p_to
    AND (p_status IS NULL OR r.status = p_status)
    AND (p_section_id IS NULL OR r.section_id = p_section_id)
    AND (p_search IS NULL OR c.code ILIKE '%' || p_search || '%'
         OR sec.name ILIKE '%' || p_search || '%' OR r.subject ILIKE '%' || p_search || '%')
  ORDER BY r.reservation_date DESC, r.reservation_id DESC
  LIMIT p_limit OFFSET p_offset;
END $$;

-- report reservation totals hours per
CREATE OR REPLACE FUNCTION fn_reservation_summary(p_from date, p_to date)
RETURNS TABLE (section varchar, total bigint, approved bigint, pending bigint,
               rejected bigint, cancelled bigint, total_hours numeric)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT sec.name, count(*),
         count(*) FILTER (WHERE r.status = 'approved'),
         count(*) FILTER (WHERE r.status = 'pending'),
         count(*) FILTER (WHERE r.status = 'rejected'),
         count(*) FILTER (WHERE r.status = 'cancelled'),
         round(sum(EXTRACT(EPOCH FROM r.end_time - r.start_time)) / 3600, 1)
  FROM reservations r JOIN sections sec ON sec.section_id = r.section_id
  WHERE r.reservation_date BETWEEN p_from AND p_to
  GROUP BY sec.name ORDER BY count(*) DESC, sec.name
$$;

-- report room usage percent 14
CREATE OR REPLACE FUNCTION fn_room_utilization(p_from date, p_to date)
RETURNS TABLE (code varchar, building_name varchar, bookings bigint, booked_hours numeric, utilization_pct numeric)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
  SELECT c.code, c.building_name, sum(u.active_bookings), round(sum(u.booked_minutes) / 60.0, 1),
         round(100.0 * sum(u.booked_minutes) / ((p_to - p_from + 1) * 840), 2)
  FROM room_usage_daily u JOIN classrooms c ON c.classroom_id = u.classroom_id
  WHERE u.usage_date BETWEEN p_from AND p_to
  GROUP BY c.code, c.building_name ORDER BY 5 DESC, c.code
$$;

COMMIT;
