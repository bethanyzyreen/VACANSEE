<?php
$error = "";
$title = "Sign Up";
include "shared/layout/head.php";
?>

<body>
<body>
  <div class="page position-relative overflow-hidden min-vh-100 d-flex flex-column">
    <header class="logo d-flex align-items-center gap-2 text-white fw-bold fs-3 p-4 p-lg-5">
      <img src="assets/img/logo%20without%20bg.svg" alt="Vacansee logo" width="30" height="30">Vacansee
    </header>

    <main class="flex-grow-1 d-flex align-items-center px-3 px-sm-4 ps-lg-5 pb-4">

    <div class="login-card bg-white w-100 p-5 ms-lg-5 me-lg-auto">
      <div class="text-center mb-4">
        <h1 class="fs-2 fw-bold mb-1">Create your account</h1>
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
          Full name
          <div class="position-relative mt-1">
            <i data-lucide="user" width="20" height="20"
              class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
            <input type="text" name="full_name" class="form-control field-input" placeholder="Juan Dela Cruz" required>
          </div>
        </label>

        <label class="fw-semibold">
          Student ID
          <div class="position-relative mt-1">
            <i data-lucide="id-card" width="20" height="20"
              class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
            <input type="text" name="student_id" class="form-control field-input" placeholder="2023-00123-STO-0" required>
          </div>
        </label>

        <label class="fw-semibold">
          Password
          <div class="position-relative mt-1">
            <i data-lucide="lock" width="20" height="20"
              class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
            <input type="password" name="password" class="form-control field-input" placeholder="At least 8 characters"
              minlength="8" required>
            <button type="button" onclick="togglePassword(this)" aria-label="Show or hide password"
              class="eye-btn border-0 bg-transparent p-1 position-absolute top-50 end-0 translate-middle-y me-2">
              <i data-lucide="eye" width="20" height="20"></i>
            </button>
          </div>
        </label>

        <label class="fw-semibold">
          Confirm password
          <div class="position-relative mt-1">
            <i data-lucide="lock" width="20" height="20"
              class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
            <input type="password" name="confirm_password" class="form-control field-input"
              placeholder="Re-enter your password" minlength="8" required>
            <button type="button" onclick="togglePassword(this)" aria-label="Show or hide password"
              class="eye-btn border-0 bg-transparent p-1 position-absolute top-50 end-0 translate-middle-y me-2">
              <i data-lucide="eye" width="20" height="20"></i>
            </button>
          </div>
        </label>

        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="agree" id="agree" required>
          <label class="form-check-label" for="agree">I agree to the Terms and Privacy Policy</label>
        </div>

        <button type="submit" class="btn btn-brand text-white fw-semibold d-flex align-items-center justify-content-center gap-2">
          <i data-lucide="user-plus" width="20" height="20"></i>Sign up
        </button>
      </form>

      <div class="text-center mt-3">
        Already have an account?
        <a href="login.php" class="fw-bold text-decoration-none">Log in</a>
      </div>
    </div>
    </main>

    <img class="illustration d-none d-lg-block position-absolute top-50 end-0 me-5 translate-middle-y"
      src="assets/img/glass.svg" alt="Vacansee glass panes" onerror="this.style.visibility='hidden'">

  </div>

<?php include "shared/layout/scripts.php"; ?>
</body>

</html>