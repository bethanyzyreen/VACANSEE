<?php
include __DIR__ . "/../shared/data/rooms.php";
include __DIR__ . "/../shared/auth/user.php";
include __DIR__ . "/../shared/layout/sidebar.php";

$room_code = trim($_POST['room'] ?? ($_GET['room'] ?? 'NB 101'));
if ($room_code == '') {
  $room_code = 'NB 101';
}

$building = 'new';
foreach ($rooms as $r) {
  if (strcasecmp($r['code'], $room_code) == 0) {
    $room_code = $r['code'];
    $building = $r['building'];
    break;
  }
}

$date_value = trim($_POST['date'] ?? ($_GET['date'] ?? date('M j, Y')));
$start_time = trim($_POST['start_time'] ?? ($_GET['start_time'] ?? '9:00 AM'));
$end_time = trim($_POST['end_time'] ?? ($_GET['end_time'] ?? '10:30 AM'));

$section = $account['section'] ?? '';
$subject = trim($_POST['subject'] ?? '');
$purpose = trim($_POST['purpose'] ?? '');

$error = "";
$success = "";

if (($_SERVER['REQUEST_METHOD'] ?? '') == 'POST') {
  $start_ts = strtotime($start_time);
  $end_ts = strtotime($end_time);

  if ($room_code == '' || $date_value == '' || $start_time == '' || $end_time == '' || $section == '' || $subject == '' || $purpose == '') {
    $error = "Please fill in all reservation fields.";
  } elseif ($start_ts === false || $end_ts === false || $end_ts <= $start_ts) {
    $error = "End time must be later than start time.";
  } elseif (strtotime($date_value) === false || date('Y-m-d', strtotime($date_value)) < date('Y-m-d')) {
    $error = "Please choose a valid date that is not in the past.";
  } else {
    $day = date('Y-m-d', strtotime($date_value));
    $room_row = executeQuery("SELECT classroom_id FROM classrooms WHERE code = ?", [str_replace(' ', '-', $room_code)])->fetch();
    $me = executeQuery("SELECT section_id FROM users WHERE user_id = ?", [$_SESSION['user_id']])->fetch();

    if (!$room_row || !$me) {
      $error = "Room or account not found.";
    } elseif (executeQuery("SELECT room_status(?, ?::date, ?::time, ?::time)", [$room_row['classroom_id'], $day, date('H:i', $start_ts), date('H:i', $end_ts)])->fetchColumn() != 'available') {
      $error = "This room is no longer available at that time.";
    } else {
      try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO reservations (user_id, section_id, classroom_id, reservation_date, start_time, end_time, subject, purpose, status)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved')")
          ->execute([$_SESSION['user_id'], $me['section_id'], $room_row['classroom_id'], $day, date('H:i', $start_ts), date('H:i', $end_ts), $subject, $purpose]);

        $when = "$room_code on " . date('M j', strtotime($day)) . ", $start_time – $end_time";
        // 1) the representative who booked
        $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")
          ->execute([$_SESSION['user_id'], mb_substr("Your reservation for $when was approved automatically.", 0, 255)]);
        // 2) the section's president and every admin
        $pdo->prepare("INSERT INTO notifications (user_id, message)
          SELECT user_id, ? FROM users
          WHERE user_id <> ? AND (role = 'admin' OR (section_id = ? AND role = 'class_president'))")
          ->execute([mb_substr("$section reserved $when ($subject).", 0, 255), $_SESSION['user_id'], $me['section_id']]);
        $pdo->commit();

        header("Location: reservation_confirmed.php?" . http_build_query([
          'room' => $room_code,
          'date' => $date_value,
          'start_time' => $start_time,
          'end_time' => $end_time,
        ]));
        exit;
      } catch (PDOException $e) {
        $pdo->rollBack();
        $error = "Someone just reserved this room at that time. Please pick another slot.";
      }
    }
  }
}

