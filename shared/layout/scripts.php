<script src="https://cdn.jsdelivr.net/npm/lucide@0.460.0/dist/umd/lucide.min.js"></script>
<script>
  lucide.createIcons({ attrs: { "stroke-width": 1.9 } });

  function togglePassword(button) {
    var input = button.parentElement.querySelector("input");
    input.type = input.type === "password" ? "text" : "password";
  }
</script>