<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";
include __DIR__ . "/../shared/core/helpers.php";
include __DIR__ . "/../shared/ui/select_field.php";

$building_filter = $_GET['building'] ?? '';
$building_filter = is_string($building_filter) && isset($buildings[$building_filter]) ? $building_filter : 'all';
$day_filter = $_GET['day'] ?? '';
$day_filter = is_string($day_filter) && in_array($day_filter, $days, true) ? $day_filter : 'all';

$floor_of = [];
foreach ($rooms as $r) {
  $floor_of[$r['code']] = $r['floor'];
}

// classes grouped per room, already ordered by room, day and time
$by_room = [];
$total = 0;
foreach (executeQuery("SELECT * FROM fn_all_schedules()") as $r) {
  $key = building_key($r['code']);
  $day = $days[$r['day_of_week'] - 1];
  if (($building_filter != 'all' && $key != $building_filter) || ($day_filter != 'all' && $day != $day_filter)) {
    continue;
  }
  $code = str_replace('-', ' ', $r['code']);
  $by_room[$code]['building'] = $key;
  $by_room[$code]['classes'][] = [
    'day' => $day,
    'time' => slot_label($r['start_time'], $r['end_time']),
    'subject' => $r['subject'],
    'section' => $r['section'],
    'instructor' => $r['instructor'] ?: '—',
  ];
  $total++;
}

$building_tabs = ['all' => 'All buildings'];
foreach ($buildings as $key => $b) {
  $building_tabs[$key] = $b['name'];
}
$day_options = ['all' => 'All days'] + array_combine($days, $days);

$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$title = 'Rooms & Schedules';
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'room-schedules'); ?>

    <main class="flex-grow-1 d-flex flex-column gap-3 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5">
      <div class="d-flex align-items-center gap-3">
        <div class="bg-brand text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="calendar-days" width="26" height="26"></i>
        </div>
        <div>
          <h1 class="page-title fw-bold text-brand mb-0">Rooms &amp; Schedules</h1>
          <div class="text-muted-brand">View only · schedules are added and edited by class presidents</div>
        </div>
      </div>

      <div class="d-flex flex-wrap align-items-center gap-3">
        <div class="d-flex flex-wrap gap-2 me-auto">
          <?php foreach ($building_tabs as $key => $label) { ?>
            <a href="admin/rooms_schedules.php?<?php echo $escape(build_query(['building' => $key, 'day' => $day_filter])) ?>"
              class="btn floor-btn fw-semibold px-3 py-2 <?php echo $key == $building_filter ? 'bg-brand-solid text-white' : 'bg-brand-soft text-brand' ?>"><?php echo $escape($label) ?></a>
          <?php } ?>
        </div>
        <form method="get" action="admin/rooms_schedules.php" class="m-0">
          <input type="hidden" name="building" value="<?php echo $escape($building_filter) ?>">
          <?php render_select_field('calendar', 'day', $day_options, $day_filter); ?>
        </form>
      </div>

      <div class="text-muted-brand small">
        <?php echo $total ?> class<?php echo $total == 1 ? '' : 'es' ?> in <?php echo count($by_room) ?> room<?php echo count($by_room) == 1 ? '' : 's' ?>
      </div>

      <?php if (!$by_room) { ?>
        <div class="bg-white border rounded-4 p-4 text-center text-muted-brand">No classes match these filters.</div>
      <?php } ?>

      <div class="row row-cols-1 row-cols-xxl-2 g-3">
        <?php foreach ($by_room as $code => $room) {
          $count = count($room['classes']);
        ?>
          <section class="col" aria-label="Schedule of <?php echo $escape($code) ?>">
            <div class="bg-white border rounded-4 h-100 overflow-hidden">
              <div class="d-flex align-items-center gap-3 px-3 py-3 border-bottom">
                <div class="bg-brand-soft text-brand rounded-3 d-flex align-items-center justify-content-center icon-sm flex-shrink-0">
                  <i data-lucide="door-open" width="20" height="20"></i>
                </div>
                <div class="me-auto">
                  <h2 class="fs-5 fw-bold text-brand mb-0"><?php echo $escape($code) ?></h2>
                  <div class="small text-muted-brand">
                    <?php echo $escape($buildings[$room['building']]['name'] ?? '') ?>
                    <?php if (isset($floor_of[$code])) { echo '· ' . $ordinals[$floor_of[$code]] . ' Floor'; } ?>
                  </div>
                </div>
                <span class="badge rounded-pill bg-brand-soft text-brand fw-semibold px-3 py-2"><?php echo $count ?> class<?php echo $count == 1 ? '' : 'es' ?></span>
              </div>
              <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                  <thead>
                    <tr class="small text-muted-brand">
                      <th scope="col" class="ps-3">Day</th>
                      <th scope="col">Time</th>
                      <th scope="col">Subject and section</th>
                      <th scope="col" class="pe-3">Instructor</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($room['classes'] as $c) { ?>
                      <tr>
                        <td class="ps-3 text-nowrap"><?php echo $escape($c['day']) ?></td>
                        <td class="text-nowrap"><?php echo $escape($c['time']) ?></td>
                        <td><span class="fw-semibold"><?php echo $escape($c['subject']) ?></span><br><span class="small text-muted-brand"><?php echo $escape($c['section']) ?></span></td>
                        <td class="pe-3"><?php echo $escape($c['instructor']) ?></td>
                      </tr>
                    <?php } ?>
                  </tbody>
                </table>
              </div>
            </div>
          </section>
        <?php } ?>
      </div>
    </main>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>

</html>
