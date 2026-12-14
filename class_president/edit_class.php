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

$semesters = ['1st Semester 2026-2027', '2nd Semester 2026-2027'];

$list = $pdo->prepare("SELECT s.schedule_id, s.subject, s.instructor, s.semester, s.day_of_week, s.start_time, s.end_time, c.code
  FROM class_schedules s JOIN classrooms c USING (classroom_id)
  WHERE s.section_id = ? AND s.is_active
  ORDER BY s.day_of_week, s.start_time");
$list->execute([$section_id]);
$classes = $list->fetchAll();

$view = static fn($c) => [
  'id' => (int) $c['schedule_id'],
  'subject' => $c['subject'],
  'day' => $day_names[(int) $c['day_of_week']],
  'start' => date('g:i A', strtotime($c['start_time'])),
  'end' => date('g:i A', strtotime($c['end_time'])),
  'room' => str_replace('-', ' ', $c['code']),
  'section' => $section,
  'instructor' => (string) $c['instructor'],
  'semester' => $c['semester'],
];

$is_post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$want_new = ($_GET['class'] ?? '') === 'new' || ($is_post && (int) ($_POST['class_id'] ?? 0) === 0);
$selected = (int) ($_POST['class_id'] ?? $_GET['class'] ?? 0);
$current = null;
if (!$want_new) {
  foreach ($classes as $c) {
    if ((int) $c['schedule_id'] === $selected) $current = $view($c);
  }
  if (!$current && $classes) $current = $view($classes[0]);
}
$adding = !$current;
if ($adding) {
  $current = ['id' => 0, 'subject' => '', 'day' => 'Monday', 'start' => '', 'end' => '', 'room' => 'NB 101', 'section' => $section, 'instructor' => '', 'semester' => ''];
}
$semester_options = array_values(array_unique(array_filter(array_merge($semesters, [$current['semester']]))));

$notice = '';
if (!$is_post) {
  if (isset($_GET['saved'])) $notice = 'Class changes saved.';
  elseif (isset($_GET['deleted'])) $notice = 'Class deleted.';
  elseif (isset($_GET['added'])) $notice = 'Class added.';
}
$error = '';

if ($is_post) {
  $id = (int) ($_POST['class_id'] ?? 0);
  $own = $id === 0;
  foreach ($classes as $c) {
    if ((int) $c['schedule_id'] === $id) $own = true;
  }
  $pick = static fn($name) => ($_POST[$name . '_pick'] ?? '') === '__new__'
    ? trim($_POST[$name . '_new'] ?? '') : trim($_POST[$name . '_pick'] ?? '');

  if (!$own) {
    $error = 'That class was not found in your section.';
  } elseif ($id > 0 && ($_POST['step'] ?? '') === 'delete') {
    executeQuery("CALL delete_class_schedule(?::int, ?)", [$id, $_SESSION['user_id']]);
    header('Location: edit_class.php?deleted=1');
    exit;
  } else {
    $picked_date = strtotime($_POST['date'] ?? '');
    $update = [
      'room' => trim($_POST['room'] ?? ''),
      'day' => $picked_date ? date('l', $picked_date) : '',
      'start' => trim($_POST['start'] ?? ''),
      'end' => trim($_POST['end'] ?? ''),
      'subject' => $pick('subject'),
      'instructor' => $pick('instructor'),
      'semester' => trim($_POST['semester'] ?? ''),
    ];
    $new_room = $update['room'] === '__new__';
    $new_building = ($_POST['building'] ?? '') === '__new__';
    $room_error = '';
    if ($new_room) {
      $number = trim($_POST['room_new'] ?? '');
      if ($new_building) {
        $prefix = strtoupper(trim($_POST['building_code'] ?? ''));
        $building_name = trim($_POST['building_new'] ?? '');
        $taken = $pdo->prepare("SELECT 1 FROM classrooms WHERE code LIKE ? OR lower(building_name) = lower(?) LIMIT 1");
        $taken->execute([$prefix . '-%', $building_name]);
        if (!preg_match('/^[A-Z]{2,5}$/', $prefix) || $building_name === '' || strlen($building_name) > 50) {
          $room_error = 'Enter the building name and a code of 2 to 5 letters.';
        } elseif ($taken->fetchColumn()) {
          $room_error = 'That building name or code already exists.';
        }
      } else {
        $key = $_POST['building'] ?? '';
        $found = $pdo->query("SELECT code, building_name FROM classrooms")->fetchAll();
        $prefix = $building_name = '';
        foreach ($found as $f) {
          if (building_key($f['code']) === $key) {
            $prefix = explode('-', $f['code'])[0];
            $building_name = $f['building_name'];
          }
        }
        if ($prefix === '') $room_error = 'Choose a valid building.';
      }
      if ($room_error === '' && !preg_match('/^[1-9][0-9]{2}$/', $number)) {
        $room_error = 'Room number must be 3 digits, for example 101.';
      }
      $update['room'] = $room_error === '' ? "$prefix $number" : $current['room'];
    }
    $current = array_merge($current, $update);
    $day_no = array_search($update['day'], $day_names, true);
    $room_stmt = $pdo->prepare("SELECT classroom_id FROM classrooms WHERE code = ?");
    $room_stmt->execute([str_replace(' ', '-', $update['room'])]);
    $room_id = $room_stmt->fetchColumn();

    if ($update['subject'] === '') {
      $error = 'Choose or enter the subject.';
    } elseif (!in_array($update['semester'], $semester_options, true)) {
      $error = 'Choose the semester.';
    } elseif (!$day_no) {
      $error = 'Choose a date.';
    } elseif (!($start = strtotime($update['start'])) || !($end = strtotime($update['end'])) || $end <= $start) {
      $error = 'Enter a start time that is earlier than the end time.';
    } elseif ($end - $start < 3600 || $end - $start > 18000) {
      $error = 'A class must be between 1 and 5 hours long.';
    } elseif ($room_error !== '') {
      $error = $room_error;
    } elseif (!$new_room && !$room_id) {
      $error = 'Choose a valid room.';
    } else {
      try {
        // the new room is saved only if the class is saved too
        $pdo->beginTransaction();
        if ($new_room && !$room_id) {
          $pdo->prepare("INSERT INTO classrooms (code, building_name, floor) VALUES (?, ?, ?)")
            ->execute([str_replace(' ', '-', $update['room']), $building_name, (int) $update['room'][strlen($update['room']) - 3]]);
        }
        $stmt = $pdo->prepare("CALL save_class_schedule(?::int, ?, ?, ?::int, ?::time, ?::time, ?, ?, ?, NULL)");
        $stmt->execute([$id, $_SESSION['user_id'], str_replace(' ', '-', $update['room']), $day_no, date('H:i', $start), date('H:i', $end), $update['subject'], $update['instructor'] ?: null, $update['semester']]);
        $id = (int) $stmt->fetchColumn();
        $stmt->closeCursor();
        $pdo->commit();
        header("Location: edit_class.php?class=$id&" . ($adding ? 'added=1' : 'saved=1'));
        exit;
      } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($e->getMessage());
        $error = preg_match('/Schedule conflict: ([^\n]+)/', $e->getMessage(), $m)
          ? 'Schedule conflict: ' . $m[1] : 'Could not save the class.';
      }
    }
  }
}

