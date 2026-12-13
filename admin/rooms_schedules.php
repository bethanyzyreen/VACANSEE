<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

$schedules = [
  ['room' => 'NB 101', 'day' => 'Monday', 'time' => '7:30 – 9:00', 'class' => '[Subject] · [Section]', 'source' => 'Added by president'],
  ['room' => 'NB 102', 'day' => 'Monday', 'time' => '7:30 – 9:00', 'class' => '[Subject] · [Section]', 'source' => 'Added by president'],
  ['room' => 'NB 103', 'day' => 'Monday', 'time' => '7:30 – 9:00', 'class' => '[Subject] · [Section]', 'source' => 'Added by president'],
  ['room' => 'NB 104', 'day' => 'Monday', 'time' => '7:30 – 9:00', 'class' => '[Subject] · [Section]', 'source' => 'Added by president'],
  ['room' => 'NB 105', 'day' => 'Monday', 'time' => '7:30 – 9:00', 'class' => '[Subject] · [Section]', 'source' => 'Added by president'],
  ['room' => 'NB 106', 'day' => 'Monday', 'time' => '7:30 – 9:00', 'class' => '[Subject] · [Section]', 'source' => 'Added by president'],
  ['room' => 'NB 101', 'day' => 'Monday', 'time' => '7:30 – 9:00', 'class' => '[Subject] · [Section]', 'source' => 'Added by president'],
  ['room' => 'NB 102', 'day' => 'Monday', 'time' => '7:30 – 9:00', 'class' => '[Subject] · [Section]', 'source' => 'Added by president'],
];

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$title = 'Rooms & Schedules';
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'room-schedules'); ?>

    <main class="flex-grow-1 d-flex flex-column gap-3 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <div class="d-flex align-items-center gap-3">
        <div class="bg-brand text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="calendar-days" width="26" height="26"></i>
        </div>
        <div>
          <h1 class="page-title fw-bold text-brand mb-0">Rooms &amp; Schedules</h1>
          <div class="text-muted-brand">View only · schedules are added and edited by class presidents</div>
        </div>
      </div>

      <section class="schedules-view-list" aria-label="Room schedules">
        <div class="schedules-view-heading d-none d-xl-grid" aria-hidden="true">
          <div>Room</div><div>Day</div><div>Time</div><div>Subject and section</div><div>Source</div>
        </div>
        <?php foreach ($schedules as $schedule) { ?>
          <article class="schedules-view-row">
            <div class="schedules-view-room"><span class="d-xl-none schedules-view-label">Room</span><strong><i data-lucide="door-open" width="18" height="18"></i><?php echo $escape($schedule['room']) ?></strong></div>
            <div><span class="d-xl-none schedules-view-label">Day</span><?php echo $escape($schedule['day']) ?></div>
            <div><span class="d-xl-none schedules-view-label">Time</span><?php echo $escape($schedule['time']) ?></div>
            <div><span class="d-xl-none schedules-view-label">Subject and section</span><?php echo $escape($schedule['class']) ?></div>
            <div><span class="d-xl-none schedules-view-label">Source</span><?php echo $escape($schedule['source']) ?></div>
          </article>
        <?php } ?>
      </section>
    </main>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>
</html>
