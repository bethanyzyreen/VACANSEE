<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

$room_code = trim($_GET['room'] ?? 'NB 101');
$room = $rooms[0];
foreach ($rooms as $r) {
  if (strcasecmp($r['code'], $room_code) == 0) {
    $room = $r;
    break;
  }
}

$room_code = $room['code'];
$building = $room['building'];
$floor = $room['floor'];
$building_name = $buildings[$building]['name'];

$date = date('Y-m-d');
if (
  isset($_GET['date']) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $_GET['date'], $m)
  && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
) {
  $date = $_GET['date'];
}
$date_display = date('l, M j, Y', strtotime($date));
executeQuery("CALL expire_cancellation_reports(?::timestamp)", [date('Y-m-d H:i:s')]);
$schedule = load_room_schedule($pdo, $room_code, $date);

$reports = [];
$stmt = executeQuery("SELECT s.start_time, sec.name AS section, cr.status, cr.reason
  FROM cancellation_reports cr
  JOIN class_schedules s USING (schedule_id)
  JOIN classrooms c ON c.classroom_id = s.classroom_id
  JOIN sections sec ON sec.section_id = s.section_id
  WHERE c.code IN (?, ?) AND cr.class_date = ?::date
  ORDER BY cr.report_id", [$room_code, str_replace(' ', '-', $room_code), $date]);
foreach ($stmt as $r) {
  $reports[substr($r['start_time'], 0, 5)] = $r;
}

$title = "Room " . $room_code;
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, $building, $user, '', 'rooms'); ?>

    <main class="flex-grow-1 d-flex flex-column px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <a href="rooms.php?building=<?php echo urlencode($building) ?>&floor=<?php echo $floor ?>"
        class="d-inline-flex align-items-center gap-2 text-decoration-none fw-semibold small mb-3">
        <i data-lucide="arrow-left" width="16" height="16"></i>Back to <?php echo htmlspecialchars($building_name) ?>
      </a>

      <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="door-open" width="26" height="26"></i>
        </div>
        <div class="me-auto">
          <h1 class="page-title fw-bold text-brand mb-0">Room <?php echo htmlspecialchars($room_code) ?></h1>
          <div class="text-muted-brand"><?php echo $ordinals[$floor] ?> Floor, <?php echo htmlspecialchars($building_name) ?> · <?php echo htmlspecialchars($date_display) ?></div>
        </div>
        <form method="get" class="bg-white border rounded-3 px-3 py-2 fw-semibold small">
          <input type="hidden" name="room" value="<?php echo htmlspecialchars($room_code) ?>">
          <input type="date" name="date" value="<?php echo $date ?>" onchange="this.form.requestSubmit()"
            class="border-0 bg-transparent fw-semibold">
        </form>
      </div>

      <div class="room-schedule-list">
        <div class="room-schedule-heading d-none d-lg-grid">
          <div>Time</div>
          <div>Details</div>
          <div>Status</div>
          <div>Action</div>
        </div>
        <?php foreach ($schedule as $slot) {
          $st = $statuses[$slot['status']];
          $report = $slot['class_start'] ? ($reports[date('H:i', strtotime($slot['class_start']))] ?? null) : null;

          if ($report && $slot['section'] && $report['section'] != $slot['section']) {
            $report = null;
          }
        ?>
          <div class="room-schedule-row">
            <div class="room-schedule-time"><span class="d-lg-none room-schedule-label">Time</span><strong><?php echo htmlspecialchars($slot['label']) ?></strong></div>
            <div><span class="d-lg-none room-schedule-label">Details</span><?php echo htmlspecialchars($slot['details']) ?>
              <?php if ($slot['class_start']) { ?>
                <div class="small text-muted-brand">Class time: <?php echo htmlspecialchars(slot_label($slot['class_start'], $slot['class_end'])) ?></div>
              <?php } ?>
            </div>
            <div><span class="d-lg-none room-schedule-label">Status</span>
              <span class="status-pill status-<?php echo $slot['status'] ?> badge badge-lg rounded-pill fw-semibold px-3 py-2 d-inline-flex align-items-center gap-2">
                <i data-lucide="<?php echo $st['icon'] ?>" width="16" height="16"></i><?php echo $st['label'] ?>
              </span>
            </div>
            <div>
              <?php if ($user['role'] == 'class_rep') {
                $day = date('M j, Y', strtotime($date));

                if (($slot['status'] == 'available' || $slot['status'] == 'cancelled') && strtotime("$date $slot[start]") > time()) { ?>
                  <a href="class_rep/reservation_form.php?<?php echo http_build_query(['room' => $room_code, 'date' => $day, 'start_time' => date('g:i A', strtotime($slot['start'])), 'end_time' => date('g:i A', strtotime($slot['end']))]) ?>"
                    class="btn btn-brand text-white fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2">
                    <i data-lucide="calendar-plus" width="18" height="18"></i>Reserve
                  </a>
                <?php } else if ($slot['status'] == 'unavailable' && $slot['section'] == $account['section'] && strtotime("$date $slot[class_start]") > time() && ($report['status'] ?? '') != 'pending') { ?> <a href="class_rep/report_cancellation.php?<?php echo http_build_query(['room' => $room_code, 'date' => $day, 'time' => slot_label($slot['class_start'], $slot['class_end'])]) ?>"
                    class="btn btn-outline-brand fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2">
                    <i data-lucide="flag" width="18" height="18"></i>Report cancellation
                  </a>
              <?php }
              } ?>
            </div>
          </div>
        <?php } ?>
      </div>
    </main>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>

</html>