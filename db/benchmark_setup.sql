CREATE TABLE IF NOT EXISTS index_benchmark_results (
  label     TEXT        NOT NULL,
  test      TEXT        NOT NULL,
  avg_ms    NUMERIC     NOT NULL,
  rows_out  BIGINT      NOT NULL,
  run_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
  PRIMARY KEY (label, test)
);

CREATE OR REPLACE PROCEDURE run_index_benchmark(p_label TEXT, p_runs INT DEFAULT 5)
LANGUAGE plpgsql AS $$
DECLARE
  v_user    TEXT;
  v_section INT;
  v_room    INT;
  v_tests   TEXT[][];
  v_t0      TIMESTAMPTZ;
  v_rows    BIGINT;
  v_total   NUMERIC;
  i         INT;
  n         INT;
BEGIN
  IF p_label NOT IN ('before', 'after') THEN
    RAISE EXCEPTION 'Label must be ''before'' or ''after''';
  END IF;
  IF p_label = 'before' AND EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_res_date_room_active') THEN
    RAISE EXCEPTION 'The indexes already exist, so this would not be a "before" test. Drop them first (see the DROP list at the top of indexes.sql).';
  END IF;
  IF p_label = 'after' AND NOT EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_res_date_room_active') THEN
    RAISE EXCEPTION 'Create the indexes first (run indexes.sql), then run the "after" benchmark.';
  END IF;

-- sample values database
  SELECT user_id    INTO v_user    FROM users WHERE role = 'class_rep' ORDER BY user_id OFFSET 12 LIMIT 1;
  SELECT section_id INTO v_section FROM users WHERE user_id = v_user;
  SELECT classroom_id INTO v_room  FROM classrooms ORDER BY classroom_id OFFSET 4 LIMIT 1;

  v_tests := ARRAY[
    ARRAY['T1 Dashboard: reservations today (count)',
      'SELECT count(*) FROM reservations WHERE reservation_date = CURRENT_DATE AND status IN (''pending'',''approved'')'],

    ARRAY['T2 Room availability: room_status() for every room',
      'SELECT c.code, room_status(c.classroom_id, CURRENT_DATE + 10, ''09:00'', ''10:00'') FROM classrooms c'],

    ARRAY['T3 Room schedule: one room, one day',
      format('SELECT start_time, end_time, subject FROM reservations WHERE classroom_id = %s AND reservation_date = CURRENT_DATE + 3 AND status IN (''pending'',''approved'') ORDER BY start_time', v_room)],

    ARRAY['T4 My requests: all reservations of one user',
      format('SELECT r.reservation_id, c.code, r.reservation_date, r.start_time, r.end_time, r.status, r.created_at FROM reservations r JOIN classrooms c USING (classroom_id) WHERE r.user_id = %L', v_user)],

    ARRAY['T5 Admin activity feed: latest 50 (app query)',
      'SELECT * FROM (SELECT c.code, r.reservation_date AS d, r.start_time, r.end_time, sec.name AS section, ''Reservation'' AS type, r.status::text AS status, r.created_at FROM reservations r JOIN classrooms c USING (classroom_id) JOIN sections sec ON sec.section_id = r.section_id UNION ALL SELECT c.code, cr.class_date, s.start_time, s.end_time, sec.name, ''Cancellation report'', cr.status::text, cr.created_at FROM cancellation_reports cr JOIN class_schedules s USING (schedule_id) JOIN classrooms c ON c.classroom_id = s.classroom_id JOIN sections sec ON sec.section_id = s.section_id) a ORDER BY created_at DESC LIMIT 50'],

    ARRAY['T5b Admin activity feed: rewritten (newest 50 per source first)',
      'SELECT * FROM (SELECT c.code, r.reservation_date AS d, r.start_time, r.end_time, sec.name AS section, ''Reservation'' AS type, r.status::text AS status, r.created_at FROM (SELECT * FROM reservations ORDER BY created_at DESC LIMIT 50) r JOIN classrooms c USING (classroom_id) JOIN sections sec ON sec.section_id = r.section_id UNION ALL SELECT c.code, cr.class_date, s.start_time, s.end_time, sec.name, ''Cancellation report'', cr.status::text, cr.created_at FROM (SELECT * FROM cancellation_reports ORDER BY created_at DESC LIMIT 50) cr JOIN class_schedules s USING (schedule_id) JOIN classrooms c ON c.classroom_id = s.classroom_id JOIN sections sec ON sec.section_id = s.section_id) a ORDER BY created_at DESC LIMIT 50'],

    ARRAY['T6 Report: bookings per status, last 30 days',
      'SELECT status, count(*) FROM reservations WHERE reservation_date BETWEEN CURRENT_DATE - 30 AND CURRENT_DATE GROUP BY status'],

    ARRAY['T7 Section report: one section, next 30 days',
      format('SELECT reservation_date, count(*) FROM reservations WHERE section_id = %s AND reservation_date BETWEEN CURRENT_DATE AND CURRENT_DATE + 30 GROUP BY reservation_date ORDER BY reservation_date', v_section)]
  ];

  DELETE FROM index_benchmark_results WHERE label = p_label;
  n := array_length(v_tests, 1);

  FOR i IN 1..n LOOP
-- warm up database
    EXECUTE 'SELECT count(t::text) FROM (' || v_tests[i][2] || ') AS t' INTO v_rows;

    v_total := 0;
    FOR j IN 1..p_runs LOOP
      v_t0 := clock_timestamp();
      EXECUTE 'SELECT count(t::text) FROM (' || v_tests[i][2] || ') AS t' INTO v_rows;
      v_total := v_total + EXTRACT(EPOCH FROM clock_timestamp() - v_t0) * 1000;
    END LOOP;

    INSERT INTO index_benchmark_results (label, test, avg_ms, rows_out)
    VALUES (p_label, v_tests[i][1], round(v_total / p_runs, 3), v_rows);
  END LOOP;

  RAISE NOTICE 'Benchmark "%" finished: % tests, % timed runs each.', p_label, n, p_runs;
END $$;

-- before after comparison
CREATE OR REPLACE VIEW index_benchmark_comparison AS
SELECT test,
       max(avg_ms) FILTER (WHERE label = 'before')                       AS before_ms,
       max(avg_ms) FILTER (WHERE label = 'after')                        AS after_ms,
       round(max(avg_ms) FILTER (WHERE label = 'before')
           / NULLIF(max(avg_ms) FILTER (WHERE label = 'after'), 0), 1)   AS speedup_x
FROM index_benchmark_results
GROUP BY test
ORDER BY test;

SELECT 'Benchmark ready. Next: CALL run_index_benchmark(''before'');' AS message;
