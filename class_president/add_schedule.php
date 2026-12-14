<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

$semesters = ['1st Semester 2026-2027', '2nd Semester 2026-2027'];
$day_names = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

// the form always belongs to the president's own section
$me = $pdo->prepare("SELECT u.section_id, s.name FROM users u JOIN sections s USING (section_id) WHERE u.user_id = ?");
$me->execute([$_SESSION["user_id"]]);
$mine = $me->fetch();
$section_id = (int) $mine["section_id"];
$section = $mine["name"];

$blank = ['subject' => '', 'instructor' => '', 'day' => 'Monday', 'start' => '', 'end' => '', 'room' => ''];
$semester = '';
$error = '';
$rows = [$blank];
$row_errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  $semester = trim($_POST['semester'] ?? '');
  $rows = [];
  foreach (array_values($_POST['classes'] ?? []) as $c) {
    $rows[] = [
      'subject' => trim($c['subject'] ?? ''),
      'instructor' => trim($c['instructor'] ?? ''),
      'day' => trim($c['day'] ?? ''),
      'start' => trim($c['start'] ?? ''),
      'end' => trim($c['end'] ?? ''),
      'room' => trim($c['room'] ?? ''),
    ];
  }

  if (!in_array($semester, $semesters, true)) {
    $error = 'Please choose the semester.';
  } elseif (!$rows) {
    $error = 'Add at least one class.';
  } else {
    $room_ids = $pdo->query("SELECT code, classroom_id FROM classrooms")->fetchAll(PDO::FETCH_KEY_PAIR);
    $insert = $pdo->prepare("CALL add_class_schedule(?, ?, ?, ?::int, ?::time, ?::time, ?, ?, NULL)");

    // all classes are saved together, or none are
    $pdo->beginTransaction();
    foreach ($rows as $i => $row) {
      $day = array_search($row['day'], $day_names, true);
      $start = strtotime($row['start']);
      $end = strtotime($row['end']);
      $room = $room_ids[str_replace(' ', '-', $row['room'])] ?? null;

      if ($row['subject'] === '' || strlen($row['subject']) > 100) {
        $row_errors[$i] = 'Enter the subject (up to 100 characters).';
      } elseif (strlen($row['instructor']) > 100) {
        $row_errors[$i] = 'Instructor name is too long.';
      } elseif (!$day) {
        $row_errors[$i] = 'Choose a day.';
      } elseif (!$start || !$end || $end <= $start) {
        $row_errors[$i] = 'Start time must be earlier than the end time.';
      } elseif ($end - $start < 3600 || $end - $start > 18000) {
        $row_errors[$i] = 'A class must be between 1 and 5 hours long.';
      } elseif (!$room) {
        $row_errors[$i] = 'Choose a room.';
      } else {
        $insert->execute([$room, $section_id, $semester, $day, date('H:i', $start), date('H:i', $end), $row['subject'], $row['instructor']]);
        $result = (string) $insert->fetchColumn();
        $insert->closeCursor();
        if ($result !== '') $row_errors[$i] = $result;
      }
    }

    if ($row_errors) {
      $pdo->rollBack();
      $error = 'Nothing was saved. Please fix the class(es) marked below.';
    } else {
      $pdo->commit();
      executeQuery("CALL record_schedule_upload(?, ?, ?::int, ?::int)", [$_SESSION['user_id'], $section, count($rows), 0]);
      $_SESSION['schedule_added'] = ['section' => $section, 'semester' => $semester, 'count' => count($rows), 'conflicts' => 0];
      header('Location: schedule_added.php');
      exit;
    }
  }
}

$subject_options = $pdo->query("SELECT DISTINCT subject FROM class_schedules WHERE is_active ORDER BY subject")->fetchAll(PDO::FETCH_COLUMN);
$instructor_options = $pdo->query("SELECT DISTINCT instructor FROM class_schedules WHERE is_active AND instructor IS NOT NULL AND instructor <> '' ORDER BY instructor")->fetchAll(PDO::FETCH_COLUMN);

