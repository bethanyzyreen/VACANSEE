<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$day_names = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

$me = $pdo->prepare("SELECT u.section_id, s.name FROM users u JOIN sections s USING (section_id) WHERE u.user_id = ?");
$me->execute([$_SESSION['user_id']]);
$mine = $me->fetch();
$section_id = (int) $mine['section_id'];
$section = $mine['name'];

$list = $pdo->prepare("SELECT s.schedule_id, s.subject, s.instructor, s.semester, s.day_of_week, s.start_time, s.end_time, c.code
  FROM class_schedules s JOIN classrooms c USING (classroom_id)
  WHERE s.section_id = ? AND s.is_active
  ORDER BY s.semester, s.day_of_week, s.start_time");
$list->execute([$section_id]);

// group by semester, then by day
$by_semester = [];
foreach ($list as $c) {
  $by_semester[$c['semester']][(int) $c['day_of_week']][] = $c;
}
ksort($by_semester);

$semesters = array_keys($by_semester);
$semester = $_GET['semester'] ?? ($semesters[0] ?? '');
if (!isset($by_semester[$semester])) $semester = $semesters[0] ?? '';
$days = $by_semester[$semester] ?? [];
$total = array_sum(array_map('count', $days));

$title = "View Schedule";
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'schedule'); ?>
    <main class="flex-grow-1 d-flex flex-column px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <a href="class_president/add_schedule.php" class="d-inline-flex align-items-center gap-2 text-decoration-none fw-semibold small mb-3"><i data-lucide="arrow-left" width="16" height="16"></i>Back to Add Schedule</a>
      <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0"><i data-lucide="calendar-days" width="26" height="26"></i></div>
        <div class="me-auto">
          <h1 class="page-title fw-bold text-brand mb-0">View Schedule</h1>
          <div class="text-muted-brand"><?php echo $escape($section) ?> · <?php echo $total ?> class<?php echo $total === 1 ? '' : 'es' ?></div>
        </div>
        <a href="class_president/add_schedule.php" class="btn btn-brand text-white fw-semibold px-4 d-inline-flex align-items-center">Add classes</a>
        <a href="class_president/edit_class.php" class="btn btn-withdraw fw-semibold px-4 d-inline-flex align-items-center">Edit a class</a>
      </div>

      <?php if (count($semesters) > 1) { ?>
        <div class="d-flex flex-wrap gap-2 mb-3">
          <?php foreach ($semesters as $s) { ?>
            <a href="class_president/view_schedule.php?semester=<?php echo urlencode($s) ?>" class="btn btn-sm <?php echo $s === $semester ? 'btn-brand text-white' : 'btn-outline-brand' ?> fw-semibold px-3"><?php echo $escape($s) ?></a>
          <?php } ?>
        </div>
      <?php } elseif ($semester !== '') { ?>
        <div class="fw-semibold text-brand mb-3"><?php echo $escape($semester) ?></div>
      <?php } ?>

      <div class="bg-white border rounded-4 p-3 p-md-4">
        <?php if (!$days) { ?>
          <div class="text-center text-muted-brand py-5">
            No classes yet. <a href="class_president/add_schedule.php" class="fw-semibold">Add your first class</a>.
          </div>
        <?php } else { ?>
          <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th style="width:140px">Day</th>
                  <th style="width:190px">Time</th>
                  <th>Subject</th>
                  <th>Instructor</th>
                  <th style="width:110px">Room</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($day_names as $no => $name) {
                  if (empty($days[$no])) continue;
                  foreach ($days[$no] as $k => $c) { ?>
                    <tr>
                      <?php if ($k === 0) { ?><th scope="row" class="bg-brand-soft text-brand" rowspan="<?php echo count($days[$no]) ?>"><?php echo $name ?></th><?php } ?>
                      <td class="text-nowrap"><?php echo $escape(slot_label($c['start_time'], $c['end_time'])) ?></td>
                      <td class="fw-semibold"><?php echo $escape($c['subject']) ?></td>
                      <td><?php echo $c['instructor'] !== null && $c['instructor'] !== '' ? $escape($c['instructor']) : '<span class="text-muted">—</span>' ?></td>
                      <td class="text-nowrap"><?php echo $escape(str_replace('-', ' ', $c['code'])) ?></td>
                    </tr>
                <?php }
                } ?>
              </tbody>
            </table>
          </div>
        <?php } ?>
      </div>
    </main>
  </div>
  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>

</html>