$title = "Reservation Form";
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, $building, $user); ?>

    <main class="flex-grow-1 d-flex flex-column justify-content-center px-4 px-lg-5 py-4">
      <a href="rooms/room_details.php?room=<?php echo urlencode($room_code) ?>"
        class="d-inline-flex align-items-center gap-2 text-decoration-none fw-semibold small mb-2">
        <i data-lucide="arrow-left" width="16" height="16"></i>Back to Room <?php echo htmlspecialchars($room_code) ?>
      </a>

      <div class="d-flex align-items-center gap-3 mb-3">
        <div class="bg-brand-solid text-white rounded-4 d-flex align-items-center justify-content-center icon-lg flex-shrink-0">
          <i data-lucide="calendar-plus" width="26" height="26"></i>
        </div>
        <div>
          <h1 class="page-title fw-bold text-brand mb-0">Reservation Form</h1>
          <div class="text-muted-brand">The system checks conflicts and approves automatically</div>
        </div>
      </div>

      <form method="post">
        <div class="reservation-card bg-white p-4 px-md-5">
          <?php if ($error != "") { ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 py-2 mb-3" role="alert">
              <i data-lucide="triangle-alert" width="20" height="20"></i>
              <div><?php echo htmlspecialchars($error) ?></div>
            </div>
          <?php } ?>

          <?php if ($success != "") { ?>
            <div class="alert alert-success d-flex align-items-center gap-2 py-2 mb-3" role="alert">
              <i data-lucide="circle-check" width="20" height="20"></i>
              <div><?php echo htmlspecialchars($success) ?></div>
            </div>
          <?php } ?>

          <h2 class="fs-5 fw-bold text-brand mb-3">Schedule</h2>

          <div class="row g-3">
            <div class="col-md-6">
              <label for="room-input" class="form-label fw-semibold mb-1">Room</label>
              <div class="position-relative">
                <i data-lucide="building-2" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <input type="text" id="room-input" name="room" class="form-control field-input"
                  value="<?php echo htmlspecialchars($room_code) ?>" required>
              </div>
            </div>

            <div class="col-md-6">
              <label for="date-input" class="form-label fw-semibold mb-1">Date</label>
              <div class="position-relative">
                <i data-lucide="calendar" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <input type="text" id="date-input" name="date" class="form-control field-input"
                  value="<?php echo htmlspecialchars($date_value) ?>" required>
              </div>
            </div>

            <div class="col-md-6">
              <label for="start-time-input" class="form-label fw-semibold mb-1">Start time</label>
              <div class="position-relative">
                <i data-lucide="clock" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <input type="text" id="start-time-input" name="start_time" class="form-control field-input"
                  value="<?php echo htmlspecialchars($start_time) ?>" required>
              </div>
            </div>

            <div class="col-md-6">
              <label for="end-time-input" class="form-label fw-semibold mb-1">End time</label>
              <div class="position-relative">
                <i data-lucide="clock" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <input type="text" id="end-time-input" name="end_time" class="form-control field-input"
                  value="<?php echo htmlspecialchars($end_time) ?>" required>
              </div>
            </div>
          </div>

          <div class="status-available d-flex align-items-center gap-2 mt-2 pt-1 small fw-semibold" id="conflict-status">
            <i data-lucide="circle-check" width="18" height="18" class="text-status"></i>
            <span class="text-status">No schedule conflict found</span>
          </div>

          <h2 class="fs-5 fw-bold text-brand mt-4 mb-3">Class details</h2>

          <div class="row g-3">
            <div class="col-md-6">
              <label for="section-input" class="form-label fw-semibold mb-1">Section</label>
              <div class="position-relative">
                <i data-lucide="users" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <input type="text" id="section-input" name="section" class="form-control field-input"
                  value="<?php echo htmlspecialchars($section) ?>" readonly required>
              </div>
            </div>

            <div class="col-md-6">
              <label for="subject-input" class="form-label fw-semibold mb-1">Subject</label>
              <div class="position-relative">
                <i data-lucide="book-open" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <input type="text" id="subject-input" name="subject" class="form-control field-input"
                  placeholder="Subject name" value="<?php echo htmlspecialchars($subject) ?>" required>
              </div>
            </div>

            <div class="col-12">
              <label for="purpose-input" class="form-label fw-semibold mb-1">Purpose</label>
              <textarea id="purpose-input" name="purpose" class="form-control" rows="3"
                placeholder="Why do you need the room?" required><?php echo htmlspecialchars($purpose) ?></textarea>
            </div>
          </div>

          <hr class="my-3">

          <div class="d-flex justify-content-end gap-3">
            <a href="rooms/room_details.php?room=<?php echo urlencode($room_code) ?>"
              class="btn btn-outline-brand fw-semibold px-4 d-inline-flex align-items-center justify-content-center gap-2">
              <i data-lucide="x" width="18" height="18"></i>Cancel
            </a>
            <button type="submit"
              class="btn btn-brand text-white fw-semibold px-4 d-inline-flex align-items-center justify-content-center gap-2">
              <i data-lucide="send" width="18" height="18"></i>Submit request
            </button>
          </div>
        </div>
      </form>
    </main>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
  <script>
    function toIsoDate(text) {
      var d = new Date(text);
      if (isNaN(d.getTime())) {
        return "";
      }
      var m = String(d.getMonth() + 1).padStart(2, "0");
      var day = String(d.getDate()).padStart(2, "0");
      return d.getFullYear() + "-" + m + "-" + day;
    }

    function toDisplayDate(iso) {
      if (!iso) {
        return "";
      }
      var parts = iso.split("-");
      if (parts.length !== 3) {
        return iso;
      }
      var d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
      return d.toLocaleDateString("en-US", {
        month: "short",
        day: "numeric",
        year: "numeric"
      });
    }

    function to24Hour(text) {
      var match = text.trim().match(/^(\d{1,2}):(\d{2})\s*(AM|PM)?$/i);
      if (!match) {
        return "";
      }
      var h = parseInt(match[1], 10);
      var m = match[2];
      var period = match[3] ? match[3].toUpperCase() : "";
      if (period === "PM" && h < 12) {
        h += 12;
      } else if (period === "AM" && h === 12) {
        h = 0;
      }
      return String(h).padStart(2, "0") + ":" + m;
    }

    function to12Hour(time24) {
      if (!time24) {
        return "";
      }
      var parts = time24.split(":");
      if (parts.length !== 2) {
        return time24;
      }
      var h = parseInt(parts[0], 10);
      var m = parts[1];
      var period = h >= 12 ? "PM" : "AM";
      h = h % 12 || 12;
      return h + ":" + m + " " + period;
    }

    var dateInput = document.getElementById("date-input");
    dateInput.addEventListener("focus", function() {
      var iso = toIsoDate(this.value);
      this.type = "date";
      if (iso) {
        this.value = iso;
      }
    });
    dateInput.addEventListener("blur", function() {
      var display = toDisplayDate(this.value);
      this.type = "text";
      if (display) {
        this.value = display;
      }
    });

    function setupTimeField(input) {
      input.addEventListener("focus", function() {
        var t24 = to24Hour(this.value);
        this.type = "time";
        if (t24) {
          this.value = t24;
        }
      });
      input.addEventListener("blur", function() {
        var t12 = to12Hour(this.value);
        this.type = "text";
        if (t12) {
          this.value = t12;
        }
        updateTimeMessage();
      });
      input.addEventListener("change", updateTimeMessage);
    }

    var startInput = document.getElementById("start-time-input");
    var endInput = document.getElementById("end-time-input");
    var conflictStatus = document.getElementById("conflict-status");

    function updateTimeMessage() {
      var start24 = startInput.type === "time" ? startInput.value : to24Hour(startInput.value);
      var end24 = endInput.type === "time" ? endInput.value : to24Hour(endInput.value);
      if (start24 && end24 && end24 <= start24) {
        conflictStatus.className = "d-flex align-items-center gap-2 mt-3 small fw-semibold text-danger";
        conflictStatus.innerHTML = '<i data-lucide="triangle-alert" width="18" height="18"></i><span>End time must be later than start time</span>';
      } else {
        conflictStatus.className = "status-available d-flex align-items-center gap-2 mt-3 small fw-semibold";
        conflictStatus.innerHTML = '<i data-lucide="circle-check" width="18" height="18" class="text-status"></i><span class="text-status">No schedule conflict found</span>';
      }
      lucide.createIcons({
        attrs: {
          "stroke-width": 1.9
        }
      });
    }

    setupTimeField(startInput);
    setupTimeField(endInput);
  </script>
</body>

</html>