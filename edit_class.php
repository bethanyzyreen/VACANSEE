<?php
session_start();
include "shared/data/rooms.php";
include "shared/auth/user.php";
include "shared/layout/sidebar.php";

$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$classes = $_SESSION['class_schedule'] ?? [];
if (!$classes) {
  $classes = [
    ['subject' => '[Subject]', 'day' => 'Monday', 'start' => '7:30 AM', 'end' => '9:00 AM', 'room' => 'NB 101', 'section' => 'BSIT 3-1', 'instructor' => 'Maria Santos'],
    ['subject' => '[Subject]', 'day' => 'Wednesday', 'start' => '1:00 PM', 'end' => '2:30 PM', 'room' => 'NB 103', 'section' => 'BSIT 3-1', 'instructor' => 'Juan Dela Cruz'],
    ['subject' => '[Subject]', 'day' => 'Thursday', 'start' => '2:30 PM', 'end' => '4:00 PM', 'room' => 'NB 101', 'section' => 'BSIT 3-1', 'instructor' => 'Ana Reyes'],
  ];
}
$selected = max(0, min((int)($_GET['class'] ?? $_POST['class_index'] ?? 0), count($classes) - 1));
$saved = false; $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  $update = ['building' => trim($_POST['building'] ?? ''), 'room' => trim($_POST['room'] ?? ''), 'day' => trim($_POST['day'] ?? ''), 'start' => trim($_POST['start'] ?? ''), 'end' => trim($_POST['end'] ?? ''), 'section' => trim($_POST['section'] ?? ''), 'subject' => trim($_POST['subject'] ?? ''), 'instructor' => trim($_POST['instructor'] ?? '')];
  if (in_array('', $update, true)) $error = 'Complete every class detail before saving.';
  elseif (!($start = strtotime($update['start'])) || !($end = strtotime($update['end'])) || $end <= $start) $error = 'Enter a valid start and end time.';
  else {
    foreach ($classes as $index => $other) {
      if ($index === $selected || strcasecmp($other['room'] ?? '', $update['room']) !== 0 || strcasecmp($other['day'] ?? '', $update['day']) !== 0) continue;
      $otherStart = strtotime($other['start'] ?? ''); $otherEnd = strtotime($other['end'] ?? '');
      if ($otherStart && $otherEnd && $start < $otherEnd && $end > $otherStart) { $error = 'This room already has a class during that time.'; break; }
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
$slots = [
  ['start' => '7:30 AM', 'end' => '9:00 AM', 'label' => '7:30 – 9:00 AM'],
  ['start' => '9:00 AM', 'end' => '10:30 AM', 'label' => '9:00 – 10:30 AM'],
  ['start' => '10:30 AM', 'end' => '12:00 PM', 'label' => '10:30 AM – 12:00 PM'],
  ['start' => '1:00 PM', 'end' => '2:30 PM', 'label' => '1:00 – 2:30 PM'],
  ['start' => '2:30 PM', 'end' => '4:00 PM', 'label' => '2:30 – 4:00 PM'],
];
$title = 'Edit a Class';
include "shared/layout/head.php";
?>
<style>
.edit-main{box-sizing:border-box;display:flex;flex-direction:column;gap:18px;min-width:0;overflow:hidden;padding:32px!important}
.edit-back{display:inline-flex;align-items:center;gap:8px;font-size:17px;font-weight:600;text-decoration:none;color:var(--brand)}
.edit-title{margin:0;color:var(--brand);font-size:36px;line-height:1.3}.edit-subtitle{font-size:17px;color:#463436}
.edit-grid{flex:1;min-height:0;display:grid;grid-template-columns:minmax(0,1.8fr) minmax(0,1fr);gap:20px}
.edit-form-card,.schedule-card{min-width:0;background:#fff;border:1px solid #d9c3c5;border-radius:14px}
.edit-form-card{padding:24px 28px;display:flex;flex-direction:column;gap:24px;min-height:0}
.edit-group{display:flex;flex-direction:column;gap:12px}.edit-group h2,.schedule-card h2{margin:0;font-size:19px;color:var(--brand)}
.edit-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.edit-fields.three{grid-template-columns:repeat(3,minmax(0,1fr))}
.edit-fields label{display:flex;flex-direction:column;gap:6px;font-size:15px;font-weight:600;min-width:0}
.edit-fields input,.edit-fields select{height:48px;border:1px solid #8d7275;border-radius:10px;font-size:17px;font-weight:400;background:#fff;padding:0 14px}
.edit-fields select{padding-right:34px}.edit-actions{display:flex;justify-content:flex-end;gap:12px;margin-top:auto}
.input-wrap{position:relative;display:block}.input-wrap i{position:absolute;left:14px;top:14px;color:var(--brand);pointer-events:none}.input-wrap input,.input-wrap select{padding-left:44px}
.edit-actions a,.edit-actions button{min-height:48px;border-radius:10px;padding:10px 22px;font:600 16px Poppins,sans-serif;display:inline-flex;align-items:center;justify-content:center;text-decoration:none}
.edit-cancel{border:1px solid #8d7275;color:#241819;background:#fff}.edit-save{border:1px solid var(--brand);color:#fff;background:var(--brand-gradient)}
.schedule-card{padding:22px;display:flex;flex-direction:column;gap:12px;overflow:auto}
.schedule-card h2{font-size:19px}.schedule-card .muted{font-size:15px;color:#463436;margin-top:-8px}
.slot-row{display:grid;grid-template-columns:1.1fr .9fr 1.4fr;align-items:center;gap:10px;padding:13px 14px;border:1px solid #d9c3c5;border-radius:12px;font-size:15px;color:#463436}
.slot-row strong{font-size:15px;color:#241819}.slot-row.selected{border-color:var(--brand);background:#fbf1f2;color:var(--brand)}
.slot-row .available{justify-self:end;color:#14612f;font-size:14px}.slot-row .pending{justify-self:end;color:#8a6500;font-size:14px}
.conflict-note{margin-top:auto;border-radius:12px;background:#fbf1f2;padding:16px 20px;display:flex;flex-direction:column;gap:8px;font-size:15px;color:#463436}
.conflict-note strong{display:flex;align-items:center;gap:8px;color:var(--brand);font-size:16px}
@media(max-width:1050px){.edit-main{overflow:visible}.edit-grid{grid-template-columns:1fr}.schedule-card{min-height:400px}.edit-form-card{min-height:600px}}
@media(max-width:650px){.edit-title{font-size:30px}.edit-form-card{padding:20px 16px}.edit-fields,.edit-fields.three{grid-template-columns:1fr}.slot-row{grid-template-columns:1fr 1fr}.slot-row>*:last-child{justify-self:start}}
</style>
<body class="page-bg">
  <div class="d-flex flex-column flex-lg-row min-vh-100">
    <?php render_sidebar($buildings, $rooms, '', $user, '', 'schedule'); ?>
    <main class="flex-grow-1 px-4 px-lg-5 pt-2 pb-4 pt-lg-5 pb-lg-5 edit-main">
      <a href="add_schedule.php" class="edit-back"><i data-lucide="arrow-left" width="20" height="20"></i>Back to Add / Edit Schedule</a>
      <?php if ($saved) { ?><div class="alert alert-success py-2 mb-0" role="status">Class changes saved.</div><?php } ?>
      <?php if ($error !== '') { ?><div class="alert alert-danger py-2 mb-0" role="alert"><?php echo $escape($error) ?></div><?php } ?>
      <div><h1 class="edit-title">Edit a Class</h1><div class="edit-subtitle">Class president only · <?php echo $escape($current['section'] ?? 'BSIT 3-1') ?></div></div>
      <div class="edit-grid">
        <form method="post" class="edit-form-card">
          <input type="hidden" name="class_index" value="<?php echo $selected ?>">
          <section class="edit-group"><h2>Room</h2><div class="edit-fields">
            <label>Building<span class="input-wrap"><i data-lucide="building-2" width="20" height="20"></i><input name="building" value="<?php echo $escape($buildingName) ?>" required></span></label>
            <label>Room<span class="input-wrap"><i data-lucide="door-open" width="20" height="20"></i><select name="room" required><?php foreach ($rooms as $room) { ?><option value="<?php echo $escape($room['code']) ?>" <?php echo ($current['room'] ?? '') === $room['code'] ? 'selected' : '' ?>><?php echo $escape($room['code']) ?></option><?php } ?></select></span></label>
          </div></section>
          <section class="edit-group"><h2>Day and time</h2><div class="edit-fields three">
            <label>Day<span class="input-wrap"><i data-lucide="calendar-days" width="20" height="20"></i><select name="day" required><?php foreach ($days as $day) { ?><option <?php echo ($current['day'] ?? '') === $day ? 'selected' : '' ?>><?php echo $escape($day) ?></option><?php } ?></select></span></label>
            <label>Start time<span class="input-wrap"><i data-lucide="clock-3" width="20" height="20"></i><input name="start" value="<?php echo $escape($current['start'] ?? '') ?>" required></span></label>
            <label>End time<span class="input-wrap"><i data-lucide="clock-3" width="20" height="20"></i><input name="end" value="<?php echo $escape($current['end'] ?? '') ?>" required></span></label>
          </div></section>
          <section class="edit-group"><h2>Class</h2><div class="edit-fields">
            <label>Section<span class="input-wrap"><i data-lucide="users" width="20" height="20"></i><input name="section" value="<?php echo $escape($current['section'] ?? 'BSIT 3-1') ?>" required></span></label>
            <label>Subject<span class="input-wrap"><i data-lucide="book-open" width="20" height="20"></i><input name="subject" value="<?php echo $escape($current['subject'] ?? '') ?>" required></span></label>
            <label>Instructor<span class="input-wrap"><i data-lucide="user-round" width="20" height="20"></i><input name="instructor" value="<?php echo $escape($current['instructor'] ?? '') ?>" required></span></label>
          </div></section>
          <div class="edit-actions"><a href="add_schedule.php" class="edit-cancel">Cancel</a><button type="submit" class="edit-save">Save changes</button></div>
        </form>
        <aside class="schedule-card"><h2><?php echo $escape($current['section'] ?? 'BSIT 3-1') ?> schedule</h2><div class="muted"><?php echo $escape($current['day'] ?? 'Monday') ?></div>
          <?php foreach ($slots as $slot) { $isCurrent = strcasecmp($slot['start'], $current['start'] ?? '') === 0 && strcasecmp($slot['end'], $current['end'] ?? '') === 0; $slotClass = ''; $slotIndex = null; foreach ($classes as $i => $class) { if (strcasecmp($class['day'] ?? '', $current['day'] ?? '') === 0 && strcasecmp($class['start'] ?? '', $slot['start']) === 0) { $slotClass = $class['subject'] ?? '[Subject]'; $slotIndex = $i; } } ?>
            <div class="slot-row <?php echo $isCurrent ? 'selected' : '' ?>"><strong><?php echo $escape($slot['label']) ?></strong><span><?php if ($isCurrent) { echo $escape($current['subject'] ?? '[Subject]'); } elseif ($slotIndex !== null) { ?><a href="edit_class.php?class=<?php echo $slotIndex ?>"><?php echo $escape($slotClass) ?></a><?php } ?></span><?php if ($isCurrent || $slotIndex !== null) { ?><span></span><?php } elseif ($slot['start'] === '9:00 AM') { ?><span class="available">Available</span><?php } elseif ($slot['start'] === '10:30 AM') { ?><span class="pending">Pending</span><?php } ?></div>
          <?php } ?>
          <div class="conflict-note"><strong><i data-lucide="triangle-alert" width="20" height="20"></i>Conflict check</strong><span><?php echo $error !== '' ? $escape($error) : 'Sample warning: ' . $escape($current['start'] ?? '7:30 AM') . ' already has a class in this room.' ?></span></div>
        </aside>
      </div>
    </main>
  </div>
  <?php include "shared/layout/scripts.php"; ?>
</body>
</html>