function class_row(string $i, array $v, string $err, array $rooms, array $buildings, array $day_names, callable $escape): void
{ ?>
  <section class="class-row border rounded-4 p-3 mb-3" data-row>
    <div class="d-flex align-items-center justify-content-between mb-2">
      <h2 class="h6 fw-bold text-brand mb-0">Class <span data-number></span></h2>
      <button type="button" class="btn btn-sm btn-outline-danger" data-remove>Remove</button>
    </div>
    <?php if ($err !== '') { ?><div class="alert alert-warning py-2 small" role="alert"><?php echo $escape($err) ?></div><?php } ?>
    <div class="row g-3">
      <div class="col-12 col-md-6">
        <label class="form-label fw-semibold">Subject</label>
        <input type="text" name="classes[<?php echo $i ?>][subject]" class="form-control" list="subject-list" maxlength="100" value="<?php echo $escape($v['subject']) ?>" placeholder="e.g. Web Development" required>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label fw-semibold">Instructor <span class="fw-normal text-muted">(optional)</span></label>
        <input type="text" name="classes[<?php echo $i ?>][instructor]" class="form-control" list="instructor-list" maxlength="100" value="<?php echo $escape($v['instructor']) ?>">
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label fw-semibold">Day</label>
        <select name="classes[<?php echo $i ?>][day]" class="form-select" required>
          <?php foreach ($day_names as $d) { ?><option <?php echo $v['day'] === $d ? 'selected' : '' ?>><?php echo $d ?></option><?php } ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label fw-semibold">Start</label>
        <input type="time" name="classes[<?php echo $i ?>][start]" class="form-control" value="<?php echo $escape($v['start']) ?>" required>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label fw-semibold">End</label>
        <input type="time" name="classes[<?php echo $i ?>][end]" class="form-control" value="<?php echo $escape($v['end']) ?>" required>
      </div>
      <div class="col-12 col-md-5">
        <label class="form-label fw-semibold">Room</label>
        <select name="classes[<?php echo $i ?>][room]" class="form-select" required>
          <option value="" disabled <?php echo $v['room'] === '' ? 'selected' : '' ?>>Select a room</option>
          <?php foreach ($buildings as $key => $b) {
            $in_building = array_filter($rooms, static fn($r) => $r['building'] === $key);
            if (!$in_building) continue; ?>
            <optgroup label="<?php echo $escape($b['name']) ?>">
              <?php foreach ($in_building as $r) { ?><option <?php echo $v['room'] === $r['code'] ? 'selected' : '' ?>><?php echo $escape($r['code']) ?></option><?php } ?>
            </optgroup>
          <?php } ?>
        </select>
      </div>
    </div>
  </section>
<?php }

$title = "Add Schedule";
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'schedule'); ?>
    <main class="flex-grow-1 d-flex flex-column px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0"><i data-lucide="calendar-plus" width="26" height="26"></i></div>
        <div class="me-auto">
          <h1 class="page-title fw-bold text-brand mb-0">Add Schedule</h1>
          <div class="text-muted-brand">Only the class president can add or edit the section schedule</div>
        </div>
        <a href="class_president/edit_class.php" class="btn btn-brand text-white fw-semibold px-4 d-inline-flex align-items-center">Edit a class</a>
        <a href="class_president/view_schedule.php" class="btn btn-withdraw fw-semibold px-4 d-inline-flex align-items-center">View schedule</a>
      </div>

      <?php if ($error !== '') { ?><div class="alert alert-danger" role="alert"><?php echo $escape($error) ?></div><?php } ?>

      <form method="post" class="reservation-card bg-white p-4 flex-grow-1 d-flex flex-column">
        <div class="row g-3 mb-4">
          <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="section">Section</label><input id="section" type="text" class="form-control" value="<?php echo $escape($section) ?>" readonly></div>
          <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="semester">Semester</label>
            <select id="semester" name="semester" class="form-select" required>
              <option value="" disabled <?php echo $semester === '' ? 'selected' : '' ?>>Select semester</option>
              <?php foreach ($semesters as $s) { ?><option value="<?php echo $escape($s) ?>" <?php echo $s === $semester ? 'selected' : '' ?>><?php echo $escape($s) ?></option><?php } ?>
            </select>
          </div>
        </div>

        <p class="small text-muted mb-3">Each class must be between 1 and 5 hours long.</p>
        <div id="class-list">
          <?php foreach ($rows as $i => $row) class_row((string) $i, $row, $row_errors[$i] ?? '', $rooms, $buildings, $day_names, $escape); ?>
        </div>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
          <button type="button" id="add-class" class="btn btn-outline-brand fw-semibold d-inline-flex align-items-center gap-2"><i data-lucide="plus" width="18" height="18"></i>Add another class</button>
          <button class="btn btn-brand text-white fw-semibold px-4" type="submit">Save schedule</button>
        </div>
      </form>

      <datalist id="subject-list"><?php foreach ($subject_options as $s) { ?><option value="<?php echo $escape($s) ?>"><?php } ?></datalist>
      <datalist id="instructor-list"><?php foreach ($instructor_options as $s) { ?><option value="<?php echo $escape($s) ?>"><?php } ?></datalist>
      <template id="class-template"><?php class_row('__i__', $blank, '', $rooms, $buildings, $day_names, $escape); ?></template>
    </main>
  </div>
  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
  <script>
    var list = document.getElementById('class-list');
    var template = document.getElementById('class-template');
    var next = list.querySelectorAll('[data-row]').length;

    function renumber() {
      var rows = list.querySelectorAll('[data-row]');
      rows.forEach(function(row, n) {
        row.querySelector('[data-number]').textContent = n + 1;
        row.querySelector('[data-remove]').style.display = rows.length > 1 ? '' : 'none';
      });
    }
    document.getElementById('add-class').onclick = function() {
      var html = template.innerHTML.split('__i__').join(next++);
      list.insertAdjacentHTML('beforeend', html);
      renumber();
      list.lastElementChild.querySelector('input').focus();
    };
    list.addEventListener('click', function(e) {
      var btn = e.target.closest('[data-remove]');
      if (btn) {
        btn.closest('[data-row]').remove();
        renumber();
      }
    });
    renumber();
  </script>
</body>

</html>