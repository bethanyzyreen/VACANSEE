<?php
function render_select_field(string $icon, string $name, array $options, string $selected)
{
?>
<div class="position-relative">
  <i data-lucide="<?php echo $icon ?>" width="20" height="20"
    class="field-icon position-absolute top-50 translate-middle-y ms-3 pe-none"></i>
  <select name="<?php echo $name ?>" class="form-select select-field" onchange="this.form.requestSubmit()">
    <?php foreach ($options as $value => $label) { ?>
      <option value="<?php echo $value ?>" <?php if ($value == $selected) { echo 'selected'; } ?>><?php echo $label ?></option>
    <?php } ?>
  </select>
  <i data-lucide="chevron-down" width="18" height="18"
    class="select-chevron position-absolute top-50 translate-middle-y me-3 end-0 pe-none"></i>
</div>
<?php
}