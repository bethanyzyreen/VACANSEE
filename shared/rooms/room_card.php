<?php
function render_room_card(array $room, array $statuses, bool $here = true, ?array $reserve = null)
{
  $status = $room['status'];
  $label = $statuses[$status]['label'];
  $icon = $statuses[$status]['icon'];
?>

  <div class="col room-item" style="<?php echo $here ? '' : 'display: none' ?>" data-here="<?php echo (int) $here ?>" data-name="<?php echo strtolower($room['code']) ?>">
    <div class="card room-card status-<?php echo $status ?> h-100 rounded-4 text-center p-4 d-flex flex-column align-items-center justify-content-center">
      <div class="icon-circle status-soft rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center">
        <i data-lucide="<?php echo $icon ?>" width="36" height="36"></i>
      </div>
      <h2 class="fs-5 fw-bold"><?php echo htmlspecialchars($room['code']) ?></h2>
      <div class="mb-2">
        <span class="status-pill badge badge-lg rounded-pill fw-semibold px-3 py-2">
          <i data-lucide="<?php echo $icon ?>" width="16" height="16"></i> <?php echo $label ?>
        </span>
      </div>
      <div class="small mb-2">
        <i data-lucide="clock" width="18" height="18"></i> <?php echo htmlspecialchars($room['note']) ?>
      </div>
      <a href="rooms/room_details.php?room=<?php echo urlencode($room['code']) ?>" class="small fw-semibold text-decoration-none stretched-link">
        View schedule <i data-lucide="arrow-right" width="16" height="16"></i>
      </a>
      <?php if ($reserve && ($status == 'available' || $status == 'cancelled')) { ?>
        <a href="class_rep/reservation_form.php?<?php echo htmlspecialchars(http_build_query(['room' => $room['code']] + $reserve)) ?>"
          class="btn btn-brand text-white fw-semibold mt-3 px-4 position-relative z-2">
          <i data-lucide="calendar-plus" width="18" height="18"></i> Reserve
        </a>
      <?php } ?>
    </div>
  </div>
<?php
}
