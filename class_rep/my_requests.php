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
$notice_failed = false;
unset($_SESSION['request_notice']);

executeQuery("CALL sp_expire_cancellation_reports()");

if (($_SERVER['REQUEST_METHOD'] ?? '') == 'POST' && isset($_POST['withdraw_id'])) {
  $result = executeQuery(
    "CALL sp_withdraw_reservation(?::int, ?, NULL)",
    [(int) $_POST['withdraw_id'], $uid]
  )->fetchColumn();
  if ($result) {
    $notice = $result;
  } else {
    $notice = "This reservation can no longer be withdrawn.";
    $notice_failed = true;
  }
}

$requests = [];
foreach (executeQuery("SELECT * FROM fn_my_requests(?)", [$uid]) as $r) {
  $reservation = $r['type'] == 'Reservation';
  $starts_at = strtotime($r['d'] . ' ' . $r['start_time']);
  $upcoming = $starts_at > time();
  $requests[] = [
    'id' => $r['request_id'],
    'room' => str_replace('-', ' ', $r['code']),
    'date' => date('M j, Y', strtotime($r['d'])),
    'time' => slot_label($r['start_time'], $r['end_time']),
    'type' => $r['type'],
    'status' => $reservation && $r['status'] == 'cancelled' ? 'withdrawn' : $r['status'],
    'can_withdraw' => $reservation && $upcoming && in_array($r['status'], ['pending', 'approved']),
    'starts_at' => $starts_at,
    'created' => $r['created_at'],
  ];
}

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
        <div class="alert <?php echo $notice_failed ? 'alert-danger' : 'alert-success' ?> d-flex align-items-center gap-2 py-2 mb-3" role="alert">
          <i data-lucide="<?php echo $notice_failed ? 'circle-x' : 'circle-check-big' ?>" width="20" height="20"></i>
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
                  <form method="post" class="m-0" data-expires="<?php echo (int) $req['starts_at'] * 1000 ?>">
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
  <script>
    // remove each Withdraw button as soon as its reservation start time passes,
    // even if the page was opened earlier (uses the server clock, not the device clock)
    (function() {
      var offset = <?php echo time() * 1000 ?> - Date.now();
      var forms = document.querySelectorAll("form[data-expires]");

      function removeExpired() {
        var now = Date.now() + offset;
        for (var i = 0; i < forms.length; i++) {
          if (forms[i].parentNode && now >= Number(forms[i].dataset.expires)) {
            forms[i].remove();
          }
        }
      }

      removeExpired();
      setInterval(removeExpired, 1000);
    })();
  </script>
</body>

</html>