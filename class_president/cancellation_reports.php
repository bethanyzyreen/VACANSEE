<?php
session_start();
include __dir__ . "/../shared/data/rooms.php";
include __dir__ . "/../shared/auth/user.php";
include __dir__ . "/../shared/layout/sidebar.php";

$sample_reports = [
  ['room' => 'NB 105', 'date' => 'Dec 7', 'time' => '1:00 – 2:30', 'section' => 'BSIT 3-1', 'reason' => 'Instructor absent'],
  ['room' => 'NB 102', 'date' => 'Dec 7', 'time' => '2:30 – 4:00', 'section' => 'BSIT 3-1', 'reason' => 'Class moved online'],
  ['room' => 'NB 106', 'date' => 'Dec 8', 'time' => '7:30 – 9:00', 'section' => 'BSIT 3-1', 'reason' => 'Holiday'],
  ['room' => 'NB 101', 'date' => 'Dec 8', 'time' => '4:00 – 5:30', 'section' => 'BSIT 3-1', 'reason' => 'Instructor absent'],
  ['room' => 'NB 103', 'date' => 'Dec 9', 'time' => '10:30 – 12:00', 'section' => 'BSIT 3-1', 'reason' => 'Class suspended'],
  ['room' => 'NB 104', 'date' => 'Dec 9', 'time' => '1:00 – 2:30', 'section' => 'BSIT 3-1', 'reason' => 'Instructor absent'],
  ['room' => 'NB 105', 'date' => 'Dec 10', 'time' => '9:00 – 10:30', 'section' => 'BSIT 3-1', 'reason' => 'Seminar'],
  ['room' => 'NB 102', 'date' => 'Dec 10', 'time' => '4:00 – 5:30', 'section' => 'BSIT 3-1', 'reason' => 'Class moved online'],
];

if (!isset($_SESSION['cancellation_reports'])) {
  $_SESSION['cancellation_reports'] = $sample_reports;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['report_index'], $_POST['decision'])) {
  $index = filter_var($_POST['report_index'], FILTER_VALIDATE_INT);
  $decision = $_POST['decision'];
  if ($index !== false && isset($_SESSION['cancellation_reports'][$index]) && in_array($decision, ['confirmed', 'rejected'], true)) {
    $report = $_SESSION['cancellation_reports'][$index];
    unset($_SESSION['cancellation_reports'][$index]);
    $_SESSION['cancellation_reports'] = array_values($_SESSION['cancellation_reports']);
    $_SESSION['cancellation_reports_notice'] = sprintf(
      'Report for %s on %s was %s.',
      $report['room'],
      $report['date'],
      $decision
    );
  }
  header('Location: cancellation_reports.php');
  exit;
}

$reports = $_SESSION['cancellation_reports'];
$notice = $_SESSION['cancellation_reports_notice'] ?? '';
unset($_SESSION['cancellation_reports_notice']);
$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$title = 'Cancellation Reports';
include __dir__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'cancel-reports'); ?>

    <main class="flex-grow-1 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5 d-flex flex-column gap-3">
      <div class="d-flex align-items-center gap-3 mb-1">
        <div class="bg-brand text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="calendar-x" width="26" height="26"></i>
        </div>
        <div>
          <h1 class="page-title fw-bold text-brand mb-0">Cancellation Reports</h1>
          <div class="text-muted-brand">Confirm or reject reports from your section's class representatives</div>
        </div>
      </div>

      <?php if ($notice !== '') { ?>
        <div class="toast-container position-fixed bottom-0 end-0 p-3">
          <div id="cancellation-report-toast" class="toast text-bg-success border-0" role="status" aria-live="polite" aria-atomic="true">
            <div class="d-flex">
              <div class="toast-body d-flex align-items-center gap-2">
                <i data-lucide="circle-check-big" width="20" height="20"></i>
                <?php echo $escape($notice) ?>
              </div>
              <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
          </div>
        </div>
      <?php } ?>

      <div class="cancellation-report-list">
        <div class="cancellation-report-heading d-none d-xl-grid" aria-hidden="true">
          <div>Room</div><div>Date</div><div>Time</div><div>Section and reason</div><div>Actions</div>
        </div>

        <?php if ($reports) { ?>
          <?php foreach ($reports as $index => $report) { ?>
            <article class="cancellation-report-row">
              <div class="report-room"><span class="d-xl-none report-label">Room</span><strong class="d-inline-flex align-items-center gap-2"><i data-lucide="door-open" width="18" height="18"></i><?php echo $escape($report['room']) ?></strong></div>
              <div><span class="d-xl-none report-label">Date</span><?php echo $escape($report['date']) ?></div>
              <div><span class="d-xl-none report-label">Time</span><?php echo $escape($report['time']) ?></div>
              <div><span class="d-xl-none report-label">Section and reason</span><?php echo $escape($report['section']) ?> · <?php echo $escape($report['reason']) ?></div>
              <div class="report-actions">
                <span class="d-xl-none report-label">Actions</span>
                <div class="d-flex gap-2">
                  <form method="post" class="m-0 flex-fill">
                    <input type="hidden" name="report_index" value="<?php echo (int) $index ?>">
                    <input type="hidden" name="decision" value="confirmed">
                    <button type="submit" class="btn btn-brand text-white fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2 report-action-button"><i data-lucide="check" width="18" height="18"></i>Confirm</button>
                  </form>
                  <form method="post" class="m-0 flex-fill">
                    <input type="hidden" name="report_index" value="<?php echo (int) $index ?>">
                    <input type="hidden" name="decision" value="rejected">
                    <button type="submit" class="btn btn-outline-brand fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2 report-action-button"><i data-lucide="x" width="18" height="18"></i>Reject</button>
                  </form>
                </div>
              </div>
            </article>
          <?php } ?>
        <?php } else { ?>
          <div class="bg-white border rounded-4 p-4 text-center text-muted-brand">There are no cancellation reports waiting for confirmation.</div>
        <?php } ?>
      </div>
    </main>
  </div>

  <?php include __dir__ . "/../shared/layout/scripts.php"; ?>
  <?php if ($notice !== '') { ?>
    <script>
      bootstrap.Toast.getOrCreateInstance(document.getElementById('cancellation-report-toast'), {
        delay: 5000
      }).show();
    </script>
  <?php } ?>
</body>
</html>
