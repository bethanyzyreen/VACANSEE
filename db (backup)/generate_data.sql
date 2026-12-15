
SET client_encoding = 'UTF8';
SET work_mem = '256MB';
SELECT setseed(0.42);

BEGIN;

TRUNCATE reservations RESTART IDENTITY;

ALTER TABLE reservations DISABLE TRIGGER USER;

INSERT INTO sections (name)
SELECT c || ' ' || y || '-' || n
FROM unnest(ARRAY['BSIT','BSEE','BSECE','BSIE','BSENT','BPAFA',
                  'BSPSY','BSEDEN','BTLED-ICT','DIT','DOMTLOM']) AS c,
     generate_series(1, 4) AS y,
     generate_series(1, 2) AS n
ON CONFLICT (name) DO NOTHING;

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

INSERT INTO reservations
       (user_id, section_id, classroom_id, reservation_date,
        start_time, end_time, subject, purpose, status, created_at)
WITH
cfg AS (
  SELECT (SELECT array_agg(classroom_id ORDER BY classroom_id) FROM classrooms) AS rooms,
         (SELECT count(*) FROM classrooms)                       AS nr,
         (SELECT count(*) FROM users WHERE role = 'class_rep')   AS nreps,
         14                                                       AS slots,
         1826                                                     AS days,
         CURRENT_DATE - 1460                                      AS first_day,
         1000000                                                  AS total_rows
),
subjects(course, list) AS (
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
reps AS (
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
gen AS (
  SELECT g,
         CASE WHEN g <= c.nr * c.slots * c.days
              THEN g - 1
              ELSE ((g - 1) * 7919::bigint) % (c.nr * c.slots * c.days)
         END                                    AS cell,
         (g - 1) /  (c.nr * c.slots * c.days)   AS attempt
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
  OFFSET 0
),
flagged AS (
  SELECT x.*,
         x.st + INTERVAL '1 hour' AS et,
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
         WHEN f.blocked THEN
              CASE WHEN f.r_status < 0.60 THEN 'cancelled' ELSE 'rejected' END
         WHEN f.d < CURRENT_DATE THEN
              CASE WHEN f.r_status < 0.88 THEN 'approved'
                   WHEN f.r_status < 0.96 THEN 'cancelled'
                   ELSE 'rejected' END
         ELSE
              CASE WHEN f.r_status < 0.85 THEN 'approved'
                   WHEN f.r_status < 0.95 THEN 'cancelled'
                   ELSE 'rejected' END
       END,
       (f.d + f.st) - (1 + floor(f.r_created * 14)) * INTERVAL '1 day'
                    - floor(f.r_minute * 1440) * INTERVAL '1 minute'
FROM flagged f
JOIN reps rp ON rp.rn = f.rep_no
CROSS JOIN purposes p
ORDER BY f.g;

ALTER TABLE reservations ENABLE TRIGGER USER;

DO $$ BEGIN
  IF to_regclass('room_usage_daily') IS NOT NULL THEN
    TRUNCATE room_usage_daily;
    INSERT INTO room_usage_daily (classroom_id, usage_date, active_bookings, booked_minutes)
    SELECT classroom_id, reservation_date, count(*),
           (sum(EXTRACT(EPOCH FROM end_time - start_time)) / 60)::int
    FROM reservations
    WHERE status IN ('pending','approved')
    GROUP BY classroom_id, reservation_date;
  END IF;
END $$;

COMMIT;

ANALYZE sections;
ANALYZE users;
ANALYZE reservations;

SELECT count(*) AS reservations_loaded,
       pg_size_pretty(pg_total_relation_size('reservations')) AS table_size
FROM reservations;


-- bulk reservation data generator

SET client_encoding = 'UTF8';
-- speed up sort joins
SET work_mem = '256MB';
-- produce reproducible generated data
SELECT setseed(0.42);

BEGIN;

-- truncate reservations restart identity
TRUNCATE reservations, cancellation_reports, class_schedules RESTART IDENTITY;

-- full schedule: BSIT 2-1 (afternoon) and BSIT 3-1 (morning)
WITH wanted(section, room, day, st, et, subject, instructor) AS (VALUES
  ('BSIT 3-1', 'CL-205', 1, TIME '07:30', TIME '09:00', 'Web Systems and Technologies', 'Prof. Santos'),
  ('BSIT 3-1', 'CL-205', 1, TIME '09:00', TIME '10:30', 'Database Management Systems', 'Prof. Reyes'),
  ('BSIT 3-1', 'CL-205', 2, TIME '07:30', TIME '09:00', 'Networking 2', 'Prof. Cruz'),
  ('BSIT 3-1', 'NB-301', 2, TIME '09:00', TIME '10:30', 'Information Assurance and Security', 'Prof. Garcia'),
  ('BSIT 3-1', 'NB-301', 3, TIME '07:30', TIME '09:00', 'Systems Integration', 'Prof. Mendoza'),
  ('BSIT 3-1', 'NB-301', 3, TIME '09:00', TIME '10:30', 'Software Engineering', 'Prof. Torres'),
  ('BSIT 3-1', 'CL-205', 4, TIME '07:30', TIME '09:00', 'Web Systems and Technologies', 'Prof. Santos'),
  ('BSIT 3-1', 'CL-205', 4, TIME '09:00', TIME '10:30', 'Database Management Systems', 'Prof. Reyes'),
  ('BSIT 3-1', 'CL-205', 5, TIME '07:30', TIME '09:00', 'Networking 2', 'Prof. Cruz'),
  ('BSIT 3-1', 'NB-301', 5, TIME '09:00', TIME '10:30', 'Human Computer Interaction', 'Prof. Flores'),
  ('BSIT 3-1', 'NB-301', 6, TIME '07:30', TIME '09:00', 'Quantitative Methods', 'Prof. Ramos'),
  ('BSIT 3-1', 'NB-301', 6, TIME '09:00', TIME '10:30', 'Information Assurance and Security', 'Prof. Garcia'),
  ('BSIT 2-1', 'CL-205', 1, TIME '13:00', TIME '14:30', 'Web Systems and Technologies', 'Prof. Santos'),
  ('BSIT 2-1', 'CL-205', 1, TIME '14:30', TIME '16:00', 'Database Management Systems', 'Prof. Reyes'),
  ('BSIT 2-1', 'CL-205', 2, TIME '13:00', TIME '14:30', 'Networking 2', 'Prof. Cruz'),
  ('BSIT 2-1', 'NB-301', 2, TIME '14:30', TIME '16:00', 'Information Assurance and Security', 'Prof. Garcia'),
  ('BSIT 2-1', 'NB-301', 3, TIME '13:00', TIME '14:30', 'Systems Integration', 'Prof. Mendoza'),
  ('BSIT 2-1', 'NB-301', 3, TIME '14:30', TIME '16:00', 'Software Engineering', 'Prof. Torres'),
  ('BSIT 2-1', 'CL-205', 4, TIME '13:00', TIME '14:30', 'Web Systems and Technologies', 'Prof. Santos'),
  ('BSIT 2-1', 'CL-205', 4, TIME '14:30', TIME '16:00', 'Database Management Systems', 'Prof. Reyes'),
  ('BSIT 2-1', 'CL-205', 5, TIME '13:00', TIME '14:30', 'Networking 2', 'Prof. Cruz'),
  ('BSIT 2-1', 'NB-301', 5, TIME '14:30', TIME '16:00', 'Human Computer Interaction', 'Prof. Flores'),
  ('BSIT 2-1', 'NB-301', 6, TIME '13:00', TIME '14:30', 'Quantitative Methods', 'Prof. Ramos'),
  ('BSIT 2-1', 'NB-301', 6, TIME '14:30', TIME '16:00', 'Information Assurance and Security', 'Prof. Garcia')
)
INSERT INTO class_schedules
       (classroom_id, section_id, semester, day_of_week, start_time, end_time, subject, instructor)
SELECT c.classroom_id, s.section_id, '1st Semester 2026-2027', w.day, w.st, w.et, w.subject, w.instructor
FROM wanted w
JOIN sections s ON s.name = w.section
JOIN classrooms c ON c.code = w.room;

-- other sections: BSIT gets 4 to 6 classes, other courses get 2 to 3
WITH subjects(course, list) AS (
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
picked AS (
  SELECT s.section_id, sb.list, j,
         row_number() OVER (ORDER BY s.section_id, j)::int - 1 AS n
  FROM sections s
  JOIN subjects sb ON sb.course = split_part(s.name, ' ', 1)
  CROSS JOIN LATERAL generate_series(1,
    CASE WHEN sb.course = 'BSIT' THEN 4 + s.section_id % 3
         ELSE 2 + s.section_id % 2 END) AS j
  WHERE s.name NOT IN ('BSIT 2-1', 'BSIT 3-1')
),
rooms AS (
  SELECT classroom_id, row_number() OVER (ORDER BY classroom_id)::int - 1 AS rn,
         count(*) OVER ()::int AS total
  FROM classrooms
  WHERE code NOT IN ('NB-301', 'CL-205')
),
times(slot, st, et) AS (
  VALUES (0, TIME '07:30', TIME '09:00'), (1, TIME '09:00', TIME '10:30'),
         (2, TIME '10:30', TIME '12:00'), (3, TIME '13:00', TIME '14:30'),
         (4, TIME '14:30', TIME '16:00'), (5, TIME '16:00', TIME '17:30')
)
INSERT INTO class_schedules
       (classroom_id, section_id, semester, day_of_week, start_time, end_time, subject, instructor)
SELECT r.classroom_id, p.section_id, '1st Semester 2026-2027', 1 + p.n % 6, t.st, t.et,
       p.list[1 + (p.j - 1) % cardinality(p.list)], 'TBA'
FROM picked p
JOIN rooms r ON r.rn = (p.n / 6) % r.total
JOIN times t ON t.slot = ((p.n / 6) / r.total + r.rn) % 6;

-- allow past dates during bulk load
ALTER TABLE reservations DISABLE TRIGGER USER;

-- insert demo sections
INSERT INTO sections (name)
SELECT c || ' ' || y || '-' || n
FROM unnest(ARRAY['BSIT','BSEE','BSECE','BSIE','BSENT','BPAFA',
                  'BSPSY','BSEDEN','BTLED-ICT','DIT','DOMTLOM']) AS c,
     generate_series(1, 4) AS y,
     generate_series(1, 2) AS n
ON CONFLICT (name) DO NOTHING;

-- insert section representatives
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

-- generate million reservations
INSERT INTO reservations
       (user_id, section_id, classroom_id, reservation_date,
        start_time, end_time, subject, purpose, status, created_at)
WITH
-- keep generation settings together
cfg AS (
  SELECT (SELECT array_agg(classroom_id ORDER BY classroom_id) FROM classrooms) AS rooms,
         (SELECT count(*) FROM classrooms)                       AS nr,
         (SELECT count(*) FROM users WHERE role = 'class_rep')   AS nreps,
-- generate hourly daytime slots
         14                                                       AS slots,
-- generate five year range
         1826                                                     AS days,
         CURRENT_DATE - 1460                                      AS first_day,
         1000000                                                  AS total_rows
),
-- same subjects app seeds
subjects(course, list) AS (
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
-- numbered reps their subjects
reps AS (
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
-- million generated rows
gen AS (
  SELECT g,
         CASE WHEN g <= c.nr * c.slots * c.days
-- reserve unique room cells
              THEN g - 1
-- spread additional bookings evenly
              ELSE ((g - 1) * 7919::bigint) % (c.nr * c.slots * c.days)
-- identify target room slot
         END                                    AS cell,
-- track first cell usage
         (g - 1) /  (c.nr * c.slots * c.days)   AS attempt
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
-- evaluate random values once
  OFFSET 0
),
flagged AS (
  SELECT x.*,
         x.st + INTERVAL '1 hour' AS et,
-- cell usable active booking reused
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
-- never blocks anything
         WHEN f.blocked THEN
              CASE WHEN f.r_status < 0.60 THEN 'cancelled' ELSE 'rejected' END
-- assign past booking statuses
         WHEN f.d < CURRENT_DATE THEN
              CASE WHEN f.r_status < 0.88 THEN 'approved'
                   WHEN f.r_status < 0.96 THEN 'cancelled'
                   ELSE 'rejected' END
-- assign future booking statuses
         ELSE
              CASE WHEN f.r_status < 0.65 THEN 'approved'
                   WHEN f.r_status < 0.85 THEN 'pending'
                   WHEN f.r_status < 0.95 THEN 'cancelled'
                   ELSE 'rejected' END
       END,
-- requested 1 14 days booking
       (f.d + f.st) - (1 + floor(f.r_created * 14)) * INTERVAL '1 day'
                    - floor(f.r_minute * 1440) * INTERVAL '1 minute'
FROM flagged f
JOIN reps rp ON rp.rn = f.rep_no
CROSS JOIN purposes p
-- ids follow booking calendar
ORDER BY f.g;

ALTER TABLE reservations ENABLE TRIGGER USER;

-- rebuild usage summary if triggers already installed
DO $$ BEGIN
  IF to_regclass('room_usage_daily') IS NOT NULL THEN
    TRUNCATE room_usage_daily;
    INSERT INTO room_usage_daily (classroom_id, usage_date, active_bookings, booked_minutes)
    SELECT classroom_id, reservation_date, count(*),
           (sum(EXTRACT(EPOCH FROM end_time - start_time)) / 60)::int
    FROM reservations
    WHERE status IN ('pending','approved')
    GROUP BY classroom_id, reservation_date;
  END IF;
END $$;

COMMIT;

-- refresh planner statistics new rows
ANALYZE sections;
ANALYZE users;
ANALYZE reservations;

-- last statement quick summary load
SELECT count(*) AS reservations_loaded,
       pg_size_pretty(pg_total_relation_size('reservations')) AS table_size
FROM reservations;