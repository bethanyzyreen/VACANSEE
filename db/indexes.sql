-- room availability and dashboard (partial, covering)
CREATE INDEX IF NOT EXISTS idx_res_date_room_active
  ON reservations (reservation_date, classroom_id, start_time)
  INCLUDE (end_time, status)
  WHERE status IN ('pending', 'approved');

CREATE INDEX IF NOT EXISTS idx_res_user_date
  ON reservations (user_id, reservation_date DESC);

CREATE INDEX IF NOT EXISTS idx_res_created_at
  ON reservations (created_at DESC);

CREATE INDEX IF NOT EXISTS idx_res_section_date
  ON reservations (section_id, reservation_date);

CREATE INDEX IF NOT EXISTS idx_res_date_brin
  ON reservations USING brin (reservation_date) WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_notif_user_created
  ON notifications (user_id, created_at DESC);

CREATE INDEX IF NOT EXISTS idx_cr_user       ON cancellation_reports (user_id);
CREATE INDEX IF NOT EXISTS idx_cr_class_date ON cancellation_reports (class_date, status);

CREATE INDEX IF NOT EXISTS idx_sched_room_day
  ON class_schedules (classroom_id, day_of_week, start_time)
  WHERE is_active;

CREATE INDEX IF NOT EXISTS idx_activity_created
  ON activity_logs (created_at DESC);

ANALYZE reservations;
ANALYZE notifications;
ANALYZE cancellation_reports;
ANALYZE class_schedules;
ANALYZE activity_logs;

SELECT i.relname  AS index,
       t.relname  AS "table",
       pg_size_pretty(pg_relation_size(i.oid)) AS size
FROM pg_class i
JOIN pg_index x ON x.indexrelid = i.oid
JOIN pg_class t ON t.oid = x.indrelid
WHERE i.relname LIKE 'idx\_%'
ORDER BY pg_relation_size(i.oid) DESC;