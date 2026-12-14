<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

$notification_statuses = [
  'confirmed' => ['label' => 'Confirmed', 'icon' => 'circle-check-big', 'class' => 'status-available'],
  'cancelled' => ['label' => 'Cancelled Schedule', 'icon' => 'calendar-x', 'class' => 'status-cancelled'],
  'rejected' => ['label' => 'Rejected', 'icon' => 'circle-x', 'class' => 'status-rejected'],
  'reserved' => ['label' => 'Reserved', 'icon' => 'door-open', 'class' => 'status-available'],
  'withdrawn' => ['label' => 'Withdrawn', 'icon' => 'circle-x', 'class' => 'status-unavailable'],
  'schedule' => ['label' => 'Schedule Updated', 'icon' => 'calendar-check', 'class' => 'status-available'],
];

$notifications = [];
if (isset($_SESSION['user_id'])) {
  $stmt = executeQuery("SELECT message, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50", [$_SESSION['user_id']]);
  foreach ($stmt as $n) {
    $msg = $n['message'];
    $st = 'reserved';
    if (preg_match('/ class (added|updated|removed)\b/i', $msg)) {
      $st = 'schedule';
    } elseif (stripos($msg, 'withdraw') !== false) {
      $st = 'withdrawn';
    } elseif (stripos($msg, 'was confirmed') !== false) {
      $st = 'confirmed';
    } elseif (stripos($msg, 'was rejected') !== false) {
      $st = 'rejected';
    } elseif (stripos($msg, 'cancellation') !== false || stripos($msg, 'was cancelled') !== false) {
      $st = 'cancelled';
    }
    $notifications[] = ['status' => $st, 'message' => $msg, 'date' => date('M j, g:i A', strtotime($n['created_at']))];
  }
}

$title = "Notifications";
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'notifications'); ?>

    <main class="flex-grow-1 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <div class="d-flex align-items-center gap-3 mb-4">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="bell" width="26" height="26"></i>
        </div>
        <div>
          <h1 class="page-title fw-bold text-brand mb-0">Notifications</h1>
          <div class="text-muted-brand">Updates on your requests</div>
        </div>
      </div>

      <?php if ($notifications) { ?>
        <div class="px-4 mb-2 d-none d-lg-block">
          <div class="row text-muted-brand small fw-semibold">
            <div class="col-lg-3">Status</div>
            <div class="col-lg-7">Message</div>
            <div class="col-lg-2">Date</div>
          </div>
        </div>
      <?php } ?>

      <div class="d-flex flex-column gap-3">
        <?php foreach ($notifications as $note) {
          $st = $notification_statuses[$note['status']];
        ?>
          <div class="bg-white border rounded-4 px-4 py-3">
            <div class="row gy-2 align-items-center">
              <div class="col-lg-3">
                <span class="status-pill <?php echo $st['class'] ?> badge rounded-pill fw-semibold px-3 py-2 d-inline-flex align-items-center gap-2">
                  <i data-lucide="<?php echo $st['icon'] ?>" width="15" height="15"></i><?php echo $st['label'] ?>
                </span>
              </div>
              <div class="col-lg-7"><?php echo htmlspecialchars($note['message']) ?></div>
              <div class="col-lg-2"><?php echo htmlspecialchars($note['date']) ?></div>
            </div>
          </div>
        <?php } ?>
        <?php if (!$notifications) { ?>
          <div class="report-empty text-center">
            <div class="report-empty-icon rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center">
              <i data-lucide="bell" width="30" height="30"></i>
            </div>
            <div class="fw-semibold mb-1">No notifications</div>
            <div class="small text-muted-brand">Updates on your requests will show up here.</div>
          </div>
        <?php } ?>        
      </div>
    </main>
  </div>


  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>

</html>