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
<style>
.review-page{box-sizing:border-box;display:flex;flex-direction:column;gap:18px;min-width:0;overflow:hidden;padding:32px!important}
.prototype-back{display:inline-flex;align-items:center;gap:8px;font-size:17px;font-weight:600;text-decoration:none;color:var(--brand)}
.prototype-heading{display:flex;align-items:center;gap:16px}
.prototype-heading-icon{flex:none;width:56px;height:56px;border-radius:16px;background:var(--brand-gradient);color:#fff;display:flex;align-items:center;justify-content:center}
.prototype-heading h1{margin:0;font-size:36px;line-height:1.3;color:var(--brand)}
.prototype-heading>div:last-child>div{font-size:17px;color:var(--text-muted-brand)}
.review-list{flex:1;min-height:0;display:flex;flex-direction:column;gap:10px}
.review-row{flex:1;min-height:66px;display:grid;grid-template-columns:1.2fr .9fr 1.4fr .8fr 1.2fr;align-items:center;gap:16px;padding:0 22px;background:#fff;border:1px solid #d9c3c5;border-radius:14px;font-size:17px}
.review-labels{flex:none;min-height:32px;padding:0 23px;border:0;background:transparent;font-size:15px;font-weight:600;color:#463436}
.review-conflict{background:#fbf1f2;border-color:#e5bec1}
.check-ready,.check-conflict{display:inline-flex;align-items:center;gap:6px;font-weight:600}
.check-ready{color:#14612f}.check-conflict{color:#8c1515}
.review-actions{display:flex;justify-content:flex-end;gap:12px}
.review-actions form{margin:0}
.btn-prototype{min-height:50px;display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 22px;border-radius:10px;font:600 17px Poppins,sans-serif;white-space:nowrap;cursor:pointer}
.btn-prototype-outline{color:var(--brand);background:#fff;border:1px solid var(--brand)}
.btn-prototype-primary{color:#fff;background:var(--brand-gradient);border:1px solid var(--brand)}
@media(max-width:1000px){.review-page{overflow:visible}.review-row{grid-template-columns:1.2fr .9fr 1.4fr .8fr 1.2fr;font-size:14px;padding:0 12px;gap:8px}.prototype-heading h1{font-size:30px}}
@media(max-width:650px){.review-row{grid-template-columns:1fr 1fr;min-height:auto;padding:14px}.review-labels{display:none}.review-row>div:nth-child(3)::before{content:'Subject: ';font-weight:600}.review-row>div:nth-child(4)::before{content:'Room: ';font-weight:600}.review-actions{flex-direction:column}.review-actions form,.btn-prototype{width:100%}}
</style>
<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'schedule'); ?>
    <main class="flex-grow-1 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5 <?php echo $review ? 'review-page' : '' ?>">
      <?php if (!$review) { ?>
      <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0"><i data-lucide="calendar-plus" width="26" height="26"></i></div>
        <div class="me-auto"><h1 class="page-title fw-bold text-brand mb-0">Add / Edit Schedule</h1><div class="text-muted-brand">Only the class president can add or edit the section schedule</div></div>
        <a href="edit_class.php" class="btn btn-withdraw fw-semibold px-4 d-inline-flex align-items-center">Edit a class</a>
      </div>
      <?php } else { ?>
      <a href="add_schedule.php?change=1" class="prototype-back"><i data-lucide="arrow-left" width="20" height="20"></i>Choose another file</a>
      <div class="prototype-heading"><div class="prototype-heading-icon"><i data-lucide="file-text" width="30" height="30"></i></div><div><h1>Review Schedule</h1><div><?php echo $escape($section) ?> · <?php echo $escape($reviewData['filename'] ?: 'Schedule file') ?> · <?php echo $addCount ?> classes ready<?php if ($conflictCount) { ?>, <?php echo $conflictCount ?> with conflict<?php } ?></div></div></div>
      <?php } ?>
      <?php if ($error !== '') { ?><div class="alert alert-danger" role="alert"><?php echo $escape($error) ?></div><?php } ?>
      <?php if (!$review) { ?>
      <form method="post" enctype="multipart/form-data" class="reservation-card bg-white p-4">
        <div class="row g-3 mb-3">
          <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="section">Section</label><input id="section" type="text" name="section" class="form-control" value="<?php echo $escape($section) ?>" placeholder="e.g. BSIT 3-1" required></div>
          <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="semester">Semester</label><input id="semester" type="text" name="semester" class="form-control" value="<?php echo $escape($semester) ?>" placeholder="e.g. 1st Semester" required></div>
        </div>
        <label id="drop-zone" for="schedule-file" class="drop-zone d-flex flex-column align-items-center justify-content-center text-center rounded-4 w-100 p-4">
          <i data-lucide="upload" width="44" height="44" class="mb-3"></i><div class="fw-bold fs-5 mb-2">Drag your schedule file here</div><div class="mb-3">CSV with: Subject, Day, Start time, End time, Room</div>
          <span class="btn btn-brand text-white fw-semibold d-inline-flex align-items-center gap-2 px-4"><i data-lucide="file-text" width="18" height="18"></i>Choose file</span>
          <div id="file-name" class="mt-3 fw-semibold text-brand"></div><input type="file" id="schedule-file" name="schedule_file" accept=".csv" class="d-none" required>
        </label>
        <div class="d-flex justify-content-end mt-4"><button class="btn btn-brand text-white fw-semibold px-4" type="submit">Review schedule <i data-lucide="arrow-right" width="17" height="17" class="ms-1"></i></button></div>
      </form>
      <?php } else { ?>
      <div class="review-list">
        <div class="review-row review-labels"><div>Time</div><div>Day</div><div>Subject</div><div>Room</div><div>Check</div></div>
        <?php foreach ($rows as $row) { ?><div class="review-row <?php echo !empty($row['conflict']) ? 'review-conflict' : '' ?>"><div><strong><?php echo $escape($row['start']) ?> – <?php echo $escape($row['end']) ?></strong></div><div><?php echo $escape($row['day']) ?></div><div><?php echo $escape($row['subject']) ?></div><div><?php echo $escape($row['room']) ?></div><div><?php if (!empty($row['conflict'])) { ?><span class="check-conflict"><i data-lucide="triangle-alert" width="20" height="20"></i><?php echo $escape($row['reason'] ?? 'Room already taken') ?></span><?php } else { ?><span class="check-ready"><i data-lucide="circle-check" width="20" height="20"></i>Ready</span><?php } ?></div></div><?php } ?>
      </div>
      <div class="review-actions"><form method="post"><input type="hidden" name="action" value="cancel"><button class="btn-prototype btn-prototype-outline" type="submit"><i data-lucide="x" width="20" height="20"></i>Cancel</button></form><form method="post"><input type="hidden" name="action" value="confirm"><button class="btn-prototype btn-prototype-primary" type="submit"><i data-lucide="check" width="20" height="20"></i>Add <?php echo $addCount ?> classes to schedule</button></form></div>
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
