<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

$today = date('Y-m-d');
$date = $today;
if (
  isset($_GET['date']) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $_GET['date'], $m)
  && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $_GET['date'] >= $today
) {
  $date = $_GET['date'];
}

executeQuery("CALL expire_cancellation_reports(?::timestamp)", [date('Y-m-d H:i:s')]);

$section = $account['section'];

// send the report after the rep confirms it in the pop up
if (($_SERVER['REQUEST_METHOD'] ?? '') == 'POST') {
  $class = executeQuery("SELECT s.schedule_id, s.start_time, s.end_time, c.code, s.section_id
    FROM class_schedules s JOIN classrooms c USING (classroom_id) JOIN sections sec ON sec.section_id = s.section_id
    WHERE s.schedule_id = ? AND sec.name = ? AND s.is_active AND s.day_of_week = EXTRACT(ISODOW FROM ?::date)",
    [(int) ($_POST['schedule_id'] ?? 0), $section, $date])->fetch();

  if (!$class || ($_POST['date'] ?? '') !== $date || strtotime("$date $class[start_time]") <= time()) {
    $_SESSION['schedule_error'] = "This class can no longer be reported. You can only report a cancellation before the class starts.";
  } else {
    $room = str_replace('-', ' ', $class['code']);
    $when = "$room on " . date('M j', strtotime($date)) . ", " . slot_label($class['start_time'], $class['end_time']);
    try {
      $pdo->beginTransaction();
      $pdo->prepare("INSERT INTO cancellation_reports (schedule_id, class_date, user_id, reason) VALUES (?, ?, ?, ?)")
        ->execute([$class['schedule_id'], $date, $_SESSION['user_id'], 'No reason given']);
      $pdo->prepare("CALL notify_section_and_admins(?::int, ?)")
        ->execute([$class['section_id'], mb_substr("$section sent a cancellation report for $when. Waiting for the class president to confirm or reject it before the class starts.", 0, 255)]);
      $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)")
        ->execute([$_SESSION['user_id'], mb_substr("Submitted cancellation report ($section, $when)", 0, 255)]);
      $pdo->commit();
      $_SESSION['schedule_sent'] = $when;
    } catch (PDOException $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      $_SESSION['schedule_error'] = $e->getCode() == '23505'
        ? "A report for this class on that date already exists."
        : "Could not send the report. Please try again.";
    }
  }
  header("Location: schedule.php?date=" . urlencode($date));
  exit;
}

$sent = $_SESSION['schedule_sent'] ?? '';
$error = $_SESSION['schedule_error'] ?? '';
unset($_SESSION['schedule_sent'], $_SESSION['schedule_error']);

