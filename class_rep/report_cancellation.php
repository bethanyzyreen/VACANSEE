<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

$report_types = [
  'cancelled' => 'Cancelled class',
  'moved_room' => 'Moved to another room',
  'moved_time' => 'Moved to another time',
];

$room_code = trim($_POST['room'] ?? ($_GET['room'] ?? 'NB 101'));
if ($room_code == '') {
  $room_code = 'NB 101';
}

$building = 'new';
foreach ($rooms as $r) {
  if (strcasecmp($r['code'], $room_code) == 0) {
    $room_code = $r['code'];
    $building = $r['building'];
    break;
  }
}

$date_value = trim($_POST['date'] ?? ($_GET['date'] ?? date('M j, Y')));
$time_value = trim($_POST['time'] ?? ($_GET['time'] ?? '2:30 – 4:00 PM'));

$section = $account['section'];
$stmt = $pdo->prepare("SELECT DISTINCT c.start_time, c.end_time FROM class_schedules c JOIN sections s USING (section_id)
  WHERE s.name = ? AND c.is_active ORDER BY 1");
$stmt->execute([$section]);
$times = [];
foreach ($stmt->fetchAll() as $t) {
  $times[] = slot_label($t['start_time'], $t['end_time']);
}
$report_type = trim($_POST['type'] ?? 'cancelled');
$reason = trim($_POST['reason'] ?? '');

$error = "";

if (($_SERVER['REQUEST_METHOD'] ?? '') == 'POST') {
  if ($room_code == '' || $date_value == '' || $time_value == '' || $section == '' || $reason == '') {
    $error = "Please fill in all report fields.";
  } elseif (!isset($report_types[$report_type])) {
    $error = "Please choose a valid report type.";
  } elseif (strtotime($date_value) === false || date('Y-m-d', strtotime($date_value)) < date('Y-m-d')) {
    $error = "Please choose a valid date that is not in the past.";
  } else {
    $day = date('Y-m-d', strtotime($date_value));
    $classes = executeQuery("SELECT s.schedule_id, s.start_time, s.end_time
      FROM class_schedules s JOIN classrooms c USING (classroom_id) JOIN sections sec ON sec.section_id = s.section_id
      WHERE s.is_active AND sec.name = ? AND c.code = ? AND s.day_of_week = EXTRACT(ISODOW FROM ?::date)",
      [$section, str_replace(' ', '-', $room_code), $day]);

    $schedule_id = null;
    foreach ($classes as $class) {
      if (slot_label($class['start_time'], $class['end_time']) === $time_value) {
        $schedule_id = $class['schedule_id'];
      }
    }

    if (!$schedule_id) {
      $error = "Your section has no class in that room on that day and time.";
    } elseif (executeQuery("SELECT 1 FROM cancellation_reports WHERE schedule_id = ? AND class_date = ?::date AND status IN ('pending', 'confirmed')", [$schedule_id, $day])->fetchColumn()) {
      $error = "This class was already reported for that date.";
    } else {
      executeQuery("INSERT INTO cancellation_reports (schedule_id, user_id, class_date, reason, status) VALUES (?, ?, ?::date, ?, 'pending')",
        [$schedule_id, $_SESSION['user_id'], $day, $report_types[$report_type] . ': ' . $reason]);
      $_SESSION['request_notice'] = "Report sent to your class president.";
      header("Location: my_requests.php");
      exit;
    }
  }
}

$title = "Report Cancellation";
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, $building, $user); ?>

    <main class="flex-grow-1 d-flex flex-column justify-content-center px-4 px-lg-5 pt-2 pb-4 pt-lg-4">
      <a href="rooms/room_details.php?room=<?php echo urlencode($room_code) ?>"
        class="d-inline-flex align-items-center gap-2 text-decoration-none fw-semibold small mb-2">
        <i data-lucide="arrow-left" width="16" height="16"></i>Back to Room <?php echo htmlspecialchars($room_code) ?>
      </a>

      <div class="d-flex align-items-center gap-3 mb-3">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="flag" width="26" height="26"></i>
        </div>
        <div>
          <h1 class="page-title fw-bold text-brand mb-0">Report Cancellation / Change</h1>
          <div class="text-muted-brand">Your class president will confirm this before the schedule is updated</div>
        </div>
      </div>

      <form method="post">
        <div class="reservation-card bg-white p-4 px-md-5">
          <?php if ($error != "") { ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 py-2 mb-3" role="alert">
              <i data-lucide="triangle-alert" width="20" height="20"></i>
              <div><?php echo htmlspecialchars($error) ?></div>
            </div>
          <?php } ?>

          <h2 class="fs-5 fw-bold text-brand mb-3">Affected schedule</h2>

          <div class="row g-3">
            <div class="col-md-6">
              <label for="room-input" class="form-label fw-semibold mb-1">Room</label>
              <div class="position-relative">
                <i data-lucide="door-open" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <select id="room-input" name="room" class="form-select select-field" required>
                  <?php foreach ($rooms as $r) { ?>
                    <option <?php if ($r['code'] == $room_code) { echo 'selected'; } ?>><?php echo $r['code'] ?></option>
                  <?php } ?>
                </select>
                <i data-lucide="chevron-down" width="18" height="18"
                  class="select-chevron position-absolute top-50 translate-middle-y me-3 end-0 pe-none"></i>
              </div>
            </div>

            <div class="col-md-6">
              <label for="date-input" class="form-label fw-semibold mb-1">Date</label>
              <div class="position-relative">
                <i data-lucide="calendar" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <input id="date-input" class="form-control field-input"
                  type="date" name="date" min="<?php echo date('Y-m-d') ?>" value="<?php echo date('Y-m-d', strtotime($date_value) ?: time()) ?>" required>
              </div>
            </div>

            <div class="col-md-6">
              <label for="time-input" class="form-label fw-semibold mb-1">Time</label>
              <div class="position-relative">
                <i data-lucide="clock" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <select id="time-input" name="time" class="form-select select-field" required>
                  <?php if (!$times) { ?><option value="">No classes in your schedule yet</option><?php } ?>
                  <?php foreach ($times as $t) { ?>
                    <option <?php if ($t == $time_value) { echo 'selected'; } ?>><?php echo $t ?></option>
                  <?php } ?>
                </select>
                <i data-lucide="chevron-down" width="18" height="18"
                  class="select-chevron position-absolute top-50 translate-middle-y me-3 end-0 pe-none"></i>
              </div>
            </div>

            <div class="col-md-6">
              <label for="section-input" class="form-label fw-semibold mb-1">Section</label>
              <div class="position-relative">
                <i data-lucide="users" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <input id="section-input" class="form-control field-input"
                  type="text" value="<?php echo htmlspecialchars($section) ?>" readonly>
              </div>
            </div>
          </div>

          <h2 class="fs-5 fw-bold text-brand mt-4 mb-3">What happened</h2>

          <div class="row g-3">
            <div class="col-12">
              <label for="type-input" class="form-label fw-semibold mb-1">Type</label>
              <div class="position-relative">
                <i data-lucide="file-text" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <select id="type-input" name="type" class="form-select select-field">
                  <?php foreach ($report_types as $value => $label) { ?>
                    <option value="<?php echo $value ?>" <?php if ($value == $report_type) { echo 'selected'; } ?>><?php echo $label ?></option>
                  <?php } ?>
                </select>
                <i data-lucide="chevron-down" width="18" height="18"
                  class="select-chevron position-absolute top-50 translate-middle-y me-3 end-0 pe-none"></i>
              </div>
            </div>

            <div class="col-12">
              <label for="reason-input" class="form-label fw-semibold mb-1">Reason</label>
              <textarea id="reason-input" name="reason" class="form-control reason-box" rows="6"
                placeholder="Briefly explain the cancellation or change" required><?php echo htmlspecialchars($reason) ?></textarea>
            </div>
          </div>

          <hr class="my-3">

          <div class="d-flex justify-content-end gap-3">
            <a href="rooms/room_details.php?room=<?php echo urlencode($room_code) ?>"
              class="btn btn-outline-brand fw-semibold px-4 d-inline-flex align-items-center justify-content-center gap-2">
              <i data-lucide="x" width="18" height="18"></i>Cancel
            </a>
            <button type="submit"
              class="btn btn-brand text-white fw-semibold px-4 d-inline-flex align-items-center justify-content-center gap-2">
              <i data-lucide="send" width="18" height="18"></i>Submit report
            </button>
          </div>
        </div>
      </form>
    </main>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>

</html>