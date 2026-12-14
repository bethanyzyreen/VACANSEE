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

function building_key(string $code): string
{
  $prefix = explode('-', $code)[0];
  return ['NB' => 'new', 'MB' => 'main', 'CL' => 'lab'][$prefix] ?? strtolower($prefix);
}

foreach ($pdo->query("SELECT code, building_name, floor FROM classrooms ORDER BY code") as $c) {
  $key = building_key($c['code']);
  if (!isset($buildings[$key])) {
    $buildings[$key] = ['name' => $c['building_name'], 'icon' => 'building-2', 'floors' => []];
  }
  if (!in_array((int) $c['floor'], $buildings[$key]['floors'], true)) {
    $buildings[$key]['floors'][] = (int) $c['floor'];
    sort($buildings[$key]['floors']);
  }
  $ordinals[(int) $c['floor']] ??= $c['floor'] . 'th';
}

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
      'building' => building_key($r['code']),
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

function room_time_slots(PDO $pdo, string $code, string $date): array
{
  $stmt = $pdo->prepare("
    SELECT s.start_time, s.end_time FROM class_schedules s JOIN classrooms c USING (classroom_id)
    WHERE c.code = ? AND s.is_active AND s.day_of_week = EXTRACT(ISODOW FROM ?::date)
    UNION
    SELECT r.start_time, r.end_time FROM reservations r JOIN classrooms c USING (classroom_id)
    WHERE c.code = ? AND r.reservation_date = ?::date AND r.status IN ('pending', 'approved')
    ORDER BY 1, 2");
  $stmt->execute([$code, $date, $code, $date]);

  $slots = [];
  $busy = [];
  foreach ($stmt as $r) {
    $b = [substr($r['start_time'], 0, 5), substr($r['end_time'], 0, 5)];
    $busy[] = $b;
    $slots[] = $b;
  }

  $usual = [['07:30', '09:00'], ['09:00', '10:30'], ['10:30', '12:00'], ['13:00', '14:30'], ['14:30', '16:00'], ['16:00', '17:30']];
  foreach ($usual as [$from, $end]) {
    foreach ($busy as [$s, $e]) {
      if ($s < $end && $e > $from) {
        if ($s > $from) {
          $slots[] = [$from, $s];
        }
        $from = max($from, $e);
      }
    }
    if ($from < $end) {
      $slots[] = [$from, $end];
    }
  }
  sort($slots);
  return $slots;
}

function load_room_schedule(PDO $pdo, string $code, string $date): array
{
  $code = str_replace(' ', '-', $code);
  $times = room_time_slots($pdo, $code, $date);
  $values = implode(', ', array_fill(0, count($times), '(?::time, ?::time)'));

  $stmt = $pdo->prepare("
    WITH p AS (SELECT ?::date AS d)
    SELECT g.s, g.e,
           room_status(c.classroom_id, p.d, g.s, g.e) AS status,
           cls.subject, cls.who, cls.start_time AS class_start, cls.end_time AS class_end,
           res.subject AS res_subject, res.who AS res_who
    FROM classrooms c CROSS JOIN p
    CROSS JOIN (VALUES $values) AS g(s, e)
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
  $stmt->execute(array_merge([$date], array_merge(...$times), [$code]));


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