<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

$me = executeQuery("SELECT section_id FROM users WHERE user_id = ?", [$_SESSION['user_id']])->fetch();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['reservation_id'], $_POST['decision'])) {
  $decision = $_POST['decision'];
  if (in_array($decision, ['cancelled'], true)) {
    $done = executeQuery(
      "UPDATE reservations r SET status = 'cancelled'
      FROM classrooms c
      WHERE c.classroom_id = r.classroom_id AND r.reservation_id = ? AND r.section_id = ?
        AND r.status = 'approved' AND (r.reservation_date + r.start_time) > ?::timestamp
      RETURNING r.user_id, c.code, r.reservation_date, r.start_time, r.end_time",
      [(int) $_POST['reservation_id'], $me['section_id'], date('Y-m-d H:i:s')]
    )->fetch();
    if ($done) {
      $when = str_replace('-', ' ', $done['code']) . " on " . date('M j', strtotime($done['reservation_date'])) . ", " . slot_label($done['start_time'], $done['end_time']);
      $notify = $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
      $notify->execute([$done['user_id'], "Your reservation for $when was $decision by your class president."]);
      $notify->execute([$_SESSION['user_id'], "The reservation for $when was $decision by you."]);
      $pdo->prepare("INSERT INTO notifications (user_id, message) SELECT user_id, ? FROM users WHERE role = 'admin'")
        ->execute(["The reservation for $when was $decision by the class president."]);
      $_SESSION['cancellation_reports_notice'] = "Reservation for $when was $decision.";
    }
  }
  header('Location: cancellation_reports.php');
  exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['report_index'], $_POST['decision'])
  && in_array($_POST['decision'], ['confirmed', 'rejected'], true)
) {
  $id = (int) $_POST['report_index'];
  $decision = $_POST['decision'];
  $report = executeQuery("SELECT cr.user_id, cr.class_date, c.code, s.start_time, s.end_time
    FROM cancellation_reports cr
    JOIN class_schedules s USING (schedule_id)
    JOIN classrooms c ON c.classroom_id = s.classroom_id
    WHERE cr.report_id = ? AND cr.status = 'pending' AND s.section_id = ?", [$id, $me['section_id']])->fetch();

  if ($report) {
    $room = str_replace('-', ' ', $report['code']);
    $day = date('M j', strtotime($report['class_date']));
    $pdo->beginTransaction();
    $pdo->prepare("UPDATE cancellation_reports SET status = ?, confirmed_by = ?, decided_at = CURRENT_TIMESTAMP WHERE report_id = ?")
      ->execute([$decision, $_SESSION['user_id'], $id]);

    $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")
      ->execute([$report['user_id'], "Your cancellation report for $room on $day was $decision by your class president."]);
    $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)")
      ->execute([$_SESSION['user_id'], ucfirst($decision) . " cancellation report #$id ($room, $day)"]);
    $pdo->commit();
    $_SESSION['cancellation_reports_notice'] = "Report for $room on $day was $decision.";
  }
  header('Location: cancellation_reports.php');
  exit;
}

