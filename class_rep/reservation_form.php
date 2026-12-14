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

$room_options = array_column($rooms, 'code');
if (($_SERVER['REQUEST_METHOD'] ?? '') != 'POST' && !isset($_GET['check']) && !in_array($room_code, $room_options, true)) {
  $room_code = 'NB 101';
}

// subjects from the section's class schedule; every scheduled subject if it has none yet
$subject_options = executeQuery("SELECT DISTINCT s.subject FROM class_schedules s JOIN sections sec ON sec.section_id = s.section_id
  WHERE s.is_active AND sec.name = ? ORDER BY s.subject", [$section])->fetchAll(PDO::FETCH_COLUMN);
if (!$subject_options) {
  $subject_options = executeQuery("SELECT DISTINCT subject FROM class_schedules WHERE is_active ORDER BY subject")->fetchAll(PDO::FETCH_COLUMN);
}

$error = "";

function slot_problem(string $room, string $date, string $start, string $end): string
{
  $d = strtotime($date);
  $s = strtotime($start);
  $e = strtotime($end);
  if ($d === false || date('Y-m-d', $d) < date('Y-m-d')) {
    return "Please choose a valid date that is not in the past.";
  }
  if ($s === false || $e === false || $e <= $s) {
    return "End time must be later than start time.";
  }
  $id = executeQuery("SELECT classroom_id FROM classrooms WHERE code = ?", [str_replace(' ', '-', strtoupper($room))])->fetchColumn();
  if (!$id) {
    return "Room not found.";
  }
  $status = executeQuery("SELECT room_status(?, ?::date, ?::time, ?::time)", [$id, date('Y-m-d', $d), date('H:i', $s), date('H:i', $e)])->fetchColumn();
  return in_array($status, ['available', 'cancelled']) ? "" : "This room is not available at that time.";
}

if (isset($_GET['check'])) {
  header('Content-Type: application/json');
  echo json_encode(['problem' => slot_problem($room_code, $date_value, $start_time, $end_time)]);
  exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') == 'POST') {
  $start_ts = strtotime($start_time);
  $end_ts = strtotime($end_time);

  if ($room_code == '' || $date_value == '' || $start_time == '' || $end_time == '' || $section == '' || $subject == '' || $purpose == '') {
    $error = "Please fill in all reservation fields.";
  } elseif (!in_array($room_code, $room_options, true)) {
    $error = "Please choose a room from the list.";
  } elseif (!in_array($subject, $subject_options, true)) {
    $error = "Please choose a subject from the list.";
  } elseif (preg_match_all('/./su', $purpose) > 255) {
    $error = "Purpose must be 255 characters or fewer.";
  } else {
    $error = slot_problem($room_code, $date_value, $start_time, $end_time);
  }

  if ($error == "") {
    $day = date('Y-m-d', strtotime($date_value));
    try {
      $pdo->prepare("CALL create_reservation(?, ?, ?::date, ?::time, ?::time, ?, ?)")
        ->execute([$_SESSION['user_id'], str_replace(' ', '-', $room_code), $day, date('H:i', $start_ts), date('H:i', $end_ts), $subject, $purpose]);

      header("Location: reservation_confirmed.php?" . http_build_query([
        'room' => $room_code,
        'date' => $date_value,
        'start_time' => $start_time,
        'end_time' => $end_time,
      ]));
      exit;
    } catch (PDOException $e) {
      $error = $e->getCode() == '23P01'
        ? "Someone just reserved this room at that time. Please pick another slot."
        : "Reservation failed: " . $e->getMessage();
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
      <a data-room-link href="rooms/room_details.php?<?php echo htmlspecialchars(http_build_query(['room' => $room_code, 'date' => date('Y-m-d', strtotime($date_value) ?: time())])) ?>"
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

          <h2 class="fs-5 fw-bold text-brand mb-3">Schedule</h2>

          <div class="row g-3">
            <div class="col-md-6">
              <label for="room-input" class="form-label fw-semibold mb-1">Room</label>
              <div class="position-relative">
                <i data-lucide="building-2" width="18" height="18"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <select id="room-input" name="room" class="form-select select-field" required>
                  <option value="" disabled <?php if (!in_array($room_code, $room_options, true)) echo 'selected'; ?>>Select a room</option>
                  <?php foreach ($room_options as $option) { ?>
                    <option value="<?php echo htmlspecialchars($option) ?>" <?php if ($option === $room_code) echo 'selected'; ?>><?php echo htmlspecialchars($option) ?></option>
                  <?php } ?>
                </select>
                <i data-lucide="chevron-down" width="18" height="18"
                  class="select-chevron position-absolute top-50 translate-middle-y me-3 end-0 pe-none"></i>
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

          <div id="conflict-status" class="mt-2 pt-1 small fw-semibold" role="status"></div>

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
                <select id="subject-input" name="subject" class="form-select select-field" required>
                  <option value="" disabled <?php if (!in_array($subject, $subject_options, true)) echo 'selected'; ?>>Select a subject</option>
                  <?php foreach ($subject_options as $option) { ?>
                    <option value="<?php echo htmlspecialchars($option) ?>" <?php if ($option === $subject) echo 'selected'; ?>><?php echo htmlspecialchars($option) ?></option>
                  <?php } ?>
                </select>
                <i data-lucide="chevron-down" width="18" height="18"
                  class="select-chevron position-absolute top-50 translate-middle-y me-3 end-0 pe-none"></i>
              </div>
            </div>

            <div class="col-12">
              <label for="purpose-input" class="form-label fw-semibold mb-1">Purpose</label>
              <textarea id="purpose-input" name="purpose" class="form-control" rows="3" maxlength="255"
                placeholder="Why do you need the room?" required><?php echo htmlspecialchars($purpose) ?></textarea>
            </div>
          </div>

          <hr class="my-3">

          <div class="d-flex justify-content-end gap-3">
            <a data-room-link href="rooms/room_details.php?<?php echo htmlspecialchars(http_build_query(['room' => $room_code, 'date' => date('Y-m-d', strtotime($date_value) ?: time())])) ?>"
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
      });
    }

    setupTimeField(document.getElementById("start-time-input"));
    setupTimeField(document.getElementById("end-time-input"));

    var conflictStatus = document.getElementById("conflict-status");
    var checkNumber = 0;

    function showStatus(text, style) {
      conflictStatus.textContent = text;
      conflictStatus.className = "mt-2 pt-1 small fw-semibold " + style;
    }

    function checkSlot() {
      var room = document.getElementById("room-input").value;
      var iso = toIsoDate(dateInput.value);
      document.querySelectorAll("[data-room-link]").forEach(function(link) {
        link.href = "rooms/room_details.php?" + new URLSearchParams({
          room: room,
          date: iso
        });
      });
      var number = ++checkNumber;
      var params = new URLSearchParams({
        check: 1,
        room: document.getElementById("room-input").value,
        date: dateInput.value,
        start_time: document.getElementById("start-time-input").value,
        end_time: document.getElementById("end-time-input").value
      });
      showStatus("Checking availability...", "text-muted");
      fetch(location.pathname + "?" + params)
        .then(function(response) {
          return response.json();
        })
        .then(function(data) {
          if (number !== checkNumber) return;
          showStatus(data.problem || "Room is available at this time", data.problem ? "text-danger" : "text-success");
        })
        .catch(function() {
          if (number === checkNumber) showStatus("Could not check now. It will be checked when you submit.", "text-muted");
        });
    }

    ["room-input", "date-input", "start-time-input", "end-time-input"].forEach(function(id) {
      document.getElementById(id).addEventListener("change", checkSlot);
    });
    checkSlot();
  </script>
</body>

</html>