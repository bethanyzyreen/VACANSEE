<?php
session_start();
include "shared/data/rooms.php";
include "shared/auth/user.php";
include "shared/layout/sidebar.php";

$section = "BSIT 3-1";
$semester = "";
$error = "";
$rows = [];
$review = false;
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

if (isset($_GET['change']) || (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'cancel')) {
  unset($_SESSION['schedule_review']);
  header('Location: add_schedule.php');
  exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'confirm') {
  $pending = $_SESSION['schedule_review'] ?? null;
  if (!$pending || empty($pending['rows'])) {
    $error = "Your upload review expired. Please upload the schedule again.";
  } else {
    $added = array_values(array_filter($pending['rows'], static fn($row) => empty($row['conflict'])));
    $_SESSION['schedule_added'] = ['section' => $pending['section'], 'semester' => $pending['semester'], 'count' => count($added), 'conflicts' => count($pending['rows']) - count($added)];
    $_SESSION['class_schedule'] = $added;
    unset($_SESSION['schedule_review']);
    header('Location: schedule_added.php');
    exit;
  }
} elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_FILES['schedule_file'])) {
  $section = trim($_POST['section'] ?? '');
  $semester = trim($_POST['semester'] ?? '');
  if ($section === '' || $semester === '') {
    $error = "Please enter the section and the semester.";
  } elseif ($_FILES['schedule_file']['error'] !== UPLOAD_ERR_OK) {
    $error = "Please choose a schedule file to upload.";
  } elseif (strtolower(pathinfo($_FILES['schedule_file']['name'], PATHINFO_EXTENSION)) !== 'csv') {
    $error = "Only CSV files can be read for now. In Excel, use File > Save As > CSV.";
  } else {
    $handle = fopen($_FILES['schedule_file']['tmp_name'], 'r');
    $header = $handle ? fgetcsv($handle) : false;
    $columns = [];
    foreach ($header ?: [] as $i => $name) $columns[strtolower(trim($name, " \t\n\r\0\x0B\xEF\xBB\xBF"))] = $i;
    $needed = ['subject', 'day', 'start time', 'end time', 'room'];
    $missing = array_values(array_filter($needed, static fn($name) => !isset($columns[$name])));
    if ($missing) {
      $error = 'Missing column(s): ' . implode(', ', $missing) . '.';
    } else {
      while (($line = fgetcsv($handle)) !== false) {
        if (count($line) === 1 && trim($line[0]) === '') continue;
        $rows[] = ['subject' => trim($line[$columns['subject']] ?? ''), 'day' => trim($line[$columns['day']] ?? ''), 'start' => trim($line[$columns['start time']] ?? ''), 'end' => trim($line[$columns['end time']] ?? ''), 'room' => trim($line[$columns['room']] ?? ''), 'conflict' => false];
      }
      if (!$rows) $error = "The file has no schedule rows.";
      else {
        foreach ($rows as $i => &$row) {
          $start = strtotime($row['start']); $end = strtotime($row['end']);
          if (!$start || !$end || $end <= $start) { $row['conflict'] = true; $row['reason'] = 'Check class times'; continue; }
          foreach ($rows as $j => $other) {
            if ($j >= $i || strcasecmp($row['day'], $other['day']) !== 0 || strcasecmp($row['room'], $other['room']) !== 0) continue;
            $otherStart = strtotime($other['start']); $otherEnd = strtotime($other['end']);
            if ($otherStart && $otherEnd && $start < $otherEnd && $end > $otherStart) {
              $row['conflict'] = true; $row['reason'] = 'Overlaps another uploaded class';
              $rows[$j]['conflict'] = true; $rows[$j]['reason'] = 'Overlaps another uploaded class';
            }
          }
        }
        unset($row);
        $_SESSION['schedule_review'] = ['section' => $section, 'semester' => $semester, 'filename' => basename($_FILES['schedule_file']['name']), 'rows' => $rows];
        $review = true;
      }
    }
    if (is_resource($handle)) fclose($handle);
  }
}

