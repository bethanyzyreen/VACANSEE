<?php
session_start();
include "shared/data/rooms.php";
include "shared/auth/user.php";
include "shared/layout/sidebar.php";

$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$classes = $_SESSION['class_schedule'] ?? [];
if (!$classes) {
  $classes = [
    ['subject' => '', 'day' => 'Monday', 'start' => '7:30 AM', 'end' => '9:00 AM', 'room' => 'NB 101', 'section' => '', 'instructor' => ''],
    ['subject' => '[Subject]', 'day' => 'Wednesday', 'start' => '1:00 PM', 'end' => '2:30 PM', 'room' => 'NB 103', 'section' => 'BSIT 3-1', 'instructor' => ''],
    ['subject' => '[Subject]', 'day' => 'Thursday', 'start' => '2:30 PM', 'end' => '4:00 PM', 'room' => 'NB 101', 'section' => 'BSIT 3-1', 'instructor' => ''],
  ];
}
$selected = max(0, min((int)($_GET['class'] ?? $_POST['class_index'] ?? 0), count($classes) - 1));
$saved = false;
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  $update = [
    'room' => trim($_POST['room'] ?? ''), 'day' => trim($_POST['day'] ?? ''),
    'start' => trim($_POST['start'] ?? ''), 'end' => trim($_POST['end'] ?? ''),
    'subject' => trim($_POST['subject'] ?? ''), 'section' => trim($_POST['section'] ?? ''),
    'instructor' => trim($_POST['instructor'] ?? ''),
  ];
  if (in_array('', $update, true)) {
    $error = 'Complete every class detail before saving.';
  } elseif (!($start = strtotime($update['start'])) || !($end = strtotime($update['end'])) || $end <= $start) {
    $error = 'Enter a valid start and end time.';
  } else {
    foreach ($classes as $index => $other) {
      if ($index === $selected || strcasecmp($other['room'] ?? '', $update['room']) !== 0 || strcasecmp($other['day'] ?? '', $update['day']) !== 0) continue;
      $otherStart = strtotime($other['start'] ?? '');
      $otherEnd = strtotime($other['end'] ?? '');
      if ($otherStart && $otherEnd && $start < $otherEnd && $end > $otherStart) {
        $error = 'This room already has a class during that time.';
        break;
      }
    }
  }
  if ($error === '') {
    foreach ($update as $key => $value) $classes[$selected][$key] = $value;
    $_SESSION['class_schedule'] = $classes;
    $saved = true;
  }
}

