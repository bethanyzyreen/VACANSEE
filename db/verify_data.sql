-- million row verification checks

-- one table every check
SELECT 'total reservations' AS check, count(*)::text AS result FROM reservations
UNION ALL SELECT 'table + index size',
       pg_size_pretty(pg_total_relation_size('reservations'))
UNION ALL SELECT 'first / last reservation date',
       min(reservation_date) || '  to  ' || max(reservation_date) FROM reservations
UNION ALL SELECT 'distinct users making reservations', count(DISTINCT user_id)::text FROM reservations
UNION ALL SELECT 'distinct rooms used', count(DISTINCT classroom_id)::text FROM reservations
UNION ALL SELECT 'orphan users (must be 0)', count(*)::text
       FROM reservations r LEFT JOIN users u ON u.user_id = r.user_id WHERE u.user_id IS NULL
UNION ALL SELECT 'orphan sections (must be 0)', count(*)::text
       FROM reservations r LEFT JOIN sections s ON s.section_id = r.section_id WHERE s.section_id IS NULL
UNION ALL SELECT 'orphan rooms (must be 0)', count(*)::text
       FROM reservations r LEFT JOIN classrooms c ON c.classroom_id = r.classroom_id WHERE c.classroom_id IS NULL
UNION ALL SELECT 'section does not match user (must be 0)', count(*)::text
       FROM reservations r JOIN users u ON u.user_id = r.user_id WHERE r.section_id <> u.section_id
UNION ALL SELECT 'overlapping active bookings, last 30 days + future (must be 0)', count(*)::text
       FROM reservations a JOIN reservations b
         ON a.classroom_id = b.classroom_id AND a.reservation_id < b.reservation_id
        AND a.reservation_date = b.reservation_date
        AND a.start_time < b.end_time AND a.end_time > b.start_time
       WHERE a.status IN ('pending','approved') AND b.status IN ('pending','approved')
         AND a.reservation_date >= CURRENT_DATE - 30;

-- reservation status distribution
SELECT status, count(*) AS rows,
       round(100.0 * count(*) / sum(count(*)) OVER (), 1) AS pct
FROM reservations GROUP BY status ORDER BY rows DESC;

-- rows grouped by year
SELECT extract(year FROM reservation_date)::int AS year, count(*) AS rows,
       min(reservation_date) AS first_day, max(reservation_date) AS last_day
FROM reservations GROUP BY 1 ORDER BY 1;

-- ten random joined rows
SELECT r.reservation_id, r.user_id, sec.name AS section, c.code AS room,
       r.reservation_date, r.start_time, r.end_time, r.subject, r.status
FROM reservations r
JOIN sections sec ON sec.section_id = r.section_id
JOIN classrooms c ON c.classroom_id = r.classroom_id
ORDER BY random() LIMIT 10;
