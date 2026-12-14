-- =====================================================================
-- VACANSEE  |  Requirement 1: bulk data generation with generate_series()
-- Run AFTER schema.sql and updated.sql (and after seed_schedule.php if you
-- use it, so that generated bookings avoid your real class schedule).
--
--   pgAdmin : Query Tool -> open this file -> press F5 (takes about 1 minute)
--   psql    : psql -U postgres -d vacansee -f generate_data.sql
--
-- What it does
--   1. Adds demo sections       (generate_series + unnest)
--   2. Adds one class_rep each  (so reservations come from many users)
--   3. Inserts 1,000,000 rows into `reservations` (generate_series)
--   4. Shows a summary (run verify_data.sql for the full checks)
--
-- Why reservations is conflict-free
--   The table has EXCLUDE USING gist (room + time range) for rows whose
--   status is pending/approved. Each generated row is mapped to a unique
--   (room, date, hourly slot) "cell", so no two active bookings overlap.
--   Rows that wrap around to a cell already used, or that would collide with
--   a class in class_schedules or an existing reservation, are given the
--   status cancelled/rejected, which the constraint ignores.
--
-- Run this BEFORE adding audit triggers (Requirement 6), or disable them
-- during the load, otherwise the trigger fires 1,000,000 times.
--
-- Re-running: add another batch only if you change the row count; to start
-- over, uncomment the TRUNCATE below (it wipes ALL reservations).
-- =====================================================================

SET client_encoding = 'UTF8';
SET work_mem = '256MB';          -- session only; speeds up the sort/joins
SELECT setseed(0.42);            -- same data every run (reproducible)

-- TRUNCATE reservations RESTART IDENTITY;

BEGIN;

-- ---------------------------------------------------------------------
-- 1. Sections (course + year + section number, same style as the app)
-- ---------------------------------------------------------------------
INSERT INTO sections (name)
SELECT c || ' ' || y || '-' || n
FROM unnest(ARRAY['BSIT','BSEE','BSECE','BSIE','BSENT','BPAFA',
                  'BSPSY','BSEDEN','BTLED-ICT','DIT','DOMTLOM']) AS c,
     generate_series(1, 4) AS y,
     generate_series(1, 2) AS n
ON CONFLICT (name) DO NOTHING;

-- ---------------------------------------------------------------------
-- 2. One class representative for every section that has none.
--    IDs start at REP-1001-ST-0 so they never clash with the real
--    accounts (REP-0301-ST-0 ...). Demo password for all: demo_1313
--    (hashed once, with bcrypt, not once per row).
-- ---------------------------------------------------------------------
INSERT INTO users (user_id, full_name, password_hash, role, section_id, must_change_password)
SELECT 'REP-' || lpad((1000 + row_number() OVER (ORDER BY s.section_id))::text, 4, '0') || '-ST-0',
       s.name || ' Representative',
       h.hash,
       'class_rep',
       s.section_id,
       FALSE
FROM sections s
CROSS JOIN (SELECT crypt('demo_1313', gen_salt('bf')) AS hash) h
WHERE NOT EXISTS (SELECT 1 FROM users u
                  WHERE u.section_id = s.section_id AND u.role = 'class_rep')
ON CONFLICT DO NOTHING;

-- ---------------------------------------------------------------------
-- 3. 1,000,000 reservations
-- ---------------------------------------------------------------------
INSERT INTO reservations
       (user_id, section_id, classroom_id, reservation_date,
        start_time, end_time, subject, purpose, status, created_at)
