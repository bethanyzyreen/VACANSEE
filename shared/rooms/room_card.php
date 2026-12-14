<?php
function render_room_card(array $room, array $statuses, bool $here = true, ?array $reserve = null)
{
  $status = $room['status'];
  $label = $statuses[$status]['label'];
  $icon = $statuses[$status]['icon'];
    global $buildings;
  $type = $buildings[$room['building']] ?? ['name' => '', 'icon' => 'building-2'];
?>

  <div class="col room-item" style="<?php echo $here ? '' : 'display: none' ?>" data-here="<?php echo (int) $here ?>" data-name="<?php echo strtolower($room['code']) ?>">
    <div class="card room-card status-<?php echo $status ?> h-100 rounded-4 p-3 d-flex flex-column">
      <div class="d-flex flex-wrap align-items-center gap-3">
        <div class="icon-lg status-soft rounded-4 d-flex align-items-center justify-content-center flex-shrink-0">
          <i data-lucide="<?php echo $icon ?>" width="26" height="26"></i>
        </div>
        <div class="flex-grow-1" style="min-width: 0">
          <h2 class="fs-5 fw-bold mb-0"><?php echo htmlspecialchars($room['code']) ?></h2>
          <div class="room-card-type small d-flex align-items-center gap-1">
            <i data-lucide="<?php echo $type['icon'] ?>" width="14" height="14"></i> <?php echo htmlspecialchars($type['name']) ?>
          </div>
        </div>
        <span class="status-pill badge badge-lg rounded-pill fw-semibold px-3 py-1 d-inline-flex align-items-center gap-2 text-nowrap ms-auto">
          <span class="room-dot rounded-circle"></span><?php echo $label ?>
        </span>
      </div>
      <div class="small mt-2">
        <i data-lucide="clock" width="18" height="18"></i> <?php echo htmlspecialchars($room['note']) ?>
      </div>
      <div class="mt-auto pt-3 d-flex flex-column gap-2">
        <a href="rooms/room_details.php?room=<?php echo urlencode($room['code']) ?>" class="btn btn-brand text-white fw-semibold d-flex align-items-center justify-content-center gap-2 stretched-link">
          View schedule <i data-lucide="arrow-right" width="16" height="16"></i>
        </a>
        <?php if ($reserve && ($status == 'available' || $status == 'cancelled')) { ?>
          <a href="class_rep/reservation_form.php?<?php echo htmlspecialchars(http_build_query(['room' => $room['code']] + $reserve)) ?>"
            class="btn btn-brand text-white fw-semibold d-flex align-items-center justify-content-center gap-2 position-relative z-2">
            <i data-lucide="calendar-plus" width="18" height="18"></i> Reserve
          </a>
        <?php } ?>
      </div>
    </div>
  </div>
<?php
}
