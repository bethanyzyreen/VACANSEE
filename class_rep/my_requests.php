<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

$request_statuses = [
  'approved' => ['label' => 'Approved', 'icon' => 'circle-check-big', 'class' => 'status-available'],
  'confirmed' => ['label' => 'Confirmed', 'icon' => 'circle-check-big', 'class' => 'status-available'],
  'cancelled' => ['label' => 'Cancelled Schedule', 'icon' => 'calendar-x', 'class' => 'status-cancelled'],
  'rejected' => ['label' => 'Rejected', 'icon' => 'circle-x', 'class' => 'status-rejected'],
  'withdrawn' => ['label' => 'Withdrawn', 'icon' => 'circle-x', 'class' => 'status-unavailable'],
  'pending' => ['label' => 'Pending', 'icon' => 'hourglass', 'class' => 'status-pending'],
  'expired' => ['label' => 'Expired', 'icon' => 'clock', 'class' => 'status-unavailable'],

];

$uid = $_SESSION['user_id'];
$notice = $_SESSION['request_notice'] ?? "";
unset($_SESSION['request_notice']);

executeQuery("CALL expire_cancellation_reports(?::timestamp)", [date('Y-m-d H:i:s')]);

if (($_SERVER['REQUEST_METHOD'] ?? '') == 'POST' && isset($_POST['withdraw_id'])) {
  $result = executeQuery(
    "CALL withdraw_reservation(?::int, ?, ?, ?::timestamp, NULL)",
    [(int) $_POST['withdraw_id'], $uid, $user['label'], date('Y-m-d H:i:s')]
  )->fetchColumn();
  if ($result) {
    $notice = $result;
  }
}

$requests = [];
$stmt = executeQuery("SELECT r.reservation_id AS id, c.code, r.reservation_date AS d, r.start_time, r.end_time, r.status, r.created_at
  FROM reservations r JOIN classrooms c USING (classroom_id) WHERE r.user_id = ?", [$uid]);
foreach ($stmt as $r) {
  $upcoming = strtotime($r['d'] . ' ' . $r['start_time']) > time();
  $requests[] = [
    'id' => $r['id'],
    'room' => str_replace('-', ' ', $r['code']),
    'date' => date('M j, Y', strtotime($r['d'])),
    'time' => slot_label($r['start_time'], $r['end_time']),
    'type' => 'Reservation',
    'status' => $r['status'] == 'cancelled' ? 'withdrawn' : $r['status'],
    'can_withdraw' => $upcoming && in_array($r['status'], ['pending', 'approved']),
    'created' => $r['created_at'],
  ];
}
$stmt = executeQuery("SELECT c.code, cr.class_date AS d, s.start_time, s.end_time, cr.status, cr.created_at
  FROM cancellation_reports cr
  JOIN class_schedules s USING (schedule_id) JOIN classrooms c ON c.classroom_id = s.classroom_id
  WHERE cr.user_id = ?", [$uid]);
foreach ($stmt as $r) {
  $requests[] = [
    'id' => 0,
    'room' => str_replace('-', ' ', $r['code']),
    'date' => date('M j, Y', strtotime($r['d'])),
    'time' => slot_label($r['start_time'], $r['end_time']),
    'type' => 'Cancellation report',
    'status' => $r['status'],
    'can_withdraw' => false,
    'created' => $r['created_at'],
  ];
}
usort($requests, fn($a, $b) => strtotime($b['created']) <=> strtotime($a['created']));

$title = "My Requests";
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'requests'); ?>

    <main class="flex-grow-1 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <div class="d-flex align-items-center gap-3 mb-4">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="clipboard-list" width="26" height="26"></i>
        </div>
        <div>
          <h1 class="page-title fw-bold text-brand mb-0">My Requests</h1>
          <div class="text-muted-brand">Reservations and reports you submitted</div>
        </div>
      </div>

      <?php if ($notice != "") { ?>
        <div class="alert alert-success d-flex align-items-center gap-2 py-2 mb-3" role="alert">
          <i data-lucide="circle-check-big" width="20" height="20"></i>
          <div><?php echo htmlspecialchars($notice) ?></div>
        </div>
      <?php } ?>

      <div class="px-4 mb-2 d-none d-lg-block text-muted-brand small fw-semibold">
        <div class="row gx-3">
          <div class="col-lg-2">Room</div>
          <div class="col-lg-2">Date</div>
          <div class="col-lg-2">Time</div>
          <div class="col-lg-2">Type</div>
          <div class="col-lg-2">Status</div>
          <div class="col-lg-2">Action</div>
        </div>
      </div>

      <div class="d-flex flex-column gap-3">
        <?php foreach ($requests as $i => $req) {
          $st = $request_statuses[$req['status']];
        ?>
          <div class="bg-white border rounded-4 px-4 py-3">
            <div class="row gx-3 gy-2 align-items-center">
              <div class="col-12 col-lg-2 fw-bold d-flex align-items-center gap-2">
                <i data-lucide="door-open" width="18" height="18"></i>
                <span><?php echo htmlspecialchars($req['room']) ?></span>
              </div>
              <div class="col-12 col-lg-2"><?php echo htmlspecialchars($req['date']) ?></div>
              <div class="col-12 col-lg-2"><?php echo htmlspecialchars($req['time']) ?></div>
              <div class="col-12 col-lg-2"><?php echo htmlspecialchars($req['type']) ?></div>
              <div class="col-12 col-lg-2">
                <span class="status-pill <?php echo $st['class'] ?> badge rounded-pill fw-semibold px-3 py-2 d-inline-flex align-items-center gap-2">
                  <i data-lucide="<?php echo $st['icon'] ?>" width="15" height="15"></i><?php echo $st['label'] ?>
                </span>
              </div>
              <div class="col-12 col-lg-2">
                <?php if ($req['can_withdraw']) { ?>
                  <form method="post" class="m-0">
                    <input type="hidden" name="withdraw_id" value="<?php echo (int) $req['id'] ?>"> <button type="submit"
                      class="btn btn-withdraw fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2">
                      <i data-lucide="x" width="16" height="16"></i>Withdraw
                    </button>
                  </form>
                <?php } ?>
              </div>
            </div>
          </div>
        <?php } ?>
      </div>
    </main>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>

</html>