$current = $classes[$selected];
$roomMeta = array_values(array_filter($rooms, static fn($room) => $room['code'] === ($current['room'] ?? '')));
$buildingName = $roomMeta ? ($buildings[$roomMeta[0]['building']]['name'] ?? 'New Building') : 'New Building';
$daysForForm = $days;
$timeline = [
  ['label' => '7:30 – 9:00 AM', 'status' => '[Subject]', 'kind' => 'subject', 'start' => '7:30 AM'],
  ['label' => '9:00 – 10:30 AM', 'status' => 'Available', 'kind' => 'available', 'start' => '9:00 AM'],
  ['label' => '10:30 AM – 12:00 PM', 'status' => 'Pending', 'kind' => 'pending', 'start' => '10:30 AM'],
  ['label' => '1:00 – 2:30 PM', 'status' => '[Subject]', 'kind' => 'subject', 'start' => '1:00 PM'],
  ['label' => '2:30 – 4:00 PM', 'status' => '[Subject]', 'kind' => 'subject', 'start' => '2:30 PM'],
];
$title = 'Edit a Class';
include "shared/layout/head.php";
?>
<style>
.edit-main{flex:1;min-width:0;min-height:0;height:100vh;box-sizing:border-box;padding-bottom:0;display:flex;flex-direction:column;gap:20px;overflow:hidden}
.edit-main::after{content:"";display:block;width:100%;height:40px;flex:0 0 40px}
.edit-back{display:inline-flex;align-items:center;gap:9px;color:var(--brand);text-decoration:none;font-size:17px;font-weight:500}
.edit-heading{margin:0}.edit-heading h1{margin:0;color:var(--brand);font-size:1.75rem;line-height:1.3;font-weight:700}.edit-heading p{margin:2px 0 0;color:#28191a;font-size:15px}
.edit-alert{padding:9px 14px;border-radius:10px;margin:0;font-size:14px}
.edit-columns{flex:1;min-height:0;margin-bottom:0;padding-bottom:0;display:grid;grid-template-columns:minmax(0,1.8fr) minmax(340px,1fr);gap:20px}
.edit-form,.room-schedule{min-width:0;height:100%;box-sizing:border-box;border:1px solid #dec3c5;border-radius:14px;background:#fff}
.edit-form{padding:25px 28px 24px;display:flex;flex-direction:column;gap:24px}
.form-section{display:flex;flex-direction:column;gap:12px}.form-section h2{margin:0;color:var(--brand);font-size:19px;font-weight:700;line-height:1.4}
.field-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 16px}.field-grid .span-all{grid-column:1/-1}
.edit-field{display:flex;flex-direction:column;gap:6px;min-width:0;color:#171313;font-size:15px;font-weight:600}
.input-with-icon{position:relative;display:block}.input-with-icon>i,.input-with-icon>svg{position:absolute!important;left:14px!important;top:50%!important;transform:translateY(-50%)!important;width:20px;height:20px;color:var(--brand)!important;stroke:var(--brand)!important;pointer-events:none;z-index:2}
.input-with-icon>.select-arrow{left:auto!important;right:14px!important;color:#241819!important;stroke:#241819!important}
.edit-field input,.edit-field select{width:100%;height:48px;box-sizing:border-box;border:1px solid #967c7e;border-radius:10px;background:#fff;color:#201a1a;padding:0 14px 0 44px;font:400 17px Poppins,sans-serif;outline:none}
.edit-field select{appearance:none;-webkit-appearance:none;padding-right:44px}
.edit-field input::placeholder{color:#94898a;opacity:1}.edit-field input:focus,.edit-field select:focus{border-color:var(--brand);box-shadow:0 0 0 2px rgba(122,22,24,.12)}
.form-footer{margin-top:auto;padding-top:16px;border-top:1px solid #dec3c5;display:flex;justify-content:flex-end;gap:12px}
.form-footer a,.form-footer button{height:52px;box-sizing:border-box;padding:0 22px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;gap:8px;font:600 16px Poppins,sans-serif;text-decoration:none;cursor:pointer}
.cancel-edit{border:1px solid var(--brand);color:var(--brand);background:#fff}.save-edit{border:1px solid var(--brand);color:#fff;background:var(--brand-gradient)}
.room-schedule{padding:24px;display:flex;flex-direction:column;overflow:hidden}
.room-schedule h2{margin:0 0 10px;color:var(--brand);font-size:19px;font-weight:700}
.schedule-lines{display:flex;flex-direction:column}
.schedule-line{min-height:50px;box-sizing:border-box;display:grid;grid-template-columns:1fr auto;align-items:center;gap:12px;border-bottom:1px solid #dec3c5;color:#28191a;font-size:16px}
.schedule-line strong{color:#111;font-size:16px;font-weight:700;text-align:right}
.conflict-panel{margin-top:16px;padding:16px 20px 17px;border-radius:12px;background:#fbf1f2;color:#28191a;font-size:16px;line-height:1.55}
.conflict-panel b{display:flex;align-items:center;gap:8px;margin-bottom:8px;color:var(--brand);font-size:16px;line-height:1.35}
.conflict-panel p{margin:0}
@media(max-width:1100px){.edit-columns{grid-template-columns:minmax(0,1.5fr) minmax(300px,1fr)}.edit-form{padding:22px}}
@media(max-height:850px) and (min-width:851px){.edit-main{gap:16px}.edit-main::after{height:24px;flex-basis:24px}.edit-form{padding:18px 22px 16px;gap:12px}.form-section{gap:8px}.field-grid{gap:8px 14px}.edit-field{font-size:14px;gap:4px}.edit-field input,.edit-field select{height:44px;font-size:15px}.form-footer{padding-top:10px}.form-footer a,.form-footer button{height:44px;font-size:15px}.room-schedule{padding:18px}.schedule-line{min-height:44px;font-size:14px}.schedule-line strong{font-size:14px}.conflict-panel{margin-top:12px;padding:12px 16px;font-size:14px}.conflict-panel b{font-size:15px}}
@media(max-width:850px){.edit-main{height:auto;min-height:100vh;overflow:visible}.edit-columns{grid-template-columns:1fr;gap:24px;margin-bottom:0;padding-bottom:0}.edit-form,.room-schedule{height:auto}.edit-form{min-height:650px}.room-schedule{min-height:520px}}
@media(max-width:520px){.edit-heading h1{font-size:31px}.edit-form{padding:20px 16px;gap:20px}.field-grid{grid-template-columns:1fr}.field-grid .span-all{grid-column:auto}.form-footer a,.form-footer button{flex:1;padding:0 12px}.room-schedule{padding:20px}}
</style>
<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'schedule'); ?>
    <main class="edit-main flex-grow-1 px-4 px-lg-5 pt-2 pt-lg-5">
      <a href="add_schedule.php" class="edit-back"><i data-lucide="arrow-left" width="20" height="20"></i>Back to Add / Edit Schedule</a>
      <header class="edit-heading"><h1>Edit a Class</h1><p>Class president only · <?php echo $escape($current['section'] ?: 'BSIT 3-1') ?></p></header>
      <?php if ($saved) { ?><div class="alert alert-success edit-alert" role="status">Class changes saved.</div><?php } ?>
      <?php if ($error !== '') { ?><div class="alert alert-danger edit-alert" role="alert"><?php echo $escape($error) ?></div><?php } ?>

      <div class="edit-columns">
        <form method="post" class="edit-form">
          <input type="hidden" name="class_index" value="<?php echo $selected ?>">
          <section class="form-section">
            <h2>Room</h2>
            <div class="field-grid">
              <label class="edit-field">Building<span class="input-with-icon"><i data-lucide="building-2" width="20" height="20"></i><input type="text" value="<?php echo $escape($buildingName) ?>" readonly></span></label>
              <label class="edit-field">Room<span class="input-with-icon"><i data-lucide="door-open" width="20" height="20"></i><select name="room" id="room" required><?php foreach ($rooms as $room) { ?><option value="<?php echo $escape($room['code']) ?>" <?php echo ($current['room'] ?? '') === $room['code'] ? 'selected' : '' ?>><?php echo $escape($room['code']) ?></option><?php } ?></select><i class="select-arrow" data-lucide="chevron-down" width="18" height="18"></i></span></label>
            </div>
          </section>
          <section class="form-section">
            <h2>Day and time</h2>
            <div class="field-grid">
              <label class="edit-field span-all">Day<span class="input-with-icon"><i data-lucide="calendar-days" width="20" height="20"></i><select name="day" required><?php foreach ($daysForForm as $day) { ?><option <?php echo ($current['day'] ?? '') === $day ? 'selected' : '' ?>><?php echo $escape($day) ?></option><?php } ?></select><i class="select-arrow" data-lucide="chevron-down" width="18" height="18"></i></span></label>
              <label class="edit-field">Start time<span class="input-with-icon"><i data-lucide="clock-3" width="20" height="20"></i><input type="text" name="start" value="<?php echo $escape($current['start'] ?? '') ?>" required></span></label>
              <label class="edit-field">End time<span class="input-with-icon"><i data-lucide="clock-3" width="20" height="20"></i><input type="text" name="end" value="<?php echo $escape($current['end'] ?? '') ?>" required></span></label>
            </div>
          </section>
          <section class="form-section">
            <h2>Class</h2>
            <div class="field-grid">
              <label class="edit-field">Section<span class="input-with-icon"><i data-lucide="users" width="20" height="20"></i><input type="text" name="section" value="<?php echo $escape($current['section'] ?? '') ?>" placeholder="e.g. BSIT 3-1" required></span></label>
              <label class="edit-field">Subject<span class="input-with-icon"><i data-lucide="book-open" width="20" height="20"></i><input type="text" name="subject" value="<?php echo $escape($current['subject'] ?? '') ?>" placeholder="Subject name" required></span></label>
              <label class="edit-field span-all">Instructor<span class="input-with-icon"><i data-lucide="user-round" width="20" height="20"></i><input type="text" name="instructor" value="<?php echo $escape($current['instructor'] ?? '') ?>" placeholder="Instructor name" required></span></label>
            </div>
          </section>
          <div class="form-footer"><a href="add_schedule.php" class="cancel-edit"><i data-lucide="x" width="18" height="18"></i>Cancel</a><button type="submit" class="save-edit">Save changes</button></div>
        </form>

        <aside class="room-schedule">
          <h2><?php echo $escape($current['room'] ?? 'NB 101') ?> on <?php echo $escape($current['day'] ?? 'Monday') ?></h2>
          <div class="schedule-lines">
            <?php foreach ($timeline as $slot) { $slotText = $slot['status']; if ($slot['kind'] === 'subject' && strtotime($slot['start']) === strtotime($current['start'] ?? '')) $slotText = $current['subject'] !== '' ? $current['subject'] : '[Subject]'; ?>
              <div class="schedule-line"><span><?php echo $escape($slot['label']) ?></span><strong><?php echo $escape($slotText) ?></strong></div>
            <?php } ?>
          </div>
          <div class="conflict-panel"><b><i data-lucide="triangle-alert" width="20" height="20"></i>Conflict check</b><p><?php echo $error !== '' ? $escape($error) : 'Sample warning: 7:30 – 9:00 AM already has a class in this room.' ?></p></div>
        </aside>
      </div>
    </main>
  </div>
  <?php include "shared/layout/scripts.php"; ?>
</body>
</html>
