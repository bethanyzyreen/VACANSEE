<?php
include __DIR__ . "/../shared/auth/user.php"; 

$room = trim($_GET['room'] ?? 'NB 101');
$date = trim($_GET['date'] ?? 'Dec 8');
$start_time = trim($_GET['start_time'] ?? '9:00 AM');
$end_time = trim($_GET['end_time'] ?? '10:30 AM');

$time_range = $start_time . ' – ' . $end_time;
if (preg_match('/^(\d{1,2}:\d{2})\s*(AM|PM)$/i', $start_time, $s) && preg_match('/^(\d{1,2}:\d{2})\s*(AM|PM)$/i', $end_time, $e)) {
  if (strcasecmp($s[2], $e[2]) == 0) {
    $time_range = $s[1] . ' – ' . $e[1] . ' ' . strtoupper($e[2]);
  }
}

$title = "Reservation Confirmed";
include __DIR__ . "/../shared/layout/head.php"; 
?>

<body class="bg-brand min-vh-100 d-flex align-items-center justify-content-center p-4">
  <div class="confirmed-card bg-white w-100 text-center p-4 p-md-5">
    <img src="assets/img/glass.svg" alt="Vacansee glass panes" class="confirmed-art mx-auto d-block"
      onerror="this.style.visibility='hidden'">

    <div class="status-available status-soft icon-sm rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center">
      <i data-lucide="circle-check-big" width="24" height="24"></i>
    </div>

    <h1 class="fs-3 fw-bold text-brand mb-3">Reservation confirmed!</h1>

    <p class="text-muted-brand mb-3 mx-auto" style="max-width: 450px; line-height: 1.55;">
      No conflict found. <?php echo htmlspecialchars($room . ', ' . $date . ', ' . $time_range) ?> was approved automatically.
    </p>

    <div class="mb-3 pb-1">
      <span class="status-pill status-available badge rounded-pill fw-semibold px-3 py-2 d-inline-flex align-items-center gap-1">
        <i data-lucide="circle-check-big" width="15" height="15"></i>Approved
      </span>
    </div>

    <div class="d-flex flex-wrap justify-content-center gap-3">
      <a href="rooms.php"
        class="btn btn-outline-brand fw-semibold px-4 d-inline-flex align-items-center justify-content-center gap-2">
        <i data-lucide="door-open" width="18" height="18" class="text-brand"></i>Back to rooms
      </a>
      <a href="class_rep/my_requests.php"
        class="btn btn-brand text-white fw-semibold px-4 d-inline-flex align-items-center justify-content-center gap-2">
        <i data-lucide="clipboard-list" width="18" height="18"></i>View my requests
      </a>
    </div>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>

</html>