// classes of this section on the chosen day, with the latest report for that date
$classes = executeQuery("SELECT s.schedule_id, s.subject, s.instructor, s.start_time, s.end_time, c.code, cr.status AS report
  FROM class_schedules s
  JOIN classrooms c USING (classroom_id)
  JOIN sections sec ON sec.section_id = s.section_id
  LEFT JOIN LATERAL (
    SELECT status FROM cancellation_reports
    WHERE schedule_id = s.schedule_id AND class_date = ?::date
    ORDER BY report_id DESC LIMIT 1
  ) cr ON TRUE
  WHERE sec.name = ? AND s.is_active AND s.day_of_week = EXTRACT(ISODOW FROM ?::date)
  ORDER BY s.start_time", [$date, $section, $date])->fetchAll();

$report_states = [
  'pending' => ['label' => 'Report pending', 'icon' => 'hourglass', 'class' => 'status-pending'],
  'confirmed' => ['label' => 'Cancelled', 'icon' => 'calendar-x', 'class' => 'status-cancelled'],
  'rejected' => ['label' => 'Report rejected', 'icon' => 'circle-x', 'class' => 'status-rejected'],
  'expired' => ['label' => 'Report expired', 'icon' => 'clock', 'class' => 'status-unavailable'],
];

$title = "Schedule";
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'rep-schedule'); ?>

    <main class="flex-grow-1 d-flex flex-column px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <div class="d-flex align-items-center gap-3 mb-4">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="calendar-days" width="26" height="26"></i>
        </div>
        <div>
          <h1 class="page-title fw-bold text-brand mb-0">Schedule</h1>
          <div class="text-muted-brand"><?php echo htmlspecialchars($section) ?> · <?php echo date('l, M j, Y', strtotime($date)) ?></div>
        </div>
      </div>

      <form method="get" action="class_rep/schedule.php" class="align-self-end bg-white border rounded-3 px-3 py-2 fw-semibold small mb-3">
        <input type="date" name="date" aria-label="Choose a date" min="<?php echo $today ?>" value="<?php echo $date ?>"
          onchange="this.form.requestSubmit()" class="border-0 bg-transparent fw-semibold">
      </form>

      <?php if ($error != '') { ?>
        <div class="alert alert-danger d-flex align-items-center gap-2 py-2 mb-3" role="alert">
          <i data-lucide="triangle-alert" width="20" height="20"></i>
          <div><?php echo htmlspecialchars($error) ?></div>
        </div>
      <?php } ?>

      <?php if (!$classes) { ?>
        <div class="bg-white border rounded-4 text-center text-muted-brand py-5 px-3">
          No classes on <?php echo date('l, M j', strtotime($date)) ?>. Pick another day.
        </div>
      <?php } else { ?>
        <div class="room-schedule-list rep-schedule">
          <div class="room-schedule-heading d-none d-lg-grid">
            <div>Time</div>
            <div>Class</div>
            <div>Room</div>
            <div>Status</div>
            <div>Action</div>
          </div>
          <?php foreach ($classes as $c) {
            $room_code = str_replace('-', ' ', $c['code']);
            $time_label = slot_label($c['start_time'], $c['end_time']);
            $upcoming = strtotime("$date $c[start_time]") > time();
            $state = $report_states[$c['report'] ?? ''] ?? ($upcoming
              ? ['label' => 'Scheduled', 'icon' => 'calendar-check', 'class' => 'status-available']
              : ['label' => 'Started', 'icon' => 'clock', 'class' => 'status-unavailable']);
            $can_report = $upcoming && !in_array($c['report'], ['pending', 'confirmed']);
          ?>
            <div class="room-schedule-row">
              <div class="room-schedule-time"><span class="d-lg-none room-schedule-label">Time</span><strong><?php echo htmlspecialchars($time_label) ?></strong></div>
              <div><span class="d-lg-none room-schedule-label">Class</span><?php echo htmlspecialchars($c['subject']) ?>
                <?php if ($c['instructor']) { ?>
                  <div class="small text-muted-brand"><?php echo htmlspecialchars($c['instructor']) ?></div>
                <?php } ?>
              </div>
              <div><span class="d-lg-none room-schedule-label">Room</span><?php echo htmlspecialchars($room_code) ?></div>
              <div><span class="d-lg-none room-schedule-label">Status</span>
                <span class="status-pill <?php echo $state['class'] ?> badge badge-lg rounded-pill fw-semibold px-3 py-2 d-inline-flex align-items-center gap-2">
                  <i data-lucide="<?php echo $state['icon'] ?>" width="16" height="16"></i><?php echo $state['label'] ?>
                </span>
              </div>
              <div>
                <?php if ($can_report) { ?>
                  <button type="button" data-bs-toggle="modal" data-bs-target="#confirm-report"
                    data-id="<?php echo (int) $c['schedule_id'] ?>"
                    data-summary="<?php echo htmlspecialchars($c['subject'] . ' in ' . $room_code) ?>"
                    data-when="<?php echo htmlspecialchars(date('l, M j', strtotime($date)) . ', ' . $time_label) ?>"
                    class="btn btn-outline-brand fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2">
                    <i data-lucide="flag" width="18" height="18"></i>Report cancellation
                  </button>
                <?php } ?>
              </div>
            </div>
          <?php } ?>
        </div>
      <?php } ?>
    </main>
  </div>

  <div class="modal fade" id="confirm-report" tabindex="-1" aria-labelledby="confirm-report-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" action="class_rep/schedule.php?date=<?php echo $date ?>" data-native-navigation class="modal-content border-0 rounded-4 p-4 text-center">
        <input type="hidden" name="date" value="<?php echo $date ?>">
        <input type="hidden" name="schedule_id" id="report-id">
        <div class="bg-brand-soft text-brand rounded-circle d-flex align-items-center justify-content-center icon-lg mx-auto mb-3">
          <i data-lucide="flag" width="26" height="26"></i>
        </div>
        <h2 class="fs-4 fw-bold text-brand mb-2" id="confirm-report-title">Report this class as cancelled?</h2>
        <div class="fw-semibold" id="report-summary"></div>
        <div class="text-muted-brand mb-3" id="report-when"></div>
        <p class="small mb-4">Your class president must confirm it before the class starts. If they don't, the report expires and the class stays on the schedule.</p>
        <div class="row g-2">
          <div class="col-6"><button type="button" class="btn btn-outline-brand fw-semibold w-100" data-bs-dismiss="modal">Keep class</button></div>
          <div class="col-6"><button type="submit" class="btn btn-brand text-white fw-semibold w-100">Yes, report it</button></div>
        </div>
      </form>
    </div>
  </div>

  <?php if ($sent != '') { ?>
    <div class="modal fade" id="report-sent" tabindex="-1" aria-labelledby="report-sent-title" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 p-4 text-center">
          <div class="status-available status-soft rounded-circle d-flex align-items-center justify-content-center icon-lg mx-auto mb-3">
            <i data-lucide="circle-check-big" width="28" height="28"></i>
          </div>
          <h2 class="fs-4 fw-bold text-brand mb-2" id="report-sent-title">Report sent. Thank you!</h2>
          <p class="mb-2">Your class president has been notified about <strong><?php echo htmlspecialchars($sent) ?></strong>.</p>
          <p class="small text-muted-brand mb-4">The class shows as "Report pending" until they decide. You'll get a notification with the result.</p>
          <button type="button" class="btn btn-brand text-white fw-semibold w-100" data-bs-dismiss="modal">Got it</button>
        </div>
      </div>
    </div>
  <?php } ?>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
  <script>
    document.getElementById("confirm-report").addEventListener("show.bs.modal", function(event) {
      var button = event.relatedTarget;
      document.getElementById("report-id").value = button.dataset.id;
      document.getElementById("report-summary").textContent = button.dataset.summary;
      document.getElementById("report-when").textContent = button.dataset.when;
    });
    if (document.getElementById("report-sent")) {
      new bootstrap.Modal(document.getElementById("report-sent")).show();
    }
  </script>
</body>

</html>