$reports = [];
$stmt = executeQuery("SELECT cr.report_id, c.code, cr.class_date, s.start_time, s.end_time, sec.name AS section, cr.reason
  FROM cancellation_reports cr
  JOIN class_schedules s USING (schedule_id)
  JOIN classrooms c ON c.classroom_id = s.classroom_id
  JOIN sections sec ON sec.section_id = s.section_id
  WHERE cr.status = 'pending' AND s.section_id = ?
  ORDER BY cr.class_date, s.start_time", [$me['section_id']]);
foreach ($stmt as $r) {
  $reports[] = [
    'id' => $r['report_id'],
    'field' => 'report_index',
    'no' => 'rejected',
    'no_label' => 'Reject',
    'type' => 'Cancellation report',
    'room' => str_replace('-', ' ', $r['code']),
    'date' => date('M j', strtotime($r['class_date'])),
    'time' => slot_label($r['start_time'], $r['end_time']),
    'section' => $r['section'],
    'reason' => $r['reason'],
  ];
}

$stmt = executeQuery(
  "SELECT r.reservation_id AS id, c.code, r.reservation_date AS d, r.start_time, r.end_time, r.subject, r.purpose, u.full_name
  FROM reservations r JOIN classrooms c USING (classroom_id) JOIN users u ON u.user_id = r.user_id
  WHERE r.section_id = ? AND u.role = 'class_rep' AND r.status = 'approved'
    AND (r.reservation_date + r.start_time) > ?::timestamp
  ORDER BY r.reservation_date, r.start_time",
  [$me['section_id'], date('Y-m-d H:i:s')]
);
foreach ($stmt as $r) {
  $reports[] = [
    'field' => 'reservation_id',
    'no' => 'cancelled',
    'no_label' => 'Cancel',
    'type' => 'Reservation',
    'id' => $r['id'],
    'room' => str_replace('-', ' ', $r['code']),
    'date' => date('M j', strtotime($r['d'])),
    'time' => slot_label($r['start_time'], $r['end_time']),
    'section' => $r['full_name'],
    'reason' => "{$r['subject']} · {$r['purpose']}",
  ];
}

$notice = $_SESSION['cancellation_reports_notice'] ?? '';
unset($_SESSION['cancellation_reports_notice']);
$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$title = 'Cancellation Reports';
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'cancel-reports'); ?>

    <main class="flex-grow-1 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5 d-flex flex-column gap-3">
      <div class="d-flex align-items-center gap-3 mb-1">
        <div class="bg-brand text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="calendar-x" width="26" height="26"></i>
        </div>
        <div>
          <h1 class="page-title fw-bold text-brand mb-0">Cancellation Reports</h1>
          <div class="text-muted-brand">Confirm or reject reports from your section's class representatives</div>
        </div>
      </div>

      <?php if ($notice !== '') { ?>
        <div class="toast-container position-fixed bottom-0 end-0 p-3">
          <div id="cancellation-report-toast" class="toast text-bg-success border-0" role="status" aria-live="polite" aria-atomic="true">
            <div class="d-flex">
              <div class="toast-body d-flex align-items-center gap-2">
                <i data-lucide="circle-check-big" width="20" height="20"></i>
                <?php echo $escape($notice) ?>
              </div>
              <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
          </div>
        </div>
      <?php } ?>

      <div class="cancellation-report-list">
        <div class="cancellation-report-heading d-none d-xl-grid" aria-hidden="true">
          <div>Room</div>
          <div>Date</div>
          <div>Time</div>
          <div>Section and reason</div>
          <div>Actions</div>
        </div>

        <?php if ($reports) { ?>
          <?php foreach ($reports as $report) { ?>
            <article class="cancellation-report-row">
              <div class="report-room"><span class="d-xl-none report-label">Room</span><strong class="d-inline-flex align-items-center gap-2"><i data-lucide="door-open" width="18" height="18"></i><?php echo $escape($report['room']) ?></strong></div>
              <div><span class="d-xl-none report-label">Date</span><?php echo $escape($report['date']) ?></div>
              <div><span class="d-xl-none report-label">Time</span><?php echo $escape($report['time']) ?></div>
              <div><span class="d-xl-none report-label">Section and reason</span><strong><?php echo $escape($report['type']) ?></strong> · <?php echo $escape($report['section']) ?> · <?php echo $escape($report['reason']) ?></div>
              <div class="report-actions">
                <span class="d-xl-none report-label">Actions</span>
                <div class="d-flex gap-2">
                  <?php if ($report['field'] == 'report_index') { ?>
                    <form method="post" class="m-0 flex-fill">
                      <input type="hidden" name="<?php echo $report['field'] ?>" value="<?php echo (int) $report['id'] ?>">
                      <input type="hidden" name="decision" value="confirmed">
                      <button type="submit" class="btn btn-brand text-white fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2 report-action-button"><i data-lucide="check" width="18" height="18"></i>Confirm</button>
                    </form>
                  <?php } ?>
                  <form method="post" class="m-0 flex-fill">
                    <input type="hidden" name="<?php echo $report['field'] ?>" value="<?php echo (int) $report['id'] ?>">
                    <input type="hidden" name="decision" value="<?php echo $report['no'] ?>">
                    <button type="submit" class="btn btn-outline-brand fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2 report-action-button"><i data-lucide="x" width="18" height="18"></i><?php echo $report['no_label'] ?></button>
                  </form>
                </div>
              </div>
            </article>
          <?php } ?>
        <?php } else { ?>
          <div class="bg-white border rounded-4 p-4 text-center text-muted-brand">There are no cancellation reports waiting for confirmation.</div>
        <?php } ?>
      </div>
    </main>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
  <?php if ($notice !== '') { ?>
    <script>
      bootstrap.Toast.getOrCreateInstance(document.getElementById('cancellation-report-toast'), {
        delay: 5000
      }).show();
    </script>
  <?php } ?>
</body>

</html>