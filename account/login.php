<?php
session_start();
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  include_once __DIR__ . "/../shared/core/db.php";

  $stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
  $stmt->execute([strtoupper(trim($_POST["user_id"]))]);
  $account = $stmt->fetch();

  if ($account && password_verify($_POST["password"], $account["password_hash"])) {
    session_regenerate_id(true);
    $_SESSION["user_id"] = $account["user_id"];
    $_SESSION["name"] = $account["full_name"];
    $_SESSION["role"] = $account["role"];
    $_SESSION["must_change_password"] = $account["must_change_password"];

    if ($account["must_change_password"]) {
      header("Location: change_password.php");
    } else {
      header("Location: " . ($account["role"] == "admin" ? "../admin/admin_dashboard.php" : "../rooms.php"));
    }
    exit;
  }

  $error = "Wrong User ID or password.";
}

$title = "Log In";
include __DIR__ . "/../shared/layout/head.php";
?>

<body>
  <div class="page row g-0 overflow-hidden">
    <section class="col-12 col-md-8 col-xl-7 position-relative d-flex flex-column">
      <span class="auth-bg auth-bg-side d-none d-md-block"></span>

      <div class="position-relative d-flex flex-column">
        <span class="auth-bg auth-bg-top d-md-none"></span>
        <header class="position-relative d-flex align-items-center gap-2 text-white fw-bold fs-3 p-4 p-md-5">
          <img src="assets/img/logo%20without%20bg.svg" alt="Vacansee logo" width="30" height="30">Vacansee
        </header>
        <img class="hero-art position-relative d-md-none mx-auto rounded-5"
          src="assets/img/glass.svg" alt="Vacansee glass panes" onerror="this.style.visibility='hidden'">
      </div>

      <main class="position-relative flex-grow-1 d-flex align-items-start align-items-md-center px-3 px-sm-4 pt-3 pt-md-0 pb-4">
        <div class="login-card bg-white w-100 p-3 p-sm-4 p-xl-5">
          <div class="text-center mb-4">
            <h1 class="fs-2 fw-bold mb-1">Welcome back!</h1>
            <div>See which rooms are vacant.</div>
          </div>

          <form method="post" class="d-flex flex-column gap-3">
            <?php if ($error != "") { ?>
              <div class="alert alert-danger d-flex align-items-center gap-2 py-2 mb-0" role="alert">
                <i data-lucide="triangle-alert" width="20" height="20"></i>
                <div><?php echo htmlspecialchars($error) ?></div>
              </div>
            <?php } ?>
            <label class="fw-semibold">
              User ID
              <div class="position-relative mt-1">
                <i data-lucide="id-card" width="20" height="20"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <input type="text" name="user_id" class="form-control field-input" placeholder="REP-0301-ST-0" required>
              </div>
            </label>

            <label class="fw-semibold">
              Password
              <div class="position-relative mt-1">
                <i data-lucide="lock" width="20" height="20"
                  class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
                <input type="password" name="password" class="form-control field-input" placeholder="Enter your password" required>
                <button type="button" onclick="togglePassword(this)" aria-label="Show or hide password"
                  class="eye-btn border-0 bg-transparent p-1 position-absolute top-50 end-0 translate-middle-y me-2">
                  <i data-lucide="eye" width="20" height="20"></i>
                </button>
              </div>
            </label>

            <div class="text-end">Forgot Password?</div>

            <button type="submit" class="btn btn-brand text-white fw-semibold d-flex align-items-center justify-content-center gap-2">
              <i data-lucide="log-in" width="20" height="20"></i>Log in
            </button>
          </form>

          <!-- not needed (account is alr in the db)
          <div class="text-center mt-3">
            No account yet?
            <a href="signup.php" class="fw-bold text-decoration-none">Sign up</a>
          </div> -->

          <div class="text-center mt-3">
            <a href="rooms.php" class="fw-semibold text-decoration-none">View rooms without logging in</a>
          </div>
        </div>
        <span class="wave-gap d-none d-md-block flex-shrink-0"></span>
      </main>
    </section>

    <aside class="col min-vh-100 d-none d-md-flex align-items-center justify-content-center">
      <img class="illustration" src="assets/img/glass.svg" alt="Vacansee glass panes" onerror="this.style.visibility='hidden'">
    </aside>
  </div>

  <?php include __DIR__ . "/../shared/layout/scripts.php"; ?>
</body>

</html>