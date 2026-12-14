<?php
function load_activity(PDO $pdo, bool $past_only = false, int $limit = 50): array
{
  $styles = [
    'approved' => ['Approved', 'circle-check-big', 'status-available'],
    'confirmed' => ['Confirmed', 'circle-check-big', 'status-available'],
    'pending' => ['Pending', 'hourglass', 'status-pending'],
    'rejected' => ['Rejected', 'circle-x', 'status-rejected'],
    'cancelled' => ['Cancelled', 'calendar-x', 'status-cancelled'],
  ];
  $stmt = $pdo->prepare("SELECT * FROM fn_activity_feed(?, ?)");
  $stmt->execute([$past_only ? 'true' : 'false', $limit]);

  $rows = [];
  foreach ($stmt as $r) {
    [$label, $icon, $class] = $styles[$r['status']] ?? [ucfirst($r['status']), 'clock', 'status-unavailable'];
    $rows[] = [
      'room' => str_replace('-', ' ', $r['code']),
      'date' => date('M j', strtotime($r['d'])),
      'time' => slot_label($r['start_time'], $r['end_time']),
      'section' => $r['section'],
      'details' => $r['section'] . ' · ' . $r['type'],
      'status' => $label,
      'icon' => $icon,
      'class' => $class,
    ];
  }
  return $rows;
}
