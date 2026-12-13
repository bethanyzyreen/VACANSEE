<?php
session_start();
date_default_timezone_set('Asia/Manila');
include __dir__ . "/../shared/data/rooms.php";
include __dir__ . "/../shared/auth/user.php";
include __dir__ . "/../shared/layout/sidebar.php";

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
  } elseif ($id > 0 && ($_POST['action'] ?? '') === 'delete') {
    $pdo->prepare("UPDATE class_schedules SET is_active = FALSE WHERE schedule_id = ? AND section_id = ?")
      ->execute([$id, $section_id]);
    $what = "$current[subject] ($current[room], $current[day] $current[start] - $current[end])";
    $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)")
      ->execute([$_SESSION['user_id'], "Deleted class $what of $section"]);
    $pdo->prepare("INSERT INTO notifications (user_id, message) SELECT user_id, ? FROM users WHERE section_id = ? AND role = 'class_rep'")
      ->execute(["$section class removed from the schedule: $what", $section_id]);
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
    } elseif (!$room_id) {
      $error = 'Choose a valid room.';
    } else {
      try {
        $values = [$room_id, $day_no, date('H:i', $start), date('H:i', $end), $update['subject'], $update['instructor'] ?: null, $update['semester']];
        if ($id === 0) {
          $stmt = $pdo->prepare("INSERT INTO class_schedules (classroom_id, day_of_week, start_time, end_time, subject, instructor, semester, section_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?) RETURNING schedule_id");
          $stmt->execute(array_merge($values, [$section_id]));
          $id = (int) $stmt->fetchColumn();
        } else {
          $pdo->prepare("UPDATE class_schedules SET classroom_id = ?, day_of_week = ?, start_time = ?, end_time = ?, subject = ?, instructor = ?, semester = ?
            WHERE schedule_id = ? AND section_id = ?")
            ->execute(array_merge($values, [$id, $section_id]));
        }
        $verb = $adding ? 'added' : 'updated';
        $what = "$update[subject] ($update[room], $update[day] " . date('g:i A', $start) . ' - ' . date('g:i A', $end) . ')';
        $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)")
          ->execute([$_SESSION['user_id'], ucfirst($verb) . " class $what of $section"]);
        $pdo->prepare("INSERT INTO notifications (user_id, message) SELECT user_id, ? FROM users WHERE section_id = ? AND role = 'class_rep'")
          ->execute(["$section class $verb: $what", $section_id]);
        header("Location: edit_class.php?class=$id&" . ($adding ? 'added=1' : 'saved=1'));
        exit;
      } catch (PDOException $e) {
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
$buildingName = $roomMeta ? ($buildings[$roomMeta[0]['building']]['name'] ?? 'New Building') : 'New Building';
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
include __dir__ . "/../shared/layout/head.php";
?>
<style>
  .edit-main {
    flex: 1;
    min-width: 0;
    min-height: 0;
    min-height: 100vh;
    box-sizing: border-box;
    padding-bottom: 0;
    display: flex;
    flex-direction: column;
    gap: 20px
  }

  .edit-main::after {
    content: "";
    display: block;
    width: 100%;
    height: 40px;
    flex: 0 0 40px
  }

  .edit-heading {
    margin: 0
  }

  .edit-heading h1 {
    margin: 0;
    color: var(--brand);
    font-size: 1.75rem;
    line-height: 1.3;
    font-weight: 700
  }

  .edit-heading p {
    margin: 2px 0 0;
    color: #28191a;
    font-size: 15px
  }

  .edit-alert {
    padding: 9px 14px;
    border-radius: 10px;
    margin: 0;
    font-size: 14px
  }

  .edit-columns {
    flex: 1;
    min-height: 0;
    margin-bottom: 0;
    padding-bottom: 0;
    display: grid;
    grid-template-columns: minmax(0, 1.8fr) minmax(340px, 1fr);
    gap: 20px
  }

  .edit-form,
  .room-schedule {
    min-width: 0;
    height: 100%;
    box-sizing: border-box;
    border: 1px solid #dec3c5;
    border-radius: 14px;
    background: #fff
  }

  .edit-form {
    padding: 25px 28px 24px;
    display: flex;
    flex-direction: column;
    gap: 24px
  }

  .form-section {
    display: flex;
    flex-direction: column;
    gap: 12px
  }

  .form-section h2 {
    margin: 0;
    color: var(--brand);
    font-size: 19px;
    font-weight: 700;
    line-height: 1.4
  }

  .field-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px 16px
  }

  .field-grid .span-all {
    grid-column: 1/-1
  }

  .edit-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
    color: #171313;
    font-size: 15px;
    font-weight: 600
  }

  .input-with-icon {
    position: relative;
    display: block
  }

  .input-with-icon>i,
  .input-with-icon>svg {
    position: absolute !important;
    left: 14px !important;
    top: 50% !important;
    transform: translateY(-50%) !important;
    width: 20px;
    height: 20px;
    color: var(--brand) !important;
    stroke: var(--brand) !important;
    pointer-events: none;
    z-index: 2
  }

  .input-with-icon>.select-arrow {
    left: auto !important;
    right: 14px !important;
    color: #241819 !important;
    stroke: #241819 !important
  }

  .edit-field input,
  .edit-field select {
    width: 100%;
    height: 48px;
    box-sizing: border-box;
    border: 1px solid #967c7e;
    border-radius: 10px;
    background: #fff;
    color: #201a1a;
    padding: 0 14px 0 44px;
    font: 400 17px Poppins, sans-serif;
    outline: none
  }

  .edit-field select {
    appearance: none;
    -webkit-appearance: none;
    padding-right: 44px
  }

  .edit-field input::placeholder {
    color: #94898a;
    opacity: 1
  }

  .edit-field input:focus,
  .edit-field select:focus {
    border-color: var(--brand);
    box-shadow: 0 0 0 2px rgba(122, 22, 24, .12)
  }

  .form-footer {
    margin-top: auto;
    padding-top: 16px;
    border-top: 1px solid #dec3c5;
    display: flex;
    justify-content: flex-end;
    gap: 12px
  }

  .form-footer a,
  .form-footer button {
    height: 52px;
    box-sizing: border-box;
    padding: 0 22px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    font: 600 16px Poppins, sans-serif;
    text-decoration: none;
    cursor: pointer
  }

  .room-schedule {
    padding: 24px;
    display: flex;
    flex-direction: column;
    overflow: hidden
  }

  .room-schedule h2 {
    margin: 0 0 10px;
    color: var(--brand);
    font-size: 19px;
    font-weight: 700
  }

  .schedule-lines {
    display: flex;
    flex-direction: column
  }

  .schedule-line {
    min-height: 50px;
    box-sizing: border-box;
    display: grid;
    grid-template-columns: 1fr auto;
    align-items: center;
    gap: 12px;
    border-bottom: 1px solid #dec3c5;
    color: #28191a;
    font-size: 16px
  }

  .schedule-line strong {
    color: #111;
    font-size: 16px;
    font-weight: 700;
    text-align: right
  }

  .conflict-panel {
    margin-top: 16px;
    padding: 16px 20px 17px;
    border-radius: 12px;
    background: #fbf1f2;
    color: #28191a;
    font-size: 16px;
    line-height: 1.55
  }

  .conflict-panel b {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
    color: var(--brand);
    font-size: 16px;
    line-height: 1.35
  }

  .conflict-panel p {
    margin: 0
  }

  @media(max-width:1100px) {
    .edit-columns {
      grid-template-columns: minmax(0, 1.5fr) minmax(300px, 1fr)
    }

    .edit-form {
      padding: 22px
    }
  }

  @media(max-height:850px) and (min-width:851px) {
    .edit-main {
      gap: 16px
    }

    .edit-main::after {
      height: 24px;
      flex-basis: 24px
    }

    .edit-form {
      padding: 18px 22px 16px;
      gap: 12px
    }

    .form-section {
      gap: 8px
    }

    .field-grid {
      gap: 8px 14px
    }

    .edit-field {
      font-size: 14px;
      gap: 4px
    }

    .edit-field input,
    .edit-field select {
      height: 44px;
      font-size: 15px
    }

    .form-footer {
      padding-top: 10px
    }

    .form-footer a,
    .form-footer button {
      height: 44px;
      font-size: 15px
    }

    .room-schedule {
      padding: 18px
    }

    .schedule-line {
      min-height: 44px;
      font-size: 14px
    }

    .schedule-line strong {
      font-size: 14px
    }

    .conflict-panel {
      margin-top: 12px;
      padding: 12px 16px;
      font-size: 14px
    }

    .conflict-panel b {
      font-size: 15px
    }
  }

  @media(max-width:850px) {
    .edit-main {
      height: auto;
      min-height: 100vh;
      overflow: visible
    }

    .edit-columns {
      grid-template-columns: 1fr;
      gap: 24px;
      margin-bottom: 0;
      padding-bottom: 0
    }

    .edit-form,
    .room-schedule {
      height: auto
    }

    .edit-form {
      min-height: 650px
    }

    .room-schedule {
      min-height: 520px
    }
  }

  @media(max-width:520px) {
    .edit-heading h1 {
      font-size: 31px
    }

    .edit-form {
      padding: 20px 16px;
      gap: 20px
    }

    .field-grid {
      grid-template-columns: 1fr
    }

    .field-grid .span-all {
      grid-column: auto
    }

    .form-footer a,
    .form-footer button {
      flex: 1;
      padding: 0 12px
    }

    .room-schedule {
      padding: 20px
    }
  }
