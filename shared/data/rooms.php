<?php
$buildings = [
  'main' => ['name' => 'Main Building', 'icon' => 'building-2', 'floors' => [1, 2]],
  'new' => ['name' => 'New Building', 'icon' => 'building-2', 'floors' => [1, 2, 3, 4]],
  'lab' => ['name' => 'Computer Laboratory', 'icon' => 'monitor', 'floors' => [2]],
];

$statuses = [
  'available' => ['label' => 'Available', 'icon' => 'door-open'],
  'unavailable' => ['label' => 'Unavailable', 'icon' => 'door-closed'],
  'pending' => ['label' => 'Pending', 'icon' => 'hourglass'],
  'cancelled' => ['label' => 'Cancelled Schedule', 'icon' => 'calendar-x'],
];

$ordinals = [1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th'];

$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

$time_slots = ['now' => 'Now'];
for ($h = 7; $h <= 20; $h++) {
  $time_slots[sprintf('%02d:00', $h)] = (($h - 1) % 12 + 1) . ':00 ' . ($h < 12 ? 'AM' : 'PM');
}

include_once __DIR__ . "/../core/db.php";
date_default_timezone_set('Asia/Manila');

function fmt_time($t)
{
  $d = strtotime($t);
  return date('i', $d) == '00' ? date('g A', $d) : date('g:i A', $d);
}

function load_rooms(PDO $pdo, string $date, string $time): array
{
  $end = date('H:i', strtotime($time) + 60);
  $stmt = $pdo->prepare("
    WITH p AS (SELECT ?::date AS d, ?::time AS s, ?::time AS e)
    SELECT c.code, c.floor,
           room_status(c.classroom_id, p.d, p.s, p.e) AS status,
           cur.ends_at, cur.who, nxt.next_start
    FROM classrooms c CROSS JOIN p
    LEFT JOIN LATERAL (
      SELECT s.end_time AS ends_at, sec.name AS who
      FROM class_schedules s JOIN sections sec ON sec.section_id = s.section_id
      WHERE s.is_active AND s.classroom_id = c.classroom_id
        AND s.day_of_week = EXTRACT(ISODOW FROM p.d)
        AND s.start_time <= p.s AND s.end_time > p.s
      LIMIT 1
    ) cur ON TRUE
    LEFT JOIN LATERAL (
      SELECT MIN(t) AS next_start FROM (
        SELECT s.start_time AS t FROM class_schedules s
        WHERE s.is_active AND s.classroom_id = c.classroom_id
          AND s.day_of_week = EXTRACT(ISODOW FROM p.d) AND s.start_time > p.s
        UNION ALL
        SELECT r.start_time FROM reservations r
        WHERE r.classroom_id = c.classroom_id AND r.reservation_date = p.d
          AND r.status IN ('pending', 'approved') AND r.start_time > p.s
      ) x
    ) nxt ON TRUE
    ORDER BY c.code");
  $stmt->execute([$date, $time, $end]);

  $prefix = ['NB' => 'new', 'MB' => 'main', 'CL' => 'lab'];
  $rooms = [];
  foreach ($stmt as $r) {
    if ($r['status'] == 'available') {
      $note = $r['next_start'] ? 'Free until ' . fmt_time($r['next_start']) : 'Free all day';
    } elseif ($r['status'] == 'pending') {
      $note = 'Waiting for approval';
    } elseif ($r['status'] == 'cancelled') {
      $note = 'Class cancelled';
    } else {
      $note = $r['who'] ? $r['who'] . ' until ' . fmt_time($r['ends_at']) : 'Reserved';
    }
    $rooms[] = [
      'code' => str_replace('-', ' ', $r['code']),
      'building' => $prefix[substr($r['code'], 0, 2)],
      'floor' => (int) $r['floor'],
      'status' => $r['status'],
      'note' => $note,
    ];
  }
  return $rooms;
}

function slot_label($s, $e)
{
  $a = strtotime($s);
  $b = strtotime($e);
  return date('A', $a) == date('A', $b)
    ? date('g:i', $a) . ' – ' . date('g:i A', $b)
    : date('g:i A', $a) . ' – ' . date('g:i A', $b);
}

function load_room_schedule(PDO $pdo, string $code, string $date): array
{
  $stmt = $pdo->prepare("
    WITH p AS (SELECT ?::date AS d)
    SELECT g.s, g.e,
           room_status(c.classroom_id, p.d, g.s, g.e) AS status,
           cls.subject, cls.who, cls.start_time AS class_start, cls.end_time AS class_end,
           res.subject AS res_subject, res.who AS res_who
    FROM classrooms c CROSS JOIN p
    CROSS JOIN (VALUES ('07:30'::time, '09:00'::time), ('09:00', '10:30'), ('10:30', '12:00'),
                       ('13:00', '14:30'), ('14:30', '16:00'), ('16:00', '17:30')) AS g(s, e)
    LEFT JOIN LATERAL (
      SELECT s2.subject, sec.name AS who, s2.start_time, s2.end_time
      FROM class_schedules s2 JOIN sections sec ON sec.section_id = s2.section_id
      WHERE s2.is_active AND s2.classroom_id = c.classroom_id
        AND s2.day_of_week = EXTRACT(ISODOW FROM p.d)
        AND s2.start_time < g.e AND s2.end_time > g.s
      LIMIT 1
    ) cls ON TRUE
    LEFT JOIN LATERAL (
      SELECT r.subject, sec.name AS who
      FROM reservations r JOIN sections sec ON sec.section_id = r.section_id
      WHERE r.classroom_id = c.classroom_id AND r.reservation_date = p.d
        AND r.status IN ('pending', 'approved')
        AND r.start_time < g.e AND r.end_time > g.s
      LIMIT 1
    ) res ON TRUE
    WHERE c.code = ?
    ORDER BY g.s");
  $stmt->execute([$date, str_replace(' ', '-', $code)]);

  $slots = [];
  foreach ($stmt as $r) {
    if ($r['status'] == 'available') {
      $details = 'No class scheduled';
    } elseif ($r['status'] == 'pending') {
      $details = 'Reservation pending · ' . $r['res_who'];
    } elseif ($r['subject']) {
      $details = $r['subject'] . ' · ' . $r['who'] . ($r['status'] == 'cancelled' ? ' (cancelled)' : '');
    } else {
      $details = 'Reserved · ' . $r['res_who'] . ' · ' . $r['res_subject'];
    }
    $slots[] = [
      'label' => slot_label($r['s'], $r['e']),
      'details' => $details,
      'status' => $r['status'],
      'start' => $r['s'],
      'end' => $r['e'],
      'section' => $r['who'],
      'class_start' => $r['class_start'],
      'class_end' => $r['class_end'],
    ];
  }
  return $slots;
}

$rooms = load_rooms($pdo, date('Y-m-d'), date('H:i'));

$sample_schedule = [
  ['label' => '7:30 – 9:00 AM', 'start' => '7:30 AM', 'end' => '9:00 AM', 'details' => '[Subject] · [Section]', 'status' => 'unavailable', 'action' => ''],
  ['label' => '9:00 – 10:30 AM', 'start' => '9:00 AM', 'end' => '10:30 AM', 'details' => 'No class scheduled', 'status' => 'available', 'action' => 'reserve'],
  ['label' => '10:30 AM – 12:00 PM', 'start' => '10:30 AM', 'end' => '12:00 PM', 'details' => 'Checking for conflicts', 'status' => 'pending', 'action' => ''],
  ['label' => '1:00 – 2:30 PM', 'start' => '1:00 PM', 'end' => '2:30 PM', 'details' => 'Cancellation reported', 'status' => 'cancelled', 'action' => ''],
  ['label' => '2:30 – 4:00 PM', 'start' => '2:30 PM', 'end' => '4:00 PM', 'details' => '[Subject] · [Section]', 'status' => 'unavailable', 'action' => 'report'],
  ['label' => '4:00 – 5:30 PM', 'start' => '4:00 PM', 'end' => '5:30 PM', 'details' => 'No class scheduled', 'status' => 'available', 'action' => 'reserve'],
];

$sample_requests = [
  ['room' => 'NB 101', 'date' => 'Dec 8, 2026', 'time' => '9:00 – 10:30 AM', 'type' => 'Reservation', 'status' => 'approved', 'can_withdraw' => true],
  ['room' => 'NB 104', 'date' => 'Dec 7, 2026', 'time' => '2:30 – 4:00 PM', 'type' => 'Cancellation report', 'status' => 'cancelled', 'can_withdraw' => false],
  ['room' => 'NB 106', 'date' => 'Dec 7, 2026', 'time' => '10:30 AM – 12:00 PM', 'type' => 'Reservation', 'status' => 'approved', 'can_withdraw' => false],
  ['room' => 'NB 103', 'date' => 'Dec 4, 2026', 'time' => '1:00 – 2:30 PM', 'type' => 'Reservation', 'status' => 'approved', 'can_withdraw' => false],
  ['room' => 'NB 102', 'date' => 'Dec 3, 2026', 'time' => '7:30 – 9:00 AM', 'type' => 'Reservation', 'status' => 'rejected', 'can_withdraw' => false],
  ['room' => 'NB 105', 'date' => 'Dec 2, 2026', 'time' => '1:00 – 2:30 PM', 'type' => 'Cancellation report', 'status' => 'confirmed', 'can_withdraw' => false],
  ['room' => 'NB 101', 'date' => 'Dec 1, 2026', 'time' => '4:00 – 5:30 PM', 'type' => 'Reservation', 'status' => 'approved', 'can_withdraw' => false],
  ['room' => 'NB 103', 'date' => 'Nov 30, 2026', 'time' => '7:30 – 9:00 AM', 'type' => 'Reservation', 'status' => 'withdrawn', 'can_withdraw' => false],
];

$sample_notifications = [
  ['status' => 'cancelled', 'message' => 'Your cancellation report for NB 104 is waiting for your class president.', 'date' => 'Dec 7'],
  ['status' => 'approved', 'message' => 'Your reservation for NB 103 was approved automatically.', 'date' => 'Dec 4'],
  ['status' => 'rejected', 'message' => 'Your reservation for NB 102 was rejected: schedule conflict.', 'date' => 'Dec 3'],
  ['status' => 'confirmed', 'message' => 'Your cancellation report for NB 105 was confirmed by your class president.', 'date' => 'Dec 2'],
  ['status' => 'approved', 'message' => 'Your reservation for NB 101 was approved automatically.', 'date' => 'Dec 1'],
  ['status' => 'approved', 'message' => 'Your reservation for NB 106 was approved automatically.', 'date' => 'Nov 30'],
  ['status' => 'rejected', 'message' => 'Your reservation for NB 104 was rejected: schedule conflict.', 'date' => 'Nov 29'],
  ['status' => 'confirmed', 'message' => 'Your cancellation report for NB 102 was confirmed by your class president.', 'date' => 'Nov 28'],
];
