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
$date_display = 'Monday, Dec 7, 2026';

$schedule = $sample_schedule;

$title = "Room " . $room_code;
include "shared/layout/head.php";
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
          <div class="text-muted-brand"><?php echo $ordinals[$floor] ?> Floor, <?php echo htmlspecialchars($building_name) ?> · Sample schedule</div>
        </div>
        <div class="bg-white border rounded-3 px-3 py-2 fw-semibold small">
          <?php echo htmlspecialchars($date_display) ?>
        </div>
      </div>

      <div class="room-schedule-list">
        <div class="room-schedule-heading d-none d-lg-grid">
          <div>Time</div><div>Details</div><div>Status</div><div></div>
        </div>
        <?php foreach ($schedule as $slot) {
          $st = $statuses[$slot['status']];
        ?>
          <div class="room-schedule-row">
            <div class="room-schedule-time"><span class="d-lg-none room-schedule-label">Time</span><strong><?php echo htmlspecialchars($slot['label']) ?></strong></div>
            <div><span class="d-lg-none room-schedule-label">Details</span><?php echo htmlspecialchars($slot['details']) ?></div>
            <div><span class="d-lg-none room-schedule-label">Status</span>
              <span class="status-pill status-<?php echo $slot['status'] ?> badge badge-lg rounded-pill fw-semibold px-3 py-2 d-inline-flex align-items-center gap-2">
                <i data-lucide="<?php echo $st['icon'] ?>" width="16" height="16"></i><?php echo $st['label'] ?>
              </span>
            </div>
          </div>
        <?php } ?>
      </div>
    </main>
  </div>

  <?php include "shared/layout/scripts.php"; ?>
</body>

</html>