if (!$review && !empty($_SESSION['schedule_review'])) {
  $reviewData = $_SESSION['schedule_review']; $section = $reviewData['section']; $semester = $reviewData['semester']; $rows = $reviewData['rows']; $review = true;
}
$reviewData = $_SESSION['schedule_review'] ?? ['filename' => ''];
$conflictCount = count(array_filter($rows, static fn($row) => !empty($row['conflict'])));
$addCount = count($rows) - $conflictCount;
$title = $review ? "Review Upload" : "Add / Edit Schedule";
include "shared/layout/head.php";
?>
<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'schedule'); ?>
<<<<<<< HEAD

      <main class="flex-grow-1 d-flex flex-column px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
=======
    <main class="flex-grow-1 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <?php if (!$review) { ?>
>>>>>>> dd5873dabe4877227943ed09221189c6f8d4231b
      <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0"><i data-lucide="calendar-plus" width="26" height="26"></i></div>
        <div class="me-auto"><h1 class="page-title fw-bold text-brand mb-0">Add / Edit Schedule</h1><div class="text-muted-brand">Only the class president can add or edit the section schedule</div></div>
        <a href="edit_class.php" class="btn btn-withdraw fw-semibold px-4 d-inline-flex align-items-center">Edit a class</a>
      </div>
      <?php } else { ?>
      <a href="add_schedule.php" class="small text-decoration-none text-brand d-inline-flex align-items-center gap-2 mb-3"><i data-lucide="arrow-left" width="17" height="17"></i>Back to Add / Edit Schedule</a>
      <div class="d-flex align-items-center gap-3 mb-4"><div class="bg-brand-soft text-brand rounded-4 d-flex align-items-center justify-content-center icon-lg"><i data-lucide="file-check-2" width="25" height="25"></i></div><div><h1 class="page-title fw-bold text-brand mb-0">Review Upload</h1><div class="text-muted-brand">Check the schedule details before adding them</div></div></div>
      <?php } ?>
<<<<<<< HEAD

      <?php if ($notice != "") { ?>
        <div class="alert alert-success d-flex align-items-center gap-2 py-2 mb-3" role="alert">
          <i data-lucide="circle-check-big" width="20" height="20"></i>
          <div><?php echo htmlspecialchars($notice) ?></div>
        </div>
      <?php } ?>

      <form method="post" enctype="multipart/form-data" class="reservation-card bg-white p-4 flex-grow-1 d-flex flex-column">
