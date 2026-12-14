<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";
include __DIR__ . "/../shared/data/admin.php";

$view = in_array($_GET['view'] ?? '', ['search', 'reports'], true) ? $_GET['view'] : 'records';
$date_input = static function (string $name, string $default): string {
  $v = $_GET[$name] ?? '';
  $d = is_string($v) ? DateTime::createFromFormat('!Y-m-d', $v) : false;
  return $d && $d->format('Y-m-d') === $v ? $v : $default;
};
$from = $date_input('from', date('Y-m-d', strtotime('-30 days')));
$to = $date_input('to', date('Y-m-d', strtotime($view === 'search' ? '+30 days' : 'today')));
$error = $view !== 'records' && $from > $to ? 'The start date is after the end date.' : '';

$q = is_string($_GET['q'] ?? '') ? trim($_GET['q'] ?? '') : '';
$status = in_array($_GET['status'] ?? '', ['pending', 'approved', 'rejected', 'cancelled'], true) ? $_GET['status'] : '';
$section_id = (int) ($_GET['section'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = 25;

$records = $results = $sections = $summary = $usage = [];
$total = 0;
if ($view === 'records') {
  $records = load_activity($pdo, true, 200);
} elseif ($view === 'search') {
  $sections = executeQuery("SELECT * FROM fn_sections()")->fetchAll();
  if (!$error) {
    $results = executeQuery(
      "SELECT * FROM fn_search_reservations(?, ?, ?, ?, ?, ?, ?)",
      [$q ?: null, $status ?: null, $section_id ?: null, $from, $to, $per_page, ($page - 1) * $per_page]
    )->fetchAll();
    $total = (int) ($results[0]['total_count'] ?? 0);
  }
} elseif (!$error) {
  $summary = executeQuery("SELECT * FROM fn_reservation_summary(?, ?)", [$from, $to])->fetchAll();
  $usage = executeQuery("SELECT * FROM fn_room_utilization(?, ?)", [$from, $to])->fetchAll();
}
$status_styles = [
  'approved' => ['circle-check-big', 'status-available'],
  'pending' => ['hourglass', 'status-pending'],
  'rejected' => ['circle-x', 'status-rejected'],
  'cancelled' => ['calendar-x', 'status-cancelled'],
];
$page_link = static fn($n) => 'admin/records.php?' . http_build_query(
  ['view' => 'search', 'q' => $q, 'status' => $status, 'section' => $section_id, 'from' => $from, 'to' => $to, 'page' => $n]);

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$title = 'Reservation Records';
include __DIR__ . "/../shared/layout/head.php";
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
          <div class="text-muted-brand">Past requests, reservation search and reports</div>
        </div>
        <?php if ($view === 'records') { ?>
        <div class="records-search position-relative">
          <i data-lucide="search" width="20" height="20" class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
          <input type="search" id="record-search" class="form-control field-input" placeholder="Search room or section" aria-label="Search records">
        </div>
        <?php } ?>
      </div>

      <nav class="d-flex flex-wrap gap-2" aria-label="Records views">
        <?php foreach (['records' => 'Past requests', 'search' => 'Search reservations', 'reports' => 'Reports'] as $key => $label) { ?>
          <a href="admin/records.php?view=<?php echo $key ?>" class="btn <?php echo $view === $key ? 'btn-brand text-white' : 'btn-outline-brand' ?> fw-semibold d-inline-flex align-items-center px-3"<?php echo $view === $key ? ' aria-current="page"' : '' ?>><?php echo $label ?></a>
        <?php } ?>
      </nav>

      <?php if ($view !== 'records') { ?>
        <form method="get" action="admin/records.php" class="row g-2 align-items-end">
          <input type="hidden" name="view" value="<?php echo $view ?>">
          <?php if ($view === 'search') { ?>
            <label class="col-12 col-md-3 small fw-semibold">Room, section or subject
              <input type="search" name="q" class="form-control mt-1" value="<?php echo $escape($q) ?>">
            </label>
            <label class="col-6 col-md-2 small fw-semibold">Status
              <select name="status" class="form-select mt-1">
                <option value="">All</option>
                <?php foreach (array_keys($status_styles) as $s) { ?><option value="<?php echo $s ?>" <?php echo $status === $s ? 'selected' : '' ?>><?php echo ucfirst($s) ?></option><?php } ?>
              </select>
            </label>
            <label class="col-6 col-md-2 small fw-semibold">Section
              <select name="section" class="form-select mt-1">
                <option value="0">All</option>
                <?php foreach ($sections as $s) { ?><option value="<?php echo (int) $s['section_id'] ?>" <?php echo $section_id === (int) $s['section_id'] ? 'selected' : '' ?>><?php echo $escape($s['name']) ?></option><?php } ?>
              </select>
            </label>
          <?php } ?>
          <label class="col-6 col-md-2 small fw-semibold">From
            <input type="date" name="from" class="form-control mt-1" value="<?php echo $from ?>" required>
          </label>
          <label class="col-6 col-md-2 small fw-semibold">To
            <input type="date" name="to" class="form-control mt-1" value="<?php echo $to ?>" required>
          </label>
          <div class="col-12 col-md-auto"><button type="submit" class="btn btn-brand text-white fw-semibold px-4 w-100"><?php echo $view === 'search' ? 'Search' : 'Show report' ?></button></div>
        </form>
        <?php if ($error) { ?><div class="alert alert-warning mb-0" role="alert"><?php echo $error ?></div><?php } ?>
      <?php } ?>

      <?php if ($view === 'search' && !$error) { ?>
        <section class="records-list is-filtered" aria-label="Search results">
          <div class="text-muted-brand small"><?php echo $total ? number_format($total) . ' reservations found, page ' . $page . ' of ' . number_format(ceil($total / $per_page)) : 'No reservations match. Try a wider date range.' ?></div>
          <?php foreach ($results as $r) { [$icon, $class] = $status_styles[$r['status']]; ?>
            <article class="records-row">
              <div class="records-room"><span class="d-xl-none records-label">Room</span><strong><i data-lucide="door-open" width="18" height="18"></i><?php echo $escape(str_replace('-', ' ', $r['code'])) ?></strong></div>
              <div><span class="d-xl-none records-label">Date</span><?php echo date('M j, Y', strtotime($r['reservation_date'])) ?></div>
              <div><span class="d-xl-none records-label">Time</span><?php echo slot_label($r['start_time'], $r['end_time']) ?></div>
              <div><span class="d-xl-none records-label">Section and subject</span><?php echo $escape($r['section'] . ' · ' . $r['subject']) ?></div>
              <div><span class="d-xl-none records-label">Status</span><span class="status-pill <?php echo $class ?> badge rounded-pill fw-semibold px-3 py-2 d-inline-flex align-items-center gap-2"><i data-lucide="<?php echo $icon ?>" width="16" height="16"></i><?php echo ucfirst($r['status']) ?></span></div>
            </article>
          <?php } ?>
          <div class="d-flex gap-2">
            <?php if ($page > 1) { ?><a class="btn btn-outline-brand d-inline-flex align-items-center" href="<?php echo $escape($page_link($page - 1)) ?>">Previous</a><?php } ?>
            <?php if ($page * $per_page < $total) { ?><a class="btn btn-outline-brand d-inline-flex align-items-center" href="<?php echo $escape($page_link($page + 1)) ?>">Next</a><?php } ?>
          </div>
        </section>
      <?php } ?>

      <?php if ($view === 'reports' && !$error) {
        $reports = [
          'Reservations per section' => [['Section', 'Total', 'Approved', 'Pending', 'Rejected', 'Cancelled', 'Hours'], $summary],
          'Room utilization' => [['Room', 'Building', 'Bookings', 'Booked hours', 'Used (%)'], $usage],
        ];
        foreach ($reports as $heading => [$columns, $rows]) { ?>
          <section class="bg-white border rounded-4 p-3">
            <h2 class="h5 fw-bold text-brand"><?php echo $heading ?></h2>
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead><tr><?php foreach ($columns as $c) { ?><th scope="col"><?php echo $c ?></th><?php } ?></tr></thead>
                <tbody>
                  <?php foreach ($rows as $row) { ?><tr><?php foreach ($row as $value) { ?><td><?php echo $escape($value) ?></td><?php } ?></tr><?php } ?>
                  <?php if (!$rows) { ?><tr><td colspan="<?php echo count($columns) ?>" class="text-muted-brand">No reservations in these dates.</td></tr><?php } ?>
                </tbody>
              </table>
            </div>
          </section>
      <?php } } ?>

      <?php if ($view === 'records') { ?>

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
      <?php } ?>
    </main>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
  <?php if ($view === 'records') { ?>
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
  <?php } ?>
</body>
</html>
