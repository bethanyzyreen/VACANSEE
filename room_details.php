<?php
include "shared/data/rooms.php";
include "shared/auth/user.php";
include "shared/layout/sidebar.php";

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
$date_display = date('l, M j, Y');
$form_date = date('M j, Y');

$schedule = $sample_schedule;
$notice = "";

if (($_SERVER['REQUEST_METHOD'] ?? '') == 'POST' && isset($_POST['report_slot'])) {
  $idx = (int) $_POST['report_slot'];
  if (isset($schedule[$idx]) && $schedule[$idx]['action'] == 'report') {
    $schedule[$idx]['status'] = 'cancelled';
    $schedule[$idx]['details'] = 'Cancellation reported';
    $schedule[$idx]['action'] = '';
    $notice = "Cancellation reported for " . $room_code . " (" . $schedule[$idx]['label'] . ").";
  }
}

$title = "Room " . $room_code;
include "shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, $building, $user); ?>

    <main class="flex-grow-1 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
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
          <div class="text-muted-brand"><?php echo $ordinals[$floor] ?> Floor, <?php echo htmlspecialchars($building_name) ?> · Sample schedule</div>
        </div>
        <div class="bg-white border rounded-3 px-3 py-2 fw-semibold small">
          <?php echo htmlspecialchars($date_display) ?>
        </div>
      </div>

      <?php if ($notice != "") { ?>
        <div class="alert alert-success d-flex align-items-center gap-2 py-2 mb-3" role="alert">
          <i data-lucide="circle-check" width="20" height="20"></i>
          <div><?php echo htmlspecialchars($notice) ?></div>
        </div>
      <?php } ?>

            <div class="px-4 mb-2 d-none d-md-block text-muted-brand small fw-semibold">
        <div class="row gx-3">
          <div class="col-md-3">Time</div>
          <div class="col-md-3">Details</div>
          <div class="col-md-3">Status</div>
          <div class="col-md-3">Action</div>
        </div>
      </div>

      <div class="d-flex flex-column gap-3">
        <?php foreach ($schedule as $i => $slot) {
          $st = $statuses[$slot['status']];
        ?>
          <div class="bg-white border rounded-4 px-4 py-3">
            <div class="row gx-3 gy-2 align-items-center">
              <div class="col-12 col-md-3 fw-bold"><?php echo htmlspecialchars($slot['label']) ?></div>
              <div class="col-12 col-md-3 text-muted-brand"><?php echo htmlspecialchars($slot['details']) ?></div>
              <div class="col-12 col-md-3">
                <span class="status-pill status-<?php echo $slot['status'] ?> badge badge-lg rounded-pill fw-semibold px-3 py-2 d-inline-flex align-items-center gap-2">
                  <i data-lucide="<?php echo $st['icon'] ?>" width="16" height="16"></i><?php echo $st['label'] ?>
                </span>
              </div>
              <div class="col-12 col-md-3">
                <?php if ($slot['action'] == 'reserve') { ?>
                  <a href="reservation_form.php?room=<?php echo urlencode($room_code) ?>&date=<?php echo urlencode($form_date) ?>&start_time=<?php echo urlencode($slot['start']) ?>&end_time=<?php echo urlencode($slot['end']) ?>"
                    class="btn btn-brand text-white fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2">
                    <i data-lucide="calendar-plus" width="18" height="18"></i>Reserve
                  </a>
                <?php } elseif ($slot['action'] == 'report') { ?>
                  <a href="report_cancellation.php?room=<?php echo urlencode($room_code) ?>&date=<?php echo urlencode($form_date) ?>&time=<?php echo urlencode($slot['label']) ?>"
                    class="btn btn-outline-brand fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2">
                    <i data-lucide="flag" width="18" height="18"></i>Report cancellation
                  </a>
                <?php } ?>
              </div>
            </div>
          </div>
        <?php } ?>
      </div>
    </main>
  </div>

  <?php include "shared/layout/scripts.php"; ?>
</body>

</html>
