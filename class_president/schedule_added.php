<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";
$result = $_SESSION['schedule_added'] ?? ['section' => 'BSIT 3-1', 'semester' => '', 'count' => 0, 'conflicts' => 0];
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$title = 'Schedule Added';
include __DIR__ . "/../shared/layout/head.php";
?>
<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'schedule'); ?>
    <main class="flex-grow-1 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5 d-flex align-items-center justify-content-center">
      <section class="bg-white border rounded-4 shadow-sm text-center p-4 p-md-5 w-100" style="max-width: 620px">
        <div class="rounded-circle bg-brand-soft text-brand d-flex align-items-center justify-content-center mx-auto mb-4" style="width:80px;height:80px"><i data-lucide="circle-check-big" width="42" height="42"></i></div>
        <h1 class="page-title fw-bold text-brand mb-2">Schedule saved!</h1>
        <p class="text-muted-brand mb-4"><?php echo (int)$result['count'] ?> class<?php echo (int)$result['count'] === 1 ? '' : 'es' ?> of <strong><?php echo $escape($result['section']) ?></strong> are now in the room schedules.</p>
        <?php if ((int)$result['conflicts'] > 0) { ?><div class="alert alert-warning text-start d-flex gap-2"><i data-lucide="triangle-alert" width="20" height="20"></i><span><?php echo (int)$result['conflicts'] ?> class<?php echo (int)$result['conflicts'] === 1 ? '' : 'es' ?> with a conflict <?php echo (int)$result['conflicts'] === 1 ? 'was' : 'were' ?> not added.</span></div><?php } ?>
        <div class="d-flex flex-column flex-sm-row justify-content-center gap-2 mt-4"><a href="class_president/add_schedule.php" class="btn btn-outline-brand px-4">Add more classes</a><a href="class_president/view_schedule.php?semester=<?php echo urlencode($result['semester']) ?>" class="btn btn-brand text-white fw-semibold px-4">View room schedule</a></div>
      </section>
    </main>
  </div>
  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>
</html>