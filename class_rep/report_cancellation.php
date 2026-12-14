<?php
date_default_timezone_set("Asia/Manila");
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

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
$reason = trim($_POST['reason'] ?? '');

$error = "";

if (($_SERVER['REQUEST_METHOD'] ?? '') == 'POST') {
  if ($room_code == '' || $date_value == '' || $time_value == '' || $section == '' || $reason == '') {
    $error = "Please fill in all report fields.";
  } else {
    $day = date('Y-m-d', strtotime($date_value));
    $schedules = executeQuery(
      "SELECT s.schedule_id, s.start_time, s.end_time FROM class_schedules s
      JOIN classrooms c USING (classroom_id) JOIN sections sec ON sec.section_id = s.section_id
      WHERE c.code = ? AND sec.name = ? AND s.is_active AND s.day_of_week = EXTRACT(ISODOW FROM ?::date)",
      [str_replace(' ', '-', $room_code), $section, $day]
    )->fetchAll();
    $schedule_id = null;
    $class_start = null;
    foreach ($schedules as $s) {
      if (slot_label($s['start_time'], $s['end_time']) == $time_value) {
        $schedule_id = $s['schedule_id'];
        $class_start = $s['start_time'];
      }
    }
    $me = executeQuery("SELECT section_id FROM users WHERE user_id = ?", [$_SESSION['user_id']])->fetch();

    if (!$schedule_id) {
      $error = "No class of your section found in that room at that time.";
    } elseif (strtotime($day . ' ' . $class_start) <= time()) {
      $error = "You can only report a cancellation before the class starts.";
    } else {
      try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO cancellation_reports (schedule_id, class_date, user_id, reason) VALUES (?, ?, ?, ?)")
          ->execute([$schedule_id, $day, $_SESSION['user_id'], mb_substr($reason, 0, 255)]);
        $when = "$room_code on " . date('M j', strtotime($day)) . ", $time_value";

        $pdo->prepare("CALL notify_section_and_admins(?::int, ?)")
          ->execute([$me['section_id'], mb_substr("$section sent a cancellation report for $when. Waiting for the class president to confirm or reject it before the class starts.", 0, 255)]);
        $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)")
          ->execute([$_SESSION['user_id'], mb_substr("Submitted cancellation report ($section, $when)", 0, 255)]);

        $when = "$room_code on " . date('M j', strtotime($day)) . ", $time_value";

        $pdo->prepare("CALL notify_section_and_admins(?::int, ?)")
          ->execute([$me['section_id'], mb_substr("$section sent a cancellation report for $when. Waiting for the class president to confirm or reject it before the class starts.", 0, 255)]);
        $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)")
          ->execute([$_SESSION['user_id'], mb_substr("Submitted cancellation report ($section, $when)", 0, 255)]);

        $pdo->commit();
        $pdo->commit();
        $_SESSION['request_notice'] = "Report sent to your class president for $when.";
        header("Location: my_requests.php");
        exit;
      } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
          $pdo->rollBack();
        }
        $error = $e->getCode() == '23505'
          ? "A report for this class on that date already exists."
          : "Could not send the report. Please try again.";
      }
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
      <a data-room-link href="rooms/room_details.php?<?php echo htmlspecialchars(http_build_query(['room' => $room_code, 'date' => date('Y-m-d', strtotime($date_value) ?: time())])) ?>"
        class="d-inline-flex align-items-center gap-2 text-decoration-none fw-semibold small mb-2">
        <i data-lucide="arrow-left" width="16" height="16"></i>Back to Room <?php echo htmlspecialchars($room_code) ?>
      </a>

      <div class="d-flex align-items-center gap-3 mb-3">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="flag" width="26" height="26"></i>
        </div>
        <div>

          <h1 class="page-title fw-bold text-brand mb-0">Report Cancellation</h1>
          <div class="text-muted-brand">Your class president must confirm this before the class starts, otherwise the report expires</div>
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
                    <option <?php if ($r['code'] == $room_code) {
                              echo 'selected';
                            } ?>><?php echo $r['code'] ?></option>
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
                    <option <?php if ($t == $time_value) {
                              echo 'selected';
                            } ?>><?php echo $t ?></option>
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

          <h2 class="fs-5 fw-bold text-brand mt-4 mb-3">Why is the class cancelled?</h2>
          <div class="row g-3">
            <div class="col-12">
              <label for="reason-input" class="form-label fw-semibold mb-1">Reason</label>
              <textarea id="reason-input" name="reason" class="form-control reason-box" rows="6"
                placeholder="Briefly explain why the class is cancelled" required><?php echo htmlspecialchars($reason) ?></textarea>
            </div>

            <hr class="my-3">

            <div class="d-flex justify-content-end gap-3">
              <a data-room-link href="rooms/room_details.php?<?php echo htmlspecialchars(http_build_query(['room' => $room_code, 'date' => date('Y-m-d', strtotime($date_value) ?: time())])) ?>" class="btn btn-outline-brand fw-semibold px-4 d-inline-flex align-items-center justify-content-center gap-2">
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
  <script>
    function updateRoomLinks() {
      var params = new URLSearchParams({
        room: document.getElementById("room-input").value,
        date: document.getElementById("date-input").value
      });
      document.querySelectorAll("[data-room-link]").forEach(function(link) {
        link.href = "rooms/room_details.php?" + params;
      });
    }
    ["room-input", "date-input"].forEach(function(id) {
      document.getElementById(id).addEventListener("change", updateRoomLinks);
    });
  </script>
</body>

</html>