<?php
session_start();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $_SESSION = [];
  if (ini_get("session.use_cookies")) {
    $p = session_get_cookie_params();
    setcookie(session_name(), "", time() - 42000, $p["path"], $p["domain"], $p["secure"], $p["httponly"]);
  }
  session_destroy();
  header("Location: login.php");
  exit;
}

$title = "Log out";
include __DIR__ . "/../shared/layout/head.php";
?>

<body class="bg-brand min-vh-100 d-flex align-items-center justify-content-center p-4">
  <div class="confirmed-card bg-white w-100 text-center p-4 p-md-5">
    <img src="assets/img/glass.svg" alt="Vacansee glass panes" class="confirmed-art mx-auto d-block"
      onerror="this.style.visibility='hidden'">

    <div class="bg-brand-soft text-brand icon-sm rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center">
      <i data-lucide="log-out" width="24" height="24"></i>
    </div>

    <h1 class="fs-3 fw-bold text-brand mb-2">Log out?</h1>

    <p class="mb-4 mx-auto" style="max-width: 450px; line-height: 1.55;">
      You will need to log in again to view your requests.
    </p>

    <div class="d-flex flex-wrap justify-content-center gap-3">
      <a href="rooms.php"
        class="btn btn-outline-brand fw-semibold px-4 d-inline-flex align-items-center justify-content-center gap-2">
        <i data-lucide="arrow-left" width="18" height="18"></i>Stay
      </a>
      <form method="post" class="m-0">
        <button type="submit"
          class="btn btn-brand text-white fw-semibold px-4 d-inline-flex align-items-center justify-content-center gap-2">
          <i data-lucide="log-out" width="18" height="18"></i>Log out
        </button>
      </form>
    </div>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>

</html>