=======
      <?php if ($error !== '') { ?><div class="alert alert-danger" role="alert"><?php echo $escape($error) ?></div><?php } ?>
      <?php if (!$review) { ?>
      <form method="post" enctype="multipart/form-data" class="reservation-card bg-white p-4">
>>>>>>> dd5873dabe4877227943ed09221189c6f8d4231b
        <div class="row g-3 mb-3">
          <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="section">Section</label><input id="section" type="text" name="section" class="form-control" value="<?php echo $escape($section) ?>" placeholder="e.g. BSIT 3-1" required></div>
          <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="semester">Semester</label><input id="semester" type="text" name="semester" class="form-control" value="<?php echo $escape($semester) ?>" placeholder="e.g. 1st Semester" required></div>
        </div>
<<<<<<< HEAD

        <label id="drop-zone" for="schedule-file"
          class="drop-zone d-flex flex-column align-items-center justify-content-center text-center rounded-4 w-100 p-4 flex-grow-1">
          <i data-lucide="upload" width="44" height="44" class="mb-3"></i>
          <div class="fw-bold fs-5 mb-2">Drag your schedule file here</div>
          <div class="mb-3">Excel or CSV with: Subject, Day, Start time, End time, Room</div>
          <span class="btn btn-brand text-white fw-semibold d-inline-flex align-items-center gap-2 px-4">
            <i data-lucide="file-text" width="18" height="18"></i>Choose file
          </span>
          <div id="file-name" class="mt-3 fw-semibold text-brand"></div>
          <input type="file" id="schedule-file" name="schedule_file" accept=".csv,.xlsx,.xls" class="d-none">
=======
        <label id="drop-zone" for="schedule-file" class="drop-zone d-flex flex-column align-items-center justify-content-center text-center rounded-4 w-100 p-4">
          <i data-lucide="upload" width="44" height="44" class="mb-3"></i><div class="fw-bold fs-5 mb-2">Drag your schedule file here</div><div class="mb-3">CSV with: Subject, Day, Start time, End time, Room</div>
          <span class="btn btn-brand text-white fw-semibold d-inline-flex align-items-center gap-2 px-4"><i data-lucide="file-text" width="18" height="18"></i>Choose file</span>
          <div id="file-name" class="mt-3 fw-semibold text-brand"></div><input type="file" id="schedule-file" name="schedule_file" accept=".csv" class="d-none" required>
>>>>>>> dd5873dabe4877227943ed09221189c6f8d4231b
        </label>
        <div class="d-flex justify-content-end mt-4"><button class="btn btn-brand text-white fw-semibold px-4" type="submit">Review schedule <i data-lucide="arrow-right" width="17" height="17" class="ms-1"></i></button></div>
      </form>
      <?php } else { ?>
      <div class="bg-white border rounded-4 p-4">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><div><h2 class="h5 fw-bold mb-1">Schedule for <?php echo $escape($section) ?></h2><div class="text-muted-brand"><?php echo $escape($semester) ?> · <?php echo $escape($reviewData['filename'] ?? '') ?></div></div><span class="badge rounded-pill bg-brand-soft text-brand align-self-start"><?php echo count($rows) ?> classes · <?php echo $conflictCount ?> conflict<?php echo $conflictCount === 1 ? '' : 's' ?></span></div>
        <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Time</th><th>Day</th><th>Subject</th><th>Room</th><th>Check</th></tr></thead><tbody>
          <?php foreach ($rows as $row) { ?><tr><td><?php echo $escape($row['start']) ?> – <?php echo $escape($row['end']) ?></td><td><?php echo $escape($row['day']) ?></td><td><?php echo $escape($row['subject']) ?></td><td><?php echo $escape($row['room']) ?></td><td><?php if (!empty($row['conflict'])) { ?><span class="badge text-bg-warning">Needs attention</span><div class="small text-muted mt-1"><?php echo $escape($row['reason'] ?? 'Conflict detected') ?></div><?php } else { ?><span class="text-success fw-semibold">Ready</span><?php } ?></td></tr><?php } ?>
        </tbody></table></div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-2"><a href="add_schedule.php?change=1" class="btn btn-outline-brand px-4" onclick="document.getElementById('cancel-review').submit(); return false;">Choose another file</a><form id="cancel-review" method="post" action="add_schedule.php?clear=1"><input type="hidden" name="action" value="cancel"></form><form method="post"><input type="hidden" name="action" value="confirm"><button class="btn btn-brand text-white fw-semibold px-4" type="submit">Add <?php echo $addCount ?> classes to schedule</button></form></div>
      </div>
      <?php } ?>
    </main>
  </div>
  <?php include "shared/layout/scripts.php"; ?>
  <script>
    const zone=document.getElementById('drop-zone'), input=document.getElementById('schedule-file'), label=document.getElementById('file-name');
    if(zone&&input){input.addEventListener('change',()=>label.textContent=input.files.length?input.files[0].name:'');['dragenter','dragover'].forEach(n=>zone.addEventListener(n,e=>{e.preventDefault();zone.classList.add('drag-over')}));['dragleave','drop'].forEach(n=>zone.addEventListener(n,e=>{e.preventDefault();zone.classList.remove('drag-over')}));zone.addEventListener('drop',e=>{if(e.dataTransfer.files.length){input.files=e.dataTransfer.files;label.textContent=input.files[0].name}})}
  </script>
</body>
</html>
