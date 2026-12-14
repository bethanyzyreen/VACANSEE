-- role based access control least
-- last again after re running

SET client_encoding = 'UTF8';
BEGIN;

-- group roles cannot log vacansee
DO $$ BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'vacansee_viewer') THEN CREATE ROLE vacansee_viewer NOLOGIN; END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'vacansee_app') THEN CREATE ROLE vacansee_app NOLOGIN; END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'vacansee_rep') THEN CREATE ROLE vacansee_rep NOLOGIN; END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'vacansee_president') THEN CREATE ROLE vacansee_president NOLOGIN; END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'vacansee_admin') THEN CREATE ROLE vacansee_admin NOLOGIN; END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'vacansee_web') THEN CREATE ROLE vacansee_web LOGIN; END IF;
END $$;

-- noinherit web login can do
REVOKE vacansee_viewer, vacansee_app, vacansee_rep, vacansee_president, vacansee_admin FROM vacansee_web;
ALTER ROLE vacansee_web LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT PASSWORD 'vacansee_web_1313';
GRANT vacansee_viewer, vacansee_rep, vacansee_president, vacansee_admin TO vacansee_web;

-- viewer guest app signed rep
GRANT vacansee_viewer TO vacansee_app;
GRANT vacansee_app TO vacansee_rep, vacansee_president, vacansee_admin;

-- take everything away first
REVOKE ALL ON ALL TABLES IN SCHEMA public FROM PUBLIC, vacansee_viewer, vacansee_app, vacansee_rep, vacansee_president, vacansee_admin, vacansee_web;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM PUBLIC, vacansee_viewer, vacansee_app, vacansee_rep, vacansee_president, vacansee_admin, vacansee_web;
REVOKE ALL ON ALL ROUTINES IN SCHEMA public FROM PUBLIC, vacansee_viewer, vacansee_app, vacansee_rep, vacansee_president, vacansee_admin, vacansee_web;
ALTER DEFAULT PRIVILEGES REVOKE EXECUTE ON ROUTINES FROM PUBLIC;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;

-- web login may connect database
REVOKE ALL ON DATABASE vacansee FROM PUBLIC;
GRANT CONNECT ON DATABASE vacansee TO vacansee_web;
GRANT USAGE ON SCHEMA public TO vacansee_viewer;

-- guests view rooms log
GRANT EXECUTE ON ROUTINE
  fn_login, fn_classrooms, fn_room_overview, fn_room_busy_slots, fn_room_slot_details,
  sp_expire_cancellation_reports
TO vacansee_viewer;

-- any signed user own account
GRANT EXECUTE ON ROUTINE
  fn_account, fn_check_password, fn_notifications, sp_change_password
TO vacansee_app;

-- class representative database
GRANT EXECUTE ON ROUTINE
  fn_class_day_schedule, fn_section_time_slots, fn_reportable_classes, fn_subject_options,
  fn_my_requests, room_status, sp_create_reservation, sp_withdraw_reservation,
  sp_submit_cancellation_report
TO vacansee_rep;

-- class president database
GRANT EXECUTE ON ROUTINE
  fn_section_schedule, fn_all_subjects, fn_instructor_options, fn_pending_reports,
  fn_room_day_timeline, fn_building_exists, sp_save_class_schedule, sp_delete_class_schedule,
  sp_add_my_class_schedule, sp_record_schedule_upload, sp_decide_cancellation_report, sp_add_classroom
TO vacansee_president;

-- administrator database logic
GRANT EXECUTE ON ROUTINE
  fn_activity_feed, fn_dashboard_counts, fn_all_schedules, fn_sections, fn_unscheduled_rooms,
  fn_search_reservations, fn_reservation_summary, fn_room_utilization,
  sp_delete_reservation, sp_add_section, sp_add_class_schedule
TO vacansee_admin;

COMMIT;

-- proof routines granted each role
SELECT grantee, count(*) AS routines
FROM information_schema.routine_privileges
WHERE routine_schema = 'public' AND grantee LIKE 'vacansee%'
GROUP BY grantee ORDER BY grantee;
