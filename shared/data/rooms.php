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

$rooms = [
  ['code' => 'NB 101', 'building' => 'new', 'floor' => 1, 'status' => 'available', 'note' => 'Free until 1 PM'],
  ['code' => 'NB 102', 'building' => 'new', 'floor' => 1, 'status' => 'unavailable', 'note' => 'BSIT 3-1 until 11 AM'],
  ['code' => 'NB 103', 'building' => 'new', 'floor' => 1, 'status' => 'available', 'note' => 'Free until 1 PM'],
  ['code' => 'NB 201', 'building' => 'new', 'floor' => 2, 'status' => 'available', 'note' => 'Free until 12 PM'],
  ['code' => 'NB 202', 'building' => 'new', 'floor' => 2, 'status' => 'unavailable', 'note' => 'BSIT 2-1 until 10 AM'],
  ['code' => 'NB 203', 'building' => 'new', 'floor' => 2, 'status' => 'available', 'note' => 'Free until 2 PM'],
  ['code' => 'NB 204', 'building' => 'new', 'floor' => 2, 'status' => 'cancelled', 'note' => 'Waiting for president'],
  ['code' => 'NB 205', 'building' => 'new', 'floor' => 2, 'status' => 'unavailable', 'note' => 'BSIT 2-2 until 1 PM'],
  ['code' => 'NB 206', 'building' => 'new', 'floor' => 2, 'status' => 'available', 'note' => 'Free until 3 PM'],
  ['code' => 'NB 207', 'building' => 'new', 'floor' => 2, 'status' => 'pending', 'note' => 'Waiting for approval'],
  ['code' => 'NB 301', 'building' => 'new', 'floor' => 3, 'status' => 'unavailable', 'note' => 'BSIT 3-2 until 9 AM'],
  ['code' => 'NB 302', 'building' => 'new', 'floor' => 3, 'status' => 'available', 'note' => 'Free until 11 AM'],
  ['code' => 'NB 303', 'building' => 'new', 'floor' => 3, 'status' => 'available', 'note' => 'Free until 1 PM'],
  ['code' => 'NB 304', 'building' => 'new', 'floor' => 3, 'status' => 'unavailable', 'note' => 'BSIT 4-1 until 12 PM'],
  ['code' => 'NB 305', 'building' => 'new', 'floor' => 3, 'status' => 'pending', 'note' => 'Waiting for approval'],
  ['code' => 'NB 306', 'building' => 'new', 'floor' => 3, 'status' => 'available', 'note' => 'Free until 2 PM'],
  ['code' => 'NB 307', 'building' => 'new', 'floor' => 3, 'status' => 'available', 'note' => 'Free until 4 PM'],
  ['code' => 'NB 401', 'building' => 'new', 'floor' => 4, 'status' => 'available', 'note' => 'Free until 10 AM'],
  ['code' => 'NB 402', 'building' => 'new', 'floor' => 4, 'status' => 'available', 'note' => 'Free until 1 PM'],
  ['code' => 'NB 403', 'building' => 'new', 'floor' => 4, 'status' => 'unavailable', 'note' => 'BSIT 1-1 until 11 AM'],
  ['code' => 'NB 404', 'building' => 'new', 'floor' => 4, 'status' => 'available', 'note' => 'Free until 3 PM'],
  ['code' => 'NB 405', 'building' => 'new', 'floor' => 4, 'status' => 'unavailable', 'note' => 'BSIT 1-2 until 2 PM'],
  ['code' => 'NB 406', 'building' => 'new', 'floor' => 4, 'status' => 'available', 'note' => 'Free until 5 PM'],
  ['code' => 'NB 407', 'building' => 'new', 'floor' => 4, 'status' => 'available', 'note' => 'Free until 12 PM'],
  ['code' => 'MB 101', 'building' => 'main', 'floor' => 1, 'status' => 'available', 'note' => 'Free until 12 PM'],
  ['code' => 'MB 102', 'building' => 'main', 'floor' => 1, 'status' => 'unavailable', 'note' => 'BSEE 1-2 until 10 AM'],
  ['code' => 'MB 103', 'building' => 'main', 'floor' => 1, 'status' => 'pending', 'note' => 'Waiting for approval'],
  ['code' => 'MB 104', 'building' => 'main', 'floor' => 1, 'status' => 'available', 'note' => 'Free until 2 PM'],
  ['code' => 'MB 201', 'building' => 'main', 'floor' => 2, 'status' => 'available', 'note' => 'Free until 1 PM'],
  ['code' => 'MB 202', 'building' => 'main', 'floor' => 2, 'status' => 'unavailable', 'note' => 'BSEE 2-1 until 11 AM'],
  ['code' => 'MB 203', 'building' => 'main', 'floor' => 2, 'status' => 'available', 'note' => 'Free until 3 PM'],
  ['code' => 'CL 205', 'building' => 'lab', 'floor' => 2, 'status' => 'available', 'note' => 'Free until 1 PM'],
  ['code' => 'CL 206', 'building' => 'lab', 'floor' => 2, 'status' => 'unavailable', 'note' => 'BSIT 3-2 until 12 PM'],
  ['code' => 'CL 207', 'building' => 'lab', 'floor' => 2, 'status' => 'available', 'note' => 'Free until 4 PM'],
];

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