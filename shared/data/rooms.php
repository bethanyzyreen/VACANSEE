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

foreach ($pdo->query("SELECT * FROM fn_classrooms()") as $c) {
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
  $stmt = $pdo->prepare("SELECT * FROM fn_room_overview(?, ?)");
  $stmt->execute([$date, $time]);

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
  $stmt = $pdo->prepare("SELECT * FROM fn_room_busy_slots(?, ?)");
  $stmt->execute([$code, $date]);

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
  $stmt = $pdo->prepare("SELECT * FROM fn_room_slot_details(?, ?, ?, ?)");

  $slots = [];
  foreach ($times as [$from, $to]) {
    $stmt->execute([$code, $date, $from, $to]);
    $r = $stmt->fetch();
    if (!$r) {
      continue;
    }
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
      'label' => slot_label($from, $to),
      'details' => $details,
      'status' => $r['status'],
      'start' => $from . ':00',
      'end' => $to . ':00',
      'section' => $r['who'],
      'class_start' => $r['class_start'],
      'class_end' => $r['class_end'],
    ];
  }
  return $slots;
}

$rooms = load_rooms($pdo, date('Y-m-d'), date('H:i'));