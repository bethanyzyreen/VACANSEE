<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";


$me = executeQuery("SELECT section_id FROM users WHERE user_id = ?", [$_SESSION['user_id']])->fetch();

executeQuery("CALL expire_cancellation_reports(?::timestamp)", [date('Y-m-d H:i:s')]);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['report_index'], $_POST['decision'])  && in_array($_POST['decision'], ['confirmed', 'rejected'], true)
) {
  $result = executeQuery(
    "CALL decide_cancellation_report(?::int, ?, ?, ?::timestamp, NULL)",
    [(int) $_POST['report_index'], $_SESSION['user_id'], $_POST['decision'], date('Y-m-d H:i:s')]
  )->fetchColumn();
  if ($result) {
    $_SESSION['cancellation_reports_notice'] = $result;
  }
  header('Location: cancellation_reports.php');
  exit;
}

$reports = [];
$stmt = executeQuery("SELECT cr.report_id, c.code, cr.class_date, s.start_time, s.end_time, sec.name AS section, cr.reason
  FROM cancellation_reports cr
  JOIN class_schedules s USING (schedule_id)
  JOIN classrooms c ON c.classroom_id = s.classroom_id
  JOIN sections sec ON sec.section_id = s.section_id
  WHERE cr.status = 'pending' AND s.section_id = ? AND (cr.class_date + s.start_time) > ?::timestamp
  ORDER BY cr.class_date, s.start_time", [$me['section_id'], date('Y-m-d H:i:s')]);
foreach ($stmt as $r) {
  $reports[] = [
    'id' => $r['report_id'],
    'field' => 'report_index',
    'no' => 'rejected',
    'no_label' => 'Reject',
    'type' => 'Cancellation report',
    'room' => str_replace('-', ' ', $r['code']),
    'date' => date('M j', strtotime($r['class_date'])),
    'time' => slot_label($r['start_time'], $r['end_time']),
    'section' => $r['section'],
    'reason' => $r['reason'],
  ];
}

$notice = $_SESSION['cancellation_reports_notice'] ?? '';
unset($_SESSION['cancellation_reports_notice']);
$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$title = 'Cancellation Reports';
include __DIR__ . "/../shared/layout/head.php";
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
          <div class="text-muted-brand">Confirm or reject reports before the class starts, otherwise they expire</div>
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
        <?php if ($reports) { ?>
          <div class="cancellation-report-heading d-none d-xl-grid" aria-hidden="true">
            <div>Room</div>
            <div>Date</div>
            <div>Time</div>
            <div>Section and reason</div>
            <div>Actions</div>
          </div>
        <?php } ?>

        <?php if ($reports) { ?>
          <?php foreach ($reports as $report) { ?>
            <article class="cancellation-report-row">
              <div class="report-room"><span class="d-xl-none report-label">Room</span><strong class="d-inline-flex align-items-center gap-2"><i data-lucide="door-open" width="18" height="18"></i><?php echo $escape($report['room']) ?></strong></div>
              <div><span class="d-xl-none report-label">Date</span><?php echo $escape($report['date']) ?></div>
              <div><span class="d-xl-none report-label">Time</span><?php echo $escape($report['time']) ?></div>
              <div><span class="d-xl-none report-label">Section and reason</span><strong><?php echo $escape($report['type']) ?></strong> · <?php echo $escape($report['section']) ?> · <?php echo $escape($report['reason']) ?></div>
              <div class="report-actions">
                <span class="d-xl-none report-label">Actions</span>
                <div class="d-flex gap-2">
                  <?php
                  $summary = $report['room'] . ' · ' . $report['section'];
                  $when = date('l, M j', strtotime($report['date'])) . ', ' . $report['time'];
                  ?>
                  <?php if ($report['field'] == 'report_index') { ?>
                    <div class="flex-fill">
                      <button type="button" data-bs-toggle="modal" data-bs-target="#confirm-decision"
                        data-id="<?php echo (int) $report['id'] ?>"
                        data-decision="confirmed"
                        data-summary="<?php echo $escape($summary) ?>"
                        data-when="<?php echo $escape($when) ?>"
                        class="btn btn-brand text-white fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2 report-action-button"><i data-lucide="check" width="18" height="18"></i>Confirm</button>
                    </div>
                  <?php } ?>
                  <div class="flex-fill">
                    <button type="button" data-bs-toggle="modal" data-bs-target="#confirm-decision"
                      data-id="<?php echo (int) $report['id'] ?>"
                      data-decision="<?php echo $report['no'] ?>"
                      data-summary="<?php echo $escape($summary) ?>"
                      data-when="<?php echo $escape($when) ?>"
                      class="btn btn-outline-brand fw-semibold w-100 d-inline-flex align-items-center justify-content-center gap-2 report-action-button"><i data-lucide="x" width="18" height="18"></i><?php echo $report['no_label'] ?></button>
                  </div>
                </div>
              </div>
            </article>
          <?php } ?>
        <?php } else { ?>
          <div class="report-empty text-center">
            <div class="report-empty-icon rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center">
              <i data-lucide="calendar-check" width="30" height="30"></i>
            </div>
            <div class="fw-semibold mb-1">No pending reports</div>
            <div class="small text-muted-brand">Reports that need your confirmation will show up here.</div>
          </div>
        <?php } ?>
      </div>
    </main>
  </div>

  <div class="modal fade" id="confirm-decision" tabindex="-1" aria-labelledby="confirm-decision-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" action="class_president/cancellation_reports.php" data-native-navigation class="modal-content border-0 rounded-4 p-4 text-center">
        <input type="hidden" name="report_index" id="decision-id">
        <input type="hidden" name="decision" id="decision-value">
        <div class="bg-brand-soft text-brand rounded-circle d-flex align-items-center justify-content-center icon-lg mx-auto mb-3">
          <i data-lucide="calendar-x" width="26" height="26" id="decision-icon-confirm"></i>
          <i data-lucide="x" width="26" height="26" id="decision-icon-reject" class="d-none"></i>
        </div>
        <h2 class="fs-4 fw-bold text-brand mb-2" id="confirm-decision-title"></h2>
        <div class="fw-semibold" id="decision-summary"></div>
        <div class="text-muted-brand mb-3" id="decision-when"></div>
        <p class="small mb-4" id="decision-note"></p>
        <div class="row g-2">
          <div class="col-6"><button type="button" class="btn btn-outline-brand fw-semibold w-100" data-bs-dismiss="modal" id="decision-back"></button></div>
          <div class="col-6"><button type="submit" class="btn btn-brand text-white fw-semibold w-100" id="decision-submit"></button></div>
        </div>
      </form>
    </div>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
  <?php if ($notice !== '') { ?>
    <script>
      bootstrap.Toast.getOrCreateInstance(document.getElementById('cancellation-report-toast'), {
        delay: 5000
      }).show();
    </script>
  <?php } ?>
  <script>
    var decisionText = {
      confirmed: {
        title: "Confirm this class as cancelled?",
        note: "The class will be marked as cancelled and your section will be notified.",
        back: "Go back",
        submit: "Yes, confirm it"
      },
      rejected: {
        title: "Reject this cancellation report?",
        note: "The class stays on the schedule and the report is closed.",
        back: "Go back",
        submit: "Yes, reject it"
      }
    };
    document.getElementById("confirm-decision").addEventListener("show.bs.modal", function(event) {
      var button = event.relatedTarget;
      var text = decisionText[button.dataset.decision];
      document.getElementById("decision-id").value = button.dataset.id;
      document.getElementById("decision-value").value = button.dataset.decision;
      document.getElementById("decision-summary").textContent = button.dataset.summary;
      document.getElementById("decision-when").textContent = button.dataset.when;
      document.getElementById("confirm-decision-title").textContent = text.title;
      document.getElementById("decision-note").textContent = text.note;
      document.getElementById("decision-back").textContent = text.back;
      document.getElementById("decision-submit").textContent = text.submit;
      var isConfirm = button.dataset.decision === "confirmed";
      document.getElementById("decision-icon-confirm").classList.toggle("d-none", !isConfirm);
      document.getElementById("decision-icon-reject").classList.toggle("d-none", isConfirm);
    });
  </script>
</body>

</html>