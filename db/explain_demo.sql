SET enable_indexscan = off;
SET enable_indexonlyscan = off;
SET enable_bitmapscan = off;

EXPLAIN (ANALYZE, BUFFERS)
SELECT count(*) FROM reservations
WHERE reservation_date = CURRENT_DATE AND status IN ('pending','approved');

EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM reservations WHERE user_id = 'REP-1013-ST-0';

EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM reservations ORDER BY created_at DESC LIMIT 50;

RESET enable_indexscan;
RESET enable_indexonlyscan;
RESET enable_bitmapscan;

EXPLAIN (ANALYZE, BUFFERS)
SELECT count(*) FROM reservations
WHERE reservation_date = CURRENT_DATE AND status IN ('pending','approved');

EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM reservations WHERE user_id = 'REP-1013-ST-0';

EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM reservations ORDER BY created_at DESC LIMIT 50;
