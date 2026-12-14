<?php
function render_sidebar(array $buildings, array $rooms, string $building, array $user, string $query = '', string $active = '')
{
  $current_page = PAGE_PATH;
  $rooms_list_page = $current_page === 'rooms.php';
  $selected_building = $rooms_list_page && isset($_GET['building']) && isset($buildings[$_GET['building']])
    ? $_GET['building']
    : null;
  $building_context_active = $current_page === 'class_rep/reservation_form.php'
    && isset($buildings[$building]);
  $rooms_active = ($rooms_list_page && $selected_building === null) || $current_page === 'rooms/room_details.php';
?>
  <div class="d-lg-none sticky-top page-bg px-3 py-2">
    <button type="button" class="btn btn-brand text-white px-0" style="width: 48px" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Toggle navigation menu">
      <i data-lucide="menu" width="24" height="24"></i>
    </button>
  </div>
  <aside id="sidebar" class="sidebar offcanvas-lg offcanvas-start sticky-lg-top flex-shrink-0 d-flex flex-column text-white px-4 py-3" tabindex="-1">
    <button type="button" class="d-flex d-lg-none align-items-center justify-content-center border-0 bg-transparent text-white p-0 position-absolute top-0 end-0 m-3" style="width: 32px; height: 32px" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close menu">
      <i data-lucide="x" width="22" height="22"></i>
    </button>
    <div class="d-flex align-items-center gap-2 fw-bold fs-4 p-2 mb-3">
      <img src="assets/img/logo%20without%20bg.svg" alt="Vacansee logo" width="30" height="30">Vacansee
    </div>

    <div class="d-flex align-items-center gap-2 bg-white bg-opacity-10 rounded-3 p-2 mb-4">
      <div class="rounded-circle bg-brand-soft text-brand d-flex align-items-center justify-content-center flex-shrink-0 icon-sm">
        <i data-lucide="user" width="22" height="22"></i>
      </div>
      <div class="flex-grow-1">
        <div class="fw-semibold"><?php echo htmlspecialchars($user['name']) ?></div>
        <div class="small opacity-75 text-nowrap" style="font-size: 0.75rem"><?php echo htmlspecialchars($user['label']) ?></div>
      </div>
      <i data-lucide="chevron-down" width="18" height="18"></i>
    </div>

    <nav class="d-flex flex-column gap-2">
      <?php if ($user['role'] == 'admin') { ?>
        <a href="admin/admin_dashboard.php" class="d-flex align-items-center gap-3 text-white text-decoration-none fw-semibold rounded-3 px-3 py-2 <?php if ($active == 'dashboard') {
                                                                                                                                                      echo 'bg-white bg-opacity-10';
                                                                                                                                                    } ?>">
          <i data-lucide="layout-dashboard" width="22" height="22"></i>Dashboard
        </a>
        <a href="admin/reservation_activity.php" class="d-flex align-items-center gap-3 text-white text-decoration-none fw-semibold rounded-3 px-3 py-2 <?php if ($active == 'reservation-activity') {
                                                                                                                                                          echo 'bg-white bg-opacity-10';
                                                                                                                                                        } ?>">
          <i data-lucide="activity" width="22" height="22"></i>Reservation Activity
        </a>
        <a href="admin/rooms_schedules.php" class="d-flex align-items-center gap-3 text-white text-decoration-none fw-semibold rounded-3 px-3 py-2 <?php if ($active == 'room-schedules') {
                                                                                                                                                      echo 'bg-white bg-opacity-10';
                                                                                                                                                    } ?>">
          <i data-lucide="calendar-days" width="22" height="22"></i>Rooms &amp; Schedules
        </a>
        <a href="admin/records.php" class="d-flex align-items-center gap-3 text-white text-decoration-none fw-semibold rounded-3 px-3 py-2 <?php if ($active == 'records') {
                                                                                                                                              echo 'bg-white bg-opacity-10';
                                                                                                                                            } ?>">
          <i data-lucide="history" width="22" height="22"></i>Records
        </a>
        <a href="rooms.php" class="d-flex align-items-center gap-3 text-white text-decoration-none rounded-3 px-3 py-2 <?php if ($rooms_active) {
                                                                                                                          echo 'bg-white bg-opacity-10';
                                                                                                                        } ?>">
          <i data-lucide="building-2" width="22" height="22"></i>
          <span><span class="d-block fw-semibold">Rooms</span><span class="small opacity-75">View only</span></span>
        </a>
      <?php } ?>
      <?php foreach ($buildings as $key => $b) {
        $count = 0;
        foreach ($rooms as $r) {
          if ($r['building'] == $key) {
            $count++;
          }
        }
      ?>
        <a href="rooms.php?building=<?php echo $key ?><?php if ($query != '') {
                                                        echo '&' . $query;
                                                      } ?>"
          class="d-flex align-items-center gap-3 text-white text-decoration-none rounded-3 px-3 py-2 <?php if ($selected_building === $key || ($building_context_active && $key === $building)) {
                                                                                                        echo 'bg-white bg-opacity-10';
                                                                                                      } ?>">
          <i data-lucide="<?php echo $b['icon'] ?>" width="22" height="22"></i>
          <div>
            <div class="fw-semibold"><?php echo htmlspecialchars($b['name']) ?></div>
            <div class="small opacity-75"><?php echo $count ?> Rooms</div>
          </div>
        </a>
      <?php } ?>

      <?php if ($user['role'] == 'class_president') { ?>
        <a href="class_president/add_schedule.php" class="d-flex align-items-center gap-3 text-white text-decoration-none fw-semibold rounded-3 px-3 py-2 <?php if ($active == 'schedule') {
                                                                                                                                                            echo 'bg-white bg-opacity-10';
                                                                                                                                                          } ?>">
          <i data-lucide="calendar-plus" width="22" height="22"></i>Add / Edit Schedule
        </a>
        <a href="class_president/cancellation_reports.php" class="d-flex align-items-center gap-3 text-white text-decoration-none rounded-3 px-3 py-2 <?php if ($active == 'cancel-reports') {
                                                                                                                                                        echo 'bg-white bg-opacity-10';
                                                                                                                                                      } ?>">
          <i data-lucide="calendar-x" width="22" height="22"></i>
          <span><span class="d-block fw-semibold">Cancellation Reports</span><span class="small opacity-75">To confirm</span></span>
        </a>
      <?php } ?>
      <?php if ($user['role'] == 'class_rep') { ?>
        <a href="class_rep/schedule.php" class="d-flex align-items-center gap-3 text-white text-decoration-none fw-semibold rounded-3 px-3 py-2 <?php if ($active == 'rep-schedule') {
                                                                                                                                                  echo 'bg-white bg-opacity-10';
                                                                                                                                                } ?>">
          <i data-lucide="calendar-days" width="22" height="22"></i>Class Schedule
        </a>
        <a href="class_rep/my_requests.php" class="d-flex align-items-center gap-3 text-white text-decoration-none fw-semibold rounded-3 px-3 py-2 <?php if ($active == 'requests') {
                                                                                                                                                      echo 'bg-white bg-opacity-10';
                                                                                                                                                    } ?>">
          <i data-lucide="clipboard-list" width="22" height="22"></i>My Requests
        </a>
      <?php } ?>
      <?php if ($user['role'] != 'guest') { ?>
        <a href="account/notifications.php" class="d-flex align-items-center gap-3 text-white text-decoration-none fw-semibold rounded-3 px-3 py-2 <?php if ($active == 'notifications') {
                                                                                                                                                      echo 'bg-white bg-opacity-10';
                                                                                                                                                    } ?>">
          <i data-lucide="bell" width="22" height="22"></i>Notifications
        </a>
      <?php } ?>
    </nav>

    <img src="assets/img/WITHOUT%20BGgg.svg" alt="" class="sidebar-art flex-shrink-0 mx-auto mt-auto mb-3" onerror="this.style.visibility='hidden'">

    <a href="<?php echo $user['role'] == 'guest' ? 'account/login.php' : 'account/logout.php' ?>" class="btn btn-outline-light d-flex align-items-center justify-content-center gap-2 py-2">
      <i data-lucide="log-out" width="18" height="18"></i><?php echo $user['role'] == 'guest' ? 'Log in' : 'Log out' ?>
    </a>
  </aside>
<?php
}
