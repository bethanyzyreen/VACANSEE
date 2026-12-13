<?php ?>
<script src="https://cdn.jsdelivr.net/npm/lucide@0.460.0/dist/umd/lucide.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"
  integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>
<script>
  lucide.createIcons({ attrs: { "stroke-width": 1.9 } });

  function togglePassword(button) {
    var input = button.parentElement.querySelector("input");
    input.type = input.type === "password" ? "text" : "password";
  }

</script>
<script src="assets/js/navigation.js"></script>