</style>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'schedule'); ?>
    <main class="edit-main flex-grow-1 px-4 px-lg-5 pt-2 pt-lg-5">
      <a href="class_president/add_schedule.php" class="d-inline-flex align-items-center gap-2 text-decoration-none fw-semibold small"><i data-lucide="arrow-left" width="16" height="16"></i>Back to Add / Edit Schedule</a>
      <header class="edit-heading">
        <h1><?php echo $adding ? 'Add a Class' : 'Edit a Class' ?></h1>
        <p>Class president only · <?php echo $escape($current['section']) ?></p>
      </header>
      <?php if ($notice !== '') { ?><div class="alert alert-success edit-alert" role="status"><?php echo $escape($notice) ?></div><?php } ?>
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
                  <select id="building">
                    <?php foreach ($buildings as $key => $b) { ?>
                      <option value="<?php echo $key ?>" <?php echo $key === $building_key ? 'selected' : '' ?>><?php echo $escape($b['name']) ?></option>
                    <?php } ?>
                  </select><i class="select-arrow" data-lucide="chevron-down" width="18" height="18"></i></span></label>
              <label class="edit-field">Room<span class="input-with-icon"><i data-lucide="door-open" width="20" height="20"></i>
                  <select name="room" id="room" required>
                    <?php foreach ($rooms as $room) { ?>
                      <option data-building="<?php echo $room['building'] ?>" <?php echo $current['room'] === $room['code'] ? 'selected' : '' ?>><?php echo $escape($room['code']) ?></option>
                    <?php } ?>
                  </select><i class="select-arrow" data-lucide="chevron-down" width="18" height="18"></i></span></label>
            </div>
          </section>
          <section class="form-section">
            <h2>Day and time</h2>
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
          <div class="form-footer"><a href="class_president/add_schedule.php" class="btn btn-outline-brand fw-semibold px-4 d-inline-flex align-items-center justify-content-center gap-2"><i data-lucide="x" width="18" height="18"></i>Cancel</a><button type="submit" name="action" value="save" class="btn btn-brand text-white fw-semibold px-4"><?php echo $adding ? 'Add class' : 'Save changes' ?></button><?php if (!$adding) { ?><button type="submit" name="action" value="delete" formnovalidate onclick="return confirm('Delete this class from your schedule?')" class="btn btn-outline-danger fw-semibold px-4 me-auto" style="order:-1">Delete class</button><?php } ?></div>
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
  <?php include __dir__ . "/../shared/layout/scripts.php"; ?>
  <script>
    var building = document.getElementById("building");
    var room = document.getElementById("room");
    var date = document.getElementById("date");
    var start = document.getElementById("start");
    var end = document.getElementById("end");

    // show only the rooms of the chosen building
    function showRooms() {
      for (var option of room.options) {
        option.hidden = option.disabled = option.dataset.building !== building.value;
      }
      if (room.selectedOptions.length == 0 || room.selectedOptions[0].disabled) {
        room.value = room.querySelector("option:not(:disabled)").value;
      }
    }
    building.onchange = showRooms;
    showRooms();

    date.onchange = function() {
      if (date.value) {
        document.getElementById("day-name").textContent = new Date(date.value + "T00:00").toLocaleDateString("en-US", {
          weekday: "long"
        });
      }
    };

    // moving the start time moves the end time too, keeping the class length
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