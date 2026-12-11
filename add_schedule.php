<?php
include "shared/data/rooms.php";
include "shared/auth/user.php";
include "shared/layout/sidebar.php";

$section = "BSIT 3-1";
$semester = "";
$error = "";
$notice = "";
$rows = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') == 'POST') {
  $section = trim($_POST['section'] ?? '');
  $semester = trim($_POST['semester'] ?? '');

  if ($section == "" || $semester == "") {
    $error = "Please enter the section and the semester.";
  } elseif (!isset($_FILES['schedule_file']) || $_FILES['schedule_file']['error'] != UPLOAD_ERR_OK) {
    $error = "Please choose a schedule file to upload.";
  } else {
    $ext = strtolower(pathinfo($_FILES['schedule_file']['name'], PATHINFO_EXTENSION));

    if ($ext != 'csv') {
      $error = "Only CSV files can be read for now. In Excel, use File > Save As > CSV.";
    } else {
      $handle = fopen($_FILES['schedule_file']['tmp_name'], 'r');
      $header = fgetcsv($handle);

      $columns = [];
      if ($header) {
        foreach ($header as $i => $h) {
          $columns[strtolower(trim($h, " \t\n\r\0\x0B\xEF\xBB\xBF"))] = $i;
        }
      }

      $needed = ['subject', 'day', 'start time', 'end time', 'room'];
      $missing = [];
      foreach ($needed as $n) {
        if (!isset($columns[$n])) {
          $missing[] = $n;
        }
      }

      if (count($missing) > 0) {
        $error = "Missing column(s): " . implode(', ', $missing) . ".";
      } else {
        while (($line = fgetcsv($handle)) !== false) {
          if (count($line) == 1 && trim($line[0]) == "") {
            continue;
          }
          $rows[] = [
            'subject' => trim($line[$columns['subject']] ?? ''),
            'day' => trim($line[$columns['day']] ?? ''),
            'start' => trim($line[$columns['start time']] ?? ''),
            'end' => trim($line[$columns['end time']] ?? ''),
            'room' => trim($line[$columns['room']] ?? ''),
          ];
        }

        if (count($rows) == 0) {
          $error = "The file has no schedule rows.";
        } else {
          // TODO: save $rows for $section / $semester in the database
          $notice = "Read " . count($rows) . " class(es) for " . $section . ", " . $semester . ".";
        }
      }
      fclose($handle);
    }
  }
}

$title = "Add / Edit Schedule";
include "shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'schedule'); ?>

      <main class="flex-grow-1 d-flex flex-column px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="calendar-plus" width="26" height="26"></i>
        </div>
        <div class="me-auto">
          <h1 class="page-title fw-bold text-brand mb-0">Add / Edit Schedule</h1>
          <div class="text-muted-brand">Only the class president can add or edit the section schedule</div>
        </div>
        <a href="#" class="btn btn-withdraw fw-semibold px-4 d-inline-flex align-items-center">Edit a class</a>
      </div>

      <?php if ($error != "") { ?>
        <div class="alert alert-danger d-flex align-items-center gap-2 py-2 mb-3" role="alert">
          <i data-lucide="triangle-alert" width="20" height="20"></i>
          <div><?php echo htmlspecialchars($error) ?></div>
        </div>
      <?php } ?>

      <?php if ($notice != "") { ?>
        <div class="alert alert-success d-flex align-items-center gap-2 py-2 mb-3" role="alert">
          <i data-lucide="circle-check-big" width="20" height="20"></i>
          <div><?php echo htmlspecialchars($notice) ?></div>
        </div>
      <?php } ?>

      <form method="post" enctype="multipart/form-data" class="reservation-card bg-white p-4 flex-grow-1 d-flex flex-column">
        <div class="row g-3 mb-3">
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold">Section</label>
            <div class="position-relative">
              <i data-lucide="users" width="20" height="20"
                class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
              <input type="text" name="section" class="form-control field-input"
                value="<?php echo htmlspecialchars($section) ?>" placeholder="e.g. BSIT 3-1" required>
            </div>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold">Semester</label>
            <div class="position-relative">
              <i data-lucide="calendar" width="20" height="20"
                class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
              <input type="text" name="semester" class="form-control field-input"
                value="<?php echo htmlspecialchars($semester) ?>" placeholder="e.g. 1st Semester" required>
            </div>
          </div>
        </div>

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
        </label>

        
      </form>

      <?php if (count($rows) > 0) { ?>
        <div class="bg-white border rounded-4 p-4 mt-4">
          <div class="fw-bold mb-3">Preview - <?php echo htmlspecialchars($section) ?></div>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead>
                <tr>
                  <th>Subject</th>
                  <th>Day</th>
                  <th>Start time</th>
                  <th>End time</th>
                  <th>Room</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($rows as $r) { ?>
                  <tr>
                    <td><?php echo htmlspecialchars($r['subject']) ?></td>
                    <td><?php echo htmlspecialchars($r['day']) ?></td>
                    <td><?php echo htmlspecialchars($r['start']) ?></td>
                    <td><?php echo htmlspecialchars($r['end']) ?></td>
                    <td><?php echo htmlspecialchars($r['room']) ?></td>
                  </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php } ?>
    </main>
  </div>

  <?php include "shared/layout/scripts.php"; ?>
  <script>
    var zone = document.getElementById("drop-zone");
    var input = document.getElementById("schedule-file");
    var label = document.getElementById("file-name");

    input.addEventListener("change", function () {
      label.textContent = input.files.length ? input.files[0].name : "";
    });

    ["dragenter", "dragover"].forEach(function (name) {
      zone.addEventListener(name, function (e) {
        e.preventDefault();
        zone.classList.add("drag-over");
      });
    });

    ["dragleave", "drop"].forEach(function (name) {
      zone.addEventListener(name, function (e) {
        e.preventDefault();
        zone.classList.remove("drag-over");
      });
    });

    zone.addEventListener("drop", function (e) {
      if (e.dataTransfer.files.length) {
        input.files = e.dataTransfer.files;
        label.textContent = input.files[0].name;
      }
    });
  </script>
</body>

</html>