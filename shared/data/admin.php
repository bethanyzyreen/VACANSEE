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
    $res_where = $past_only ? 'WHERE (r.reservation_date + r.end_time) < ?::timestamp' : '';
  $cr_where = $past_only ? 'WHERE (cr.class_date + s.end_time) < ?::timestamp' : '';
  $stmt = $pdo->prepare("
    SELECT * FROM (
      (SELECT c.code, r.reservation_date AS d, r.start_time, r.end_time, sec.name AS section,
              'Reservation' AS type, r.status::text AS status, r.created_at
       FROM reservations r JOIN classrooms c USING (classroom_id) JOIN sections sec ON sec.section_id = r.section_id
       $res_where
       ORDER BY r.created_at DESC LIMIT $limit)
      UNION ALL
      (SELECT c.code, cr.class_date, s.start_time, s.end_time, sec.name,
              'Cancellation report', cr.status::text, cr.created_at
       FROM cancellation_reports cr JOIN class_schedules s USING (schedule_id)
       JOIN classrooms c ON c.classroom_id = s.classroom_id JOIN sections sec ON sec.section_id = s.section_id
       $cr_where
       ORDER BY cr.created_at DESC LIMIT $limit)
    ) a
    ORDER BY created_at DESC LIMIT $limit");
  $now = date('Y-m-d H:i:s');
  $stmt->execute($past_only ? [$now, $now] : []);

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
