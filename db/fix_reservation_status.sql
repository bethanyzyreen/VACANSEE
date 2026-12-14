BEGIN;

ALTER TABLE reservations ALTER COLUMN status SET DEFAULT 'approved';

UPDATE reservations SET status = 'approved'
WHERE status = 'pending' AND (reservation_date + end_time) > fn_now();

COMMIT;
