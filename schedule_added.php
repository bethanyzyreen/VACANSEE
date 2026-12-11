<?php
session_start();
$result = $_SESSION['schedule_added'] ?? ['section' => 'BSIT 3-1', 'semester' => '', 'count' => 0, 'conflicts' => 0];
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$title = 'Schedule Added';
include "shared/layout/head.php";
?>
<style>
.added-screen{position:relative;overflow:hidden;width:100%;min-height:100vh;background:var(--brand-gradient);display:flex;align-items:center;justify-content:center;padding:24px}
.added-card{position:relative;box-sizing:border-box;width:min(760px,100%);min-height:570px;box-shadow:0 12px 40px rgba(61,5,10,.15);padding:48px;background:#fff;border-radius:32px;display:flex;flex-direction:column;justify-content:space-between;align-items:center;gap:24px;text-align:center}
.added-art{width:200px;max-height:200px;object-fit:contain}
.added-message{max-width:610px}
.added-message h1{margin:0 0 8px;color:var(--brand);font-size:36px;line-height:1.3}
.added-message p{font-size:18px;color:#241819;margin:0}
.added-icon{width:64px;height:64px;border-radius:50%;background:#d8f3e2;color:#14612f;display:flex;align-items:center;justify-content:center;margin:0 auto 12px}
.added-actions{display:flex;justify-content:center;gap:14px;flex-wrap:wrap}
.added-actions a{min-height:50px;display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 22px;border-radius:10px;font-size:17px;font-weight:600;white-space:nowrap;text-decoration:none}
.added-actions .outline{background:#fff;color:var(--brand);border:1px solid var(--brand)}
.added-actions .primary{background:var(--brand-gradient);color:#fff;border:1px solid var(--brand)}
@media(max-width:600px){.added-card{min-height:520px;padding:28px 20px;border-radius:24px}.added-message h1{font-size:30px}.added-actions{width:100%}.added-actions a{width:100%}}
</style>
<body>
  <main class="added-screen">
    <section class="added-card">
      <img src="assets/img/no_bg.png" alt="" class="added-art">
      <div class="added-message">
        <div class="added-icon"><i data-lucide="circle-check-big" width="34" height="34"></i></div>
        <h1>Schedule added!</h1>
        <p><?php echo (int)$result['count'] ?> class<?php echo (int)$result['count'] === 1 ? '' : 'es' ?> of <?php echo $escape($result['section']) ?> are now in the room schedules.<?php if ((int)$result['conflicts'] > 0) { ?> <?php echo (int)$result['conflicts'] ?> class<?php echo (int)$result['conflicts'] === 1 ? '' : 'es' ?> with a conflict <?php echo (int)$result['conflicts'] === 1 ? 'was' : 'were' ?> not added.<?php } ?></p>
      </div>
      <div class="added-actions"><a class="outline" href="add_schedule.php"><i data-lucide="upload" width="20" height="20"></i>Upload again</a><a class="primary" href="rooms.php"><i data-lucide="calendar-days" width="20" height="20"></i>View room schedule</a></div>
    </section>
  </main>
  <?php include "shared/layout/scripts.php"; ?>
</body>
</html>
