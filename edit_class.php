<?php
session_start();
include "shared/data/rooms.php";
include "shared/auth/user.php";
include "shared/layout/sidebar.php";

$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$classes = $_SESSION['class_schedule'] ?? [];
if (!$classes) {
  $classes = [
    ['subject' => 'Introduction to Computing', 'day' => 'Monday', 'start' => '7:30 AM', 'end' => '9:00 AM', 'room' => 'NB 101', 'section' => 'BSIT 3-1', 'instructor' => 'Maria Santos'],
    ['subject' => 'Database Management', 'day' => 'Tuesday', 'start' => '9:00 AM', 'end' => '10:30 AM', 'room' => 'NB 102', 'section' => 'BSIT 3-1', 'instructor' => 'Juan Dela Cruz'],
    ['subject' => 'Web Systems', 'day' => 'Wednesday', 'start' => '1:00 PM', 'end' => '2:30 PM', 'room' => 'NB 103', 'section' => 'BSIT 3-1', 'instructor' => 'Ana Reyes'],
  ];
}
$selected = max(0, min((int)($_GET['class'] ?? $_POST['class_index'] ?? 0), count($classes) - 1));
$saved = false; $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  $update = ['room' => trim($_POST['room'] ?? ''), 'day' => trim($_POST['day'] ?? ''), 'start' => trim($_POST['start'] ?? ''), 'end' => trim($_POST['end'] ?? ''), 'subject' => trim($_POST['subject'] ?? ''), 'section' => trim($_POST['section'] ?? ''), 'instructor' => trim($_POST['instructor'] ?? '')];
  if (in_array('', $update, true)) $error = 'Complete every class detail before saving.';
  elseif (!($start = strtotime($update['start'])) || !($end = strtotime($update['end'])) || $end <= $start) $error = 'Enter a valid start and end time.';
  else {
    foreach ($classes as $index => $other) {
      if ($index === $selected || strcasecmp($other['room'] ?? '', $update['room']) !== 0 || strcasecmp($other['day'] ?? '', $update['day']) !== 0) continue;
      $otherStart = strtotime($other['start'] ?? ''); $otherEnd = strtotime($other['end'] ?? '');
      if ($otherStart && $otherEnd && $start < $otherEnd && $end > $otherStart) { $error = 'This room already has a class during that time.'; break; }
    }
  }
  if ($error === '') {
    foreach ($update as $key => $value) $classes[$selected][$key] = $value;
    $_SESSION['class_schedule'] = $classes;
    $saved = true;
  }
}
$current = $classes[$selected];
$title = 'Edit a Class';
include "shared/layout/head.php";
?>
<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'schedule'); ?>
    <main class="flex-grow-1 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <a href="add_schedule.php" class="small text-decoration-none text-brand d-inline-flex align-items-center gap-2 mb-3"><i data-lucide="arrow-left" width="17" height="17"></i>Back to Add / Edit Schedule</a>
      <div class="d-flex align-items-center gap-3 mb-4"><div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg"><i data-lucide="calendar-pen" width="25" height="25"></i></div><div><h1 class="page-title fw-bold text-brand mb-0">Edit a Class</h1><div class="text-muted-brand">Class president only · <?php echo $escape($current['section'] ?? 'BSIT 3-1') ?></div></div></div>
      <?php if ($saved) { ?><div class="alert alert-success d-flex align-items-center gap-2" role="status"><i data-lucide="circle-check-big" width="20" height="20"></i>Class schedule updated.</div><?php } ?>
      <?php if ($error !== '') { ?><div class="alert alert-danger" role="alert"><?php echo $escape($error) ?></div><?php } ?>
      <div class="row g-4">
        <div class="col-12 col-xl-7">
          <form method="post" class="bg-white border rounded-4 p-4">
            <input type="hidden" name="class_index" value="<?php echo $selected ?>">
            <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h5 fw-bold mb-0">Class details</h2><span class="badge rounded-pill bg-brand-soft text-brand">Edit schedule</span></div>
            <div class="mb-3"><label class="form-label fw-semibold" for="room">Room</label><select id="room" name="room" class="form-select" required><?php foreach ($rooms as $room) { ?><option value="<?php echo $escape($room['code']) ?>" <?php echo $current['room'] === $room['code'] ? 'selected' : '' ?>><?php echo $escape($room['code']) ?></option><?php } ?></select></div>
            <fieldset class="border rounded-3 p-3 mb-3"><legend class="float-none w-auto px-2 fs-6 fw-semibold">Day and time</legend><div class="row g-3"><div class="col-12 col-md-4"><label class="form-label" for="day">Day</label><select id="day" name="day" class="form-select" required><?php foreach ($days as $day) { ?><option <?php echo $current['day'] === $day ? 'selected' : '' ?>><?php echo $escape($day) ?></option><?php } ?></select></div><div class="col-6 col-md-4"><label class="form-label" for="start">Start time</label><input id="start" name="start" class="form-control" value="<?php echo $escape($current['start']) ?>" required></div><div class="col-6 col-md-4"><label class="form-label" for="end">End time</label><input id="end" name="end" class="form-control" value="<?php echo $escape($current['end']) ?>" required></div></div></fieldset>
            <div class="row g-3"><div class="col-12"><label class="form-label fw-semibold" for="subject">Subject</label><input id="subject" name="subject" class="form-control" value="<?php echo $escape($current['subject']) ?>" required></div><div class="col-12 col-md-6"><label class="form-label fw-semibold" for="section">Section</label><input id="section" name="section" class="form-control" value="<?php echo $escape($current['section'] ?? 'BSIT 3-1') ?>" required></div><div class="col-12 col-md-6"><label class="form-label fw-semibold" for="instructor">Instructor</label><input id="instructor" name="instructor" class="form-control" value="<?php echo $escape($current['instructor'] ?? '') ?>" required></div></div>
            <div class="d-flex justify-content-end gap-2 mt-4"><a href="add_schedule.php" class="btn btn-outline-brand px-4">Cancel</a><button type="submit" class="btn btn-brand text-white fw-semibold px-4">Save changes</button></div>
          </form>
        </div>
        <div class="col-12 col-xl-5"><section class="bg-white border rounded-4 p-4 h-100"><h2 class="h5 fw-bold mb-1">Section schedule</h2><p class="small text-muted-brand mb-3">Choose a class to edit</p><div class="list-group list-group-flush">
          <?php foreach ($classes as $index => $class) { ?><a href="edit_class.php?class=<?php echo $index ?>" class="list-group-item list-group-item-action px-2 py-3 <?php echo $selected === $index ? 'active' : '' ?>"><div class="d-flex justify-content-between gap-2"><strong><?php echo $escape($class['day']) ?> · <?php echo $escape($class['start']) ?> – <?php echo $escape($class['end']) ?></strong><span><i data-lucide="pencil" width="16" height="16"></i></span></div><div class="small"><?php echo $escape($class['subject']) ?> · <?php echo $escape($class['room']) ?></div></a><?php } ?>
        </div></section></div>
      </div>
      <div class="alert alert-info mt-4 d-flex gap-2"><i data-lucide="info" width="20" height="20"></i><span>Room and time conflicts with the classes in this schedule are checked when you save.</span></div>
    </main>
  </div>
  <?php include "shared/layout/scripts.php"; ?>
</body>
</html>