$subject_options = $pdo->query("SELECT DISTINCT subject FROM class_schedules WHERE is_active ORDER BY subject")->fetchAll(PDO::FETCH_COLUMN);
if ($current['subject'] !== '' && !in_array($current['subject'], $subject_options, true)) $subject_options[] = $current['subject'];
$instructor_options = $pdo->query("SELECT DISTINCT instructor FROM class_schedules WHERE is_active AND instructor IS NOT NULL AND instructor <> '' ORDER BY instructor")->fetchAll(PDO::FETCH_COLUMN);
if ($current['instructor'] !== '' && !in_array($current['instructor'], $instructor_options, true)) $instructor_options[] = $current['instructor'];

$roomMeta = array_values(array_filter($rooms, static fn($room) => $room['code'] === $current['room']));
$date = date('N') == array_search($current['day'], $day_names) ? date('Y-m-d') : date('Y-m-d', strtotime('next ' . $current['day']));
$time_value = static fn($t) => $t === '' ? '' : date('H:i', strtotime($t));
$building_key = $roomMeta ? $roomMeta[0]['building'] : 'new';

$tl = $pdo->prepare("SELECT s.schedule_id, s.start_time, s.end_time, s.subject, sec.name AS who
  FROM class_schedules s JOIN classrooms c USING (classroom_id) JOIN sections sec ON sec.section_id = s.section_id
  WHERE s.is_active AND c.code = ? AND s.day_of_week = ?
  ORDER BY s.start_time");
$tl->execute([str_replace(' ', '-', $current['room']), (int) array_search($current['day'], $day_names, true)]);
$timeline = [];
foreach ($tl as $r) {
  $timeline[] = [
    'label' => slot_label($r['start_time'], $r['end_time']),
    'status' => (int) $r['schedule_id'] === $current['id'] ? $r['subject'] . ' (this class)' : $r['subject'] . ' · ' . $r['who']
  ];
}
if (!$timeline) $timeline[] = ['label' => 'No classes', 'status' => 'Free all day'];

$title = $adding ? 'Add a Class' : 'Edit a Class';
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <link rel="stylesheet" href="assets/css/style.css?v=2">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'schedule'); ?>
    <main class="edit-main flex-grow-1 px-4 px-lg-5 pt-2 pt-lg-5">
      <a href="class_president/add_schedule.php" class="d-inline-flex align-items-center gap-2 text-decoration-none fw-semibold small"><i data-lucide="arrow-left" width="16" height="16"></i>Back to Add / Edit Schedule</a>
      <header class="edit-heading">
        <h1><?php echo $adding ? 'Add a Class' : 'Edit a Class' ?></h1>
        <p>Class president only · <?php echo $escape($current['section']) ?></p>
      </header>
      <?php if ($notice !== '') { ?>
        <div class="alert alert-success edit-alert d-flex flex-wrap align-items-center justify-content-between gap-2" role="status">
          <span><?php echo $escape($notice) ?></span>
          <?php if (!isset($_GET['deleted']) && $current['room'] !== '') { ?>
            <a href="rooms/room_details.php?<?php echo htmlspecialchars(http_build_query(['room' => $current['room'], 'date' => $date])) ?>" class="fw-semibold">View in room schedule</a>
          <?php } ?>
        </div>
      <?php } ?>
      <?php if ($error !== '') { ?><div class="alert alert-danger edit-alert" role="alert"><?php echo $escape($error) ?></div><?php } ?>

      <div class="edit-columns">
        <form method="post" class="edit-form">
          <input type="hidden" name="class_id" value="<?php echo $current['id'] ?>">
          <label class="edit-field">Class to edit<span class="input-with-icon"><i data-lucide="book-open" width="20" height="20"></i>
              <select onchange="window.vacanseeNavigate('class_president/edit_class.php?class=' + encodeURIComponent(this.value))">
                <option value="new" <?php echo $adding ? 'selected' : '' ?>>+ Add a new class</option>
                <?php foreach ($classes as $c) {
                  $v = $view($c); ?>
                  <option value="<?php echo $v['id'] ?>" <?php echo !$adding && $v['id'] === $current['id'] ? 'selected' : '' ?>><?php echo $escape($v['subject'] . ' · ' . substr($v['day'], 0, 3) . ' ' . $v['start']) ?></option>
                <?php } ?>
              </select><i class="select-arrow" data-lucide="chevron-down" width="18" height="18"></i></span></label>
          <section class="form-section">
            <h2>Room</h2>
            <div class="field-grid">
              <label class="edit-field">Building<span class="input-with-icon"><i data-lucide="building-2" width="20" height="20"></i>
                  <select id="building" name="building">
                    <?php foreach ($buildings as $key => $b) { ?>
                      <option value="<?php echo $key ?>" <?php echo $key === $building_key ? 'selected' : '' ?>><?php echo $escape($b['name']) ?></option>
                    <?php } ?>
                    <option value="__new__">+ New building…</option>
                  </select><i class="select-arrow" data-lucide="chevron-down" width="18" height="18"></i></span></label>
              <label class="edit-field">Room<span class="input-with-icon"><i data-lucide="door-open" width="20" height="20"></i>
                  <select name="room" id="room" required>
                    <?php foreach ($rooms as $room) { ?>
                      <option data-building="<?php echo $room['building'] ?>" <?php echo $current['room'] === $room['code'] ? 'selected' : '' ?>><?php echo $escape($room['code']) ?></option>
                    <?php } ?>
                    <option value="__new__">+ New room…</option>
                  </select><i class="select-arrow" data-lucide="chevron-down" width="18" height="18"></i></span></label>
              <label class="edit-field" id="building_new_box" style="display:none">New building name<span class="input-with-icon"><i data-lucide="pencil" width="20" height="20"></i><input type="text" name="building_new" maxlength="50" placeholder="Science Building"></span></label>
              <label class="edit-field" id="building_code_box" style="display:none">Building code<span class="input-with-icon"><i data-lucide="pencil" width="20" height="20"></i><input type="text" name="building_code" maxlength="5" pattern="[A-Za-z]{2,5}" placeholder="SB"></span></label>
              <label class="edit-field span-all" id="room_new_box" style="display:none">New room number<span class="input-with-icon"><i data-lucide="pencil" width="20" height="20"></i><input type="text" name="room_new" maxlength="3" pattern="[1-9][0-9]{2}" placeholder="101 (first digit is the floor)"></span></label>
            </div>
          </section>
          <section class="form-section">
            <h2>Day and time</h2>
            <p class="small text-muted mb-2">Each class must be between 1 and 5 hours long.</p>
            <div class="field-grid">
              <label class="edit-field span-all">Date<span class="input-with-icon"><i data-lucide="calendar-days" width="20" height="20"></i><input type="date" name="date" id="date" value="<?php echo $date ?>" required></span>
                <small class="fw-normal">Repeats every <b id="day-name"><?php echo $escape($current['day']) ?></b></small></label>
              <label class="edit-field">Start time<span class="input-with-icon"><i data-lucide="clock-3" width="20" height="20"></i><input type="time" name="start" id="start" value="<?php echo $time_value($current['start']) ?>" required></span></label>
              <label class="edit-field">End time<span class="input-with-icon"><i data-lucide="clock-3" width="20" height="20"></i><input type="time" name="end" id="end" value="<?php echo $time_value($current['end']) ?>" required></span></label>
            </div>
          </section>
          <section class="form-section">
            <h2>Class</h2>
            <div class="field-grid">
              <label class="edit-field">Section<span class="input-with-icon"><i data-lucide="users" width="20" height="20"></i><input type="text" value="<?php echo $escape($current['section']) ?>" readonly></span></label>
              <label class="edit-field">Semester<span class="input-with-icon"><i data-lucide="calendar-range" width="20" height="20"></i>
                  <select name="semester" required>
                    <option value="" disabled <?php echo $current['semester'] === '' ? 'selected' : '' ?>>Select semester</option>
                    <?php foreach ($semester_options as $s) { ?>
                      <option value="<?php echo $escape($s) ?>" <?php echo $current['semester'] === $s ? 'selected' : '' ?>><?php echo $escape($s) ?></option>
                    <?php } ?>
                  </select><i class="select-arrow" data-lucide="chevron-down" width="18" height="18"></i></span></label>
              <label class="edit-field">Subject<span class="input-with-icon"><i data-lucide="book-open" width="20" height="20"></i>
                  <select name="subject_pick" data-new="subject" required>
                    <option value="" disabled <?php echo $current['subject'] === '' ? 'selected' : '' ?>>Select a subject</option>
                    <?php foreach ($subject_options as $s) { ?>
                      <option value="<?php echo $escape($s) ?>" <?php echo $current['subject'] === $s ? 'selected' : '' ?>><?php echo $escape($s) ?></option>
                    <?php } ?>
                    <option value="__new__">+ New subject…</option>
                  </select><i class="select-arrow" data-lucide="chevron-down" width="18" height="18"></i></span></label>
              <label class="edit-field">Instructor<span class="input-with-icon"><i data-lucide="user-round" width="20" height="20"></i>
                  <select name="instructor_pick" data-new="instructor">
                    <option value="" <?php echo $current['instructor'] === '' ? 'selected' : '' ?>>No instructor</option>
                    <?php foreach ($instructor_options as $s) { ?>
                      <option value="<?php echo $escape($s) ?>" <?php echo $current['instructor'] === $s ? 'selected' : '' ?>><?php echo $escape($s) ?></option>
                    <?php } ?>
                    <option value="__new__">+ New instructor…</option>
                  </select><i class="select-arrow" data-lucide="chevron-down" width="18" height="18"></i></span></label>
              <label class="edit-field span-all" id="subject_new_box" style="display:none">New subject name<span class="input-with-icon"><i data-lucide="pencil" width="20" height="20"></i><input type="text" name="subject_new" maxlength="100" placeholder="Type the new subject"></span></label>
              <label class="edit-field span-all" id="instructor_new_box" style="display:none">New instructor name<span class="input-with-icon"><i data-lucide="pencil" width="20" height="20"></i><input type="text" name="instructor_new" maxlength="100" placeholder="Type the new instructor"></span></label>
            </div>
          </section>
          <div class="form-footer"><a href="class_president/add_schedule.php" class="btn btn-outline-brand fw-semibold px-4 d-inline-flex align-items-center justify-content-center gap-2"><i data-lucide="x" width="18" height="18"></i>Cancel</a><button type="submit" name="step" value="save" class="btn btn-brand text-white fw-semibold px-4"><?php echo $adding ? 'Add class' : 'Save changes' ?></button><?php if (!$adding) { ?><button type="submit" name="step" value="delete" formnovalidate onclick="return confirm('Delete this class from your schedule?')" class="btn btn-outline-danger fw-semibold px-4 me-auto" style="order:-1">Delete class</button><?php } ?></div>
        </form>

        <aside class="room-schedule">
          <h2><?php echo $escape($current['room']) ?> on <?php echo $escape($current['day']) ?></h2>
          <div class="schedule-lines">
            <?php foreach ($timeline as $slot) { ?>
              <div class="schedule-line"><span><?php echo $escape($slot['label']) ?></span><strong><?php echo $escape($slot['status']) ?></strong></div>
            <?php } ?>
          </div>
          <div class="conflict-panel"><b><i data-lucide="triangle-alert" width="20" height="20"></i>Conflict check</b>
            <p><?php echo $error !== '' ? $escape($error) : 'No conflict found. Saving checks this room and your section for overlaps.' ?></p>
          </div>
        </aside>
      </div>
    </main>
  </div>
  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
  <script>
    var building = document.getElementById("building");
    var room = document.getElementById("room");
    var date = document.getElementById("date");
    var start = document.getElementById("start");
    var end = document.getElementById("end");


    function toggle(id, show) {
      var box = document.getElementById(id);
      box.style.display = show ? "" : "none";
      box.querySelector("input").required = show;
    }

    function showNewFields() {
      toggle("building_new_box", building.value === "__new__");
      toggle("building_code_box", building.value === "__new__");
      toggle("room_new_box", room.value === "__new__");
    }

    function showRooms() {
      for (var option of room.options) {
        option.hidden = option.disabled = option.value !== "__new__" && option.dataset.building !== building.value;
      }
      if (room.selectedOptions.length == 0 || room.selectedOptions[0].disabled) {
        room.value = room.querySelector("option:not(:disabled)").value;
      }
      showNewFields();
    }
    building.onchange = showRooms;
    room.onchange = showNewFields;
    showRooms();

    date.onchange = function() {
      if (date.value) {
        document.getElementById("day-name").textContent = new Date(date.value + "T00:00").toLocaleDateString("en-US", {
          weekday: "long"
        });
      }
    };

    var oldStart = start.value;
    start.onchange = function() {
      if (start.value && oldStart && end.value) {
        var time = end.valueAsNumber + start.valueAsNumber - Date.parse("1970-01-01T" + oldStart + "Z");
        if (time < 86400000) end.valueAsNumber = time;
      }
      oldStart = start.value;
    };
    document.querySelectorAll("select[data-new]").forEach(function(select) {
      var box = document.getElementById(select.dataset.new + "_new_box");
      var input = box.querySelector("input");

      function sync() {
        var isNew = select.value === "__new__";
        box.style.display = isNew ? "" : "none";
        input.required = isNew;
      }
      select.addEventListener("change", sync);
      sync();
    });
  </script>
</body>

</html>