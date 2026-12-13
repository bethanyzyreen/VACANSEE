<?php
include __dir__ . "/../shared/data/rooms.php";
include __dir__ . "/../shared/auth/user.php";
include __dir__ . "/../shared/layout/sidebar.php";

$records = [
  ['room' => 'NB 101', 'date' => 'Dec 6', 'time' => '9:00 – 10:30', 'section' => 'BSIT 3-1', 'status' => 'Approved', 'icon' => 'circle-check-big', 'class' => 'status-available'],
  ['room' => 'NB 102', 'date' => 'Dec 5', 'time' => '9:00 – 10:30', 'section' => 'BSIT 3-1', 'status' => 'Approved', 'icon' => 'circle-check-big', 'class' => 'status-available'],
  ['room' => 'NB 103', 'date' => 'Dec 4', 'time' => '9:00 – 10:30', 'section' => 'BSIT 3-1', 'status' => 'Rejected', 'icon' => 'circle-x', 'class' => 'status-rejected'],
  ['room' => 'NB 104', 'date' => 'Dec 3', 'time' => '9:00 – 10:30', 'section' => 'BSIT 3-1', 'status' => 'Approved', 'icon' => 'circle-check-big', 'class' => 'status-available'],
  ['room' => 'NB 105', 'date' => 'Dec 2', 'time' => '9:00 – 10:30', 'section' => 'BSIT 3-1', 'status' => 'Approved', 'icon' => 'circle-check-big', 'class' => 'status-available'],
  ['room' => 'NB 106', 'date' => 'Dec 1', 'time' => '9:00 – 10:30', 'section' => 'BSIT 3-1', 'status' => 'Rejected', 'icon' => 'circle-x', 'class' => 'status-rejected'],
  ['room' => 'NB 101', 'date' => 'Dec 6', 'time' => '9:00 – 10:30', 'section' => 'BSIT 3-1', 'status' => 'Approved', 'icon' => 'circle-check-big', 'class' => 'status-available'],
  ['room' => 'NB 102', 'date' => 'Dec 5', 'time' => '9:00 – 10:30', 'section' => 'BSIT 3-1', 'status' => 'Approved', 'icon' => 'circle-check-big', 'class' => 'status-available'],
];

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$title = 'Reservation Records';
include __dir__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'records'); ?>

    <main class="flex-grow-1 d-flex flex-column gap-3 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <div class="d-flex flex-wrap align-items-center gap-3">
        <div class="bg-brand text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="history" width="26" height="26"></i>
        </div>
        <div class="me-auto">
          <h1 class="page-title fw-bold text-brand mb-0">Reservation Records</h1>
          <div class="text-muted-brand">All past requests</div>
        </div>
        <div class="records-search position-relative">
          <i data-lucide="search" width="20" height="20" class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
          <input type="search" id="record-search" class="form-control field-input" placeholder="Search room or section" aria-label="Search records">
        </div>
      </div>

      <section class="records-list" aria-label="Reservation records">
        <div class="records-heading d-none d-xl-grid" aria-hidden="true">
          <div>Room</div><div>Date</div><div>Time</div><div>Section</div><div>Status</div>
        </div>
        <?php foreach ($records as $record) {
          $search_text = strtolower($record['room'] . ' ' . $record['section']);
        ?>
          <article class="records-row" data-search="<?php echo $escape($search_text) ?>">
            <div class="records-room"><span class="d-xl-none records-label">Room</span><strong><i data-lucide="door-open" width="18" height="18"></i><?php echo $escape($record['room']) ?></strong></div>
            <div><span class="d-xl-none records-label">Date</span><?php echo $escape($record['date']) ?></div>
            <div><span class="d-xl-none records-label">Time</span><?php echo $escape($record['time']) ?></div>
            <div><span class="d-xl-none records-label">Section</span><?php echo $escape($record['section']) ?></div>
            <div><span class="d-xl-none records-label">Status</span><span class="status-pill <?php echo $record['class'] ?> badge rounded-pill fw-semibold px-3 py-2 d-inline-flex align-items-center gap-2"><i data-lucide="<?php echo $record['icon'] ?>" width="16" height="16"></i><?php echo $escape($record['status']) ?></span></div>
          </article>
        <?php } ?>
        <div id="records-empty" class="bg-white border rounded-4 p-4 text-center text-muted-brand d-none">No records match your search.</div>
      </section>
    </main>
  </div>

  <?php include __dir__ . "/../shared/layout/scripts.php"; ?>
  <script>
    const recordSearch = document.getElementById('record-search');
    const recordRows = Array.from(document.querySelectorAll('.records-row'));
    const recordsEmpty = document.getElementById('records-empty');
    recordSearch.addEventListener('input', () => {
      const query = recordSearch.value.toLowerCase().trim();
      let visibleCount = 0;
      document.querySelector('.records-list').classList.toggle('is-filtered', query !== '');
      recordRows.forEach((row) => {
        const visible = row.dataset.search.includes(query);
        row.classList.toggle('d-none', !visible);
        if (visible) visibleCount++;
      });
      recordsEmpty.classList.toggle('d-none', visibleCount !== 0);
    });
  </script>
</body>
</html>
