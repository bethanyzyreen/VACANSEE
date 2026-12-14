<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";
include __DIR__ . "/../shared/rooms/room_card.php";
include __DIR__ . "/../shared/core/helpers.php";

$building = "new";
if (isset($_GET['building']) && isset($buildings[$_GET['building']])) {
  $building = $_GET['building'];
}

$floors = $buildings[$building]['floors'];
$floor = $floors[0];
if (isset($_GET['floor']) && in_array((int) $_GET['floor'], $floors)) {
  $floor = (int) $_GET['floor'];
}

$at = date("H:i");
$date = date("Y-m-d");
$rooms = load_rooms($pdo, $date, $at);

$reserve = null;
$start = strtotime("$date $at");
if ($user['role'] == 'class_rep' && $start >= time() - 60) {
  $reserve = [
    'date' => date('M j, Y', $start),
    'start_time' => date('g:i A', $start),
    'end_time' => date('g:i A', $start + 3600),
  ];
}

$title = "Rooms";
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, $building, $user, '', 'rooms'); ?>

    <main class="flex-grow-1 d-flex flex-column px-4 px-lg-5 pt-2 pb-5 pt-lg-5">
      <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg">
          <i data-lucide="<?php echo $buildings[$building]['icon'] ?>" width="26" height="26"></i>
        </div>
        <div class="me-auto" style="flex: 1 1 10rem; min-width: 0">
          <h1 class="page-title fw-bold text-brand mb-0"><?php echo htmlspecialchars($buildings[$building]['name']) ?></h1>
          <div class="text-muted-brand"><?php echo $ordinals[$floor] ?> Floor - Click a room to see its schedule</div>
        </div>
        <div class="position-relative">
          <i data-lucide="search" width="18" height="18"
            class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
          <input type="search" id="search" class="form-control field-input" placeholder="Search room, e.g. NB 101">
        </div>
      </div>
      <div class="d-flex justify-content-center flex-wrap gap-3 mb-3">
        <?php foreach ($floors as $n) { ?>
          <a href="rooms.php?<?php echo build_query(['building' => $building, 'floor' => $n]) ?>"
            class="btn floor-btn fw-semibold px-4 py-2 <?php echo $n == $floor ? 'bg-brand-solid text-white' : 'bg-brand-soft text-brand' ?>"><?php echo $ordinals[$n] ?> Floor</a>
        <?php } ?>
      </div>

      <hr class="section-divider mb-3">

      <div class="room-grid row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"> <?php foreach ($rooms as $room) {
                                                                                render_room_card($room, $room['building'] == $building && $room['floor'] == $floor);
                                                                              } ?>
      </div>
      <div id="no-rooms" class="d-none text-center text-muted-brand py-5">No rooms found.</div>
    </main>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
  <script>
    var search = document.getElementById("search");

    function applySearch() {
      var q = search.value.toLowerCase().replace(/[\s-]/g, "");
      var items = document.querySelectorAll(".room-item");
      var found = 0;
      for (var i = 0; i < items.length; i++) {
        var show = q == "" ? items[i].dataset.here == "1" : items[i].dataset.name.toLowerCase().replace(/[\s-]/g, "").indexOf(q) > -1;
        items[i].style.display = show ? "" : "none";
        if (show) found++;
      }
      document.getElementById("no-rooms").classList.toggle("d-none", found > 0);
    }

    search.addEventListener("input", applySearch);
    applySearch();
  </script>
</body>

</html>