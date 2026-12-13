<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

$activity = [
  ['room' => 'NB 101', 'date' => 'Dec 7', 'time' => '9:00 – 10:30', 'details' => 'BSIT 3-1 · Auto-approved', 'status' => 'Approved', 'icon' => 'circle-check-big', 'class' => 'status-available'],
  ['room' => 'NB 103', 'date' => 'Dec 7', 'time' => '1:00 – 2:30', 'details' => 'BSIT 2-2 · Auto-approved', 'status' => 'Approved', 'icon' => 'circle-check-big', 'class' => 'status-available'],
  ['room' => 'NB 102', 'date' => 'Dec 6', 'time' => '7:30 – 9:00', 'details' => 'BSIT 3-1 · Schedule conflict', 'status' => 'Rejected', 'icon' => 'circle-x', 'class' => 'status-rejected'],
  ['room' => 'NB 105', 'date' => 'Dec 6', 'time' => '1:00 – 2:30', 'details' => 'BSIT 4-1 · Class cancelled', 'status' => 'Cancelled Schedule', 'icon' => 'calendar-x', 'class' => 'status-cancelled'],
];

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$title = 'Admin Dashboard';
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'dashboard'); ?>

    <main class="flex-grow-1 d-flex flex-column gap-3 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <div class="d-flex align-items-center gap-3">
        <div class="bg-brand text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="layout-dashboard" width="26" height="26"></i>
        </div>
        <div>
          <h1 class="page-title fw-bold text-brand mb-0">Admin Dashboard</h1>
          <div class="text-muted-brand">Monitor reservation activity · view only</div>
        </div>
      </div>

      <section class="dashboard-stat-grid" aria-label="Today's overview">
        <article class="dashboard-stat-card">
          <div class="dashboard-stat-icon"><i data-lucide="clipboard-list" width="38" height="38"></i></div>
          <div><div class="dashboard-stat-value">12</div><div>Reservations today</div></div>
        </article>
        <article class="dashboard-stat-card">
          <div class="dashboard-stat-icon"><i data-lucide="door-open" width="38" height="38"></i></div>
          <div><div class="dashboard-stat-value">7</div><div>Rooms available now</div></div>
        </article>
        <article class="dashboard-stat-card">
          <div class="dashboard-stat-icon"><i data-lucide="calendar-x" width="38" height="38"></i></div>
          <div><div class="dashboard-stat-value">2</div><div>Cancelled schedules</div></div>
        </article>
      </section>

      <h2 class="dashboard-activity-title">Latest activity</h2>
      <section class="dashboard-activity-list" aria-label="Latest reservation activity">
        <div class="dashboard-activity-heading d-none d-xl-grid" aria-hidden="true">
          <div>Room</div><div>Date</div><div>Time</div><div>Section and details</div><div>Status</div>
        </div>
        <?php foreach ($activity as $row) { ?>
          <article class="dashboard-activity-row">
            <div class="dashboard-activity-room"><span class="d-xl-none dashboard-activity-label">Room</span><strong><i data-lucide="door-open" width="18" height="18"></i><?php echo $escape($row['room']) ?></strong></div>
            <div><span class="d-xl-none dashboard-activity-label">Date</span><?php echo $escape($row['date']) ?></div>
            <div><span class="d-xl-none dashboard-activity-label">Time</span><?php echo $escape($row['time']) ?></div>
            <div><span class="d-xl-none dashboard-activity-label">Section and details</span><?php echo $escape($row['details']) ?></div>
            <div><span class="d-xl-none dashboard-activity-label">Status</span><span class="status-pill <?php echo $row['class'] ?> badge rounded-pill fw-semibold px-3 py-2 d-inline-flex align-items-center gap-2"><i data-lucide="<?php echo $row['icon'] ?>" width="16" height="16"></i><?php echo $escape($row['status']) ?></span></div>
          </article>
        <?php } ?>
      </section>
    </main>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>
</html>