WITH
cfg AS (                                   -- all tunables in one place
  SELECT (SELECT array_agg(classroom_id ORDER BY classroom_id) FROM classrooms) AS rooms,
         (SELECT count(*) FROM classrooms)                       AS nr,
         (SELECT count(*) FROM users WHERE role = 'class_rep')   AS nreps,
         14                                                       AS slots,   -- hourly, 07:00-21:00
         1826                                                     AS days,    -- ~5 years
         CURRENT_DATE - 1460                                      AS first_day,
         1000000                                                  AS total_rows
),
subjects(course, list) AS (                -- same subjects the app seeds
  VALUES
   ('BSEE',      ARRAY['Electrical Circuits 2','Power Systems Analysis','Electromagnetics','Control Systems']),
   ('BSECE',     ARRAY['Digital Communications','Microprocessor Systems','Signals and Systems','Electronic Devices']),
   ('BSIE',      ARRAY['Work Study and Measurement','Operations Research','Quality Control','Facilities Planning']),
   ('BSIT',      ARRAY['Web Systems and Technologies','Database Management Systems','Networking 2','Information Assurance and Security','Systems Integration']),
   ('BSENT',     ARRAY['Business Plan Preparation','Marketing Management','Small Business Operations','Entrepreneurial Mind']),
   ('BPAFA',     ARRAY['Public Fiscal Administration','Government Accounting','Public Budgeting','Local Governance']),
   ('BSPSY',     ARRAY['Abnormal Psychology','Psychological Assessment','Developmental Psychology','Experimental Psychology']),
   ('BSEDEN',    ARRAY['Language Teaching Methods','Survey of English Literature','Speech and Oral Communication','Grammar and Structure']),
   ('BTLED-ICT', ARRAY['Computer Programming for Teachers','Educational Technology','Computer Systems Servicing','Web Page Design']),
   ('DIT',       ARRAY['Programming Fundamentals','Computer Hardware Servicing','Systems Analysis and Design','Network Basics']),
   ('DOMTLOM',   ARRAY['Legal Office Procedures','Records Management','Business Correspondence','Legal Documentation'])
),
reps AS (                                  -- numbered reps, with their subjects
  SELECT row_number() OVER (ORDER BY u.user_id) AS rn,
         u.user_id, u.section_id,
         COALESCE(sb.list, ARRAY['General Education']) AS subj
  FROM users u
  JOIN sections s ON s.section_id = u.section_id
  LEFT JOIN subjects sb ON sb.course = split_part(s.name, ' ', 1)
  WHERE u.role = 'class_rep'
),
purposes(list) AS (
  VALUES (ARRAY['Make-up class','Group study','Thesis consultation','Review session',
                'Organization meeting','Project defense rehearsal','Laboratory activity',
                'Quiz','Tutoring','Class meeting'])
),
gen AS (                                   -- the 1,000,000 numbers
  SELECT g,
         CASE WHEN g <= c.nr * c.slots * c.days
              THEN g - 1                                           -- first use: unique cell
              ELSE ((g - 1) * 7919::bigint) % (c.nr * c.slots * c.days)  -- extra rows: spread out
         END                                    AS cell,           -- which room/slot/day
         (g - 1) /  (c.nr * c.slots * c.days)   AS attempt         -- 0 = first use of cell
  FROM cfg c, generate_series(1, (SELECT total_rows FROM cfg)) AS g
),
cells AS (
  SELECT gen.g, gen.attempt,
         c.rooms[1 + gen.cell % c.nr]                                   AS classroom_id,
         c.first_day + (gen.cell / (c.nr * c.slots))::int               AS d,
         TIME '07:00' + ((gen.cell / c.nr) % c.slots) * INTERVAL '1 hour' AS st,
         1 + floor(random() * c.nreps)::int                             AS rep_no,
         random()                                                       AS r_status,
         random()                                                       AS r_subj,
         random()                                                       AS r_purp,
         random()                                                       AS r_created,
         random()                                                       AS r_minute
  FROM gen CROSS JOIN cfg c
  OFFSET 0                                  -- keeps random() evaluated once per row
),
flagged AS (
  SELECT x.*,
         x.st + INTERVAL '1 hour' AS et,
         -- cell not usable for an active booking? (reused cell, a real class,
         -- or an existing reservation)
         ( x.attempt > 0
           OR ( x.d >= CURRENT_DATE
                AND EXISTS (SELECT 1 FROM class_schedules s
                            WHERE s.is_active
                              AND s.classroom_id = x.classroom_id
                              AND s.day_of_week = EXTRACT(ISODOW FROM x.d)
                              AND s.start_time < x.st + INTERVAL '1 hour'
                              AND s.end_time   > x.st) )
           OR EXISTS (SELECT 1 FROM reservations r
                      WHERE r.classroom_id = x.classroom_id
                        AND r.status IN ('pending','approved')
                        AND tsrange(r.reservation_date + r.start_time,
                                    r.reservation_date + r.end_time)
                            && tsrange(x.d + x.st, x.d + x.st + INTERVAL '1 hour'))
         ) AS blocked
  FROM cells x
)
SELECT rp.user_id,
       rp.section_id,
       f.classroom_id,
       f.d,
       f.st,
       f.et,
       rp.subj[1 + floor(f.r_subj * cardinality(rp.subj))::int],
       p.list[1 + floor(f.r_purp * cardinality(p.list))::int],
       CASE
         WHEN f.blocked THEN                              -- never blocks anything
              CASE WHEN f.r_status < 0.60 THEN 'cancelled' ELSE 'rejected' END
         WHEN f.d < CURRENT_DATE THEN                     -- past bookings
              CASE WHEN f.r_status < 0.88 THEN 'approved'
                   WHEN f.r_status < 0.96 THEN 'cancelled'
                   ELSE 'rejected' END
         ELSE                                             -- upcoming bookings
              CASE WHEN f.r_status < 0.65 THEN 'approved'
                   WHEN f.r_status < 0.85 THEN 'pending'
                   WHEN f.r_status < 0.95 THEN 'cancelled'
                   ELSE 'rejected' END
       END,
       -- requested 1-14 days before the booking, at a random minute of the day
       (f.d + f.st) - (1 + floor(f.r_created * 14)) * INTERVAL '1 day'
                    - floor(f.r_minute * 1440) * INTERVAL '1 minute'
FROM flagged f
JOIN reps rp ON rp.rn = f.rep_no
CROSS JOIN purposes p
ORDER BY f.g;                              -- ids follow the booking calendar

COMMIT;

-- Refresh planner statistics so the new rows are costed correctly
ANALYZE sections;
ANALYZE users;
ANALYZE reservations;

-- Last statement: quick summary of the load (full checks are in verify_data.sql)
SELECT count(*) AS reservations_loaded,
       pg_size_pretty(pg_total_relation_size('reservations')) AS table_size
FROM reservations;