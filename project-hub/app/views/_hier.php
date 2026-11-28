<?php /** Cascading Institution > Faculty > Department selects. Needs $tree, optional $selectedDept. */ ?>
<script type="application/json" id="tree-data"><?= json_attr($tree) ?></script>
<div class="grid3" data-hier data-selected="<?= e((string) ($selectedDept ?? '')) ?>">
  <label>Institution<select data-h="inst" required></select></label>
  <label>Faculty / School / College<select data-h="fac" required></select></label>
  <label>Department<select data-h="dep" name="department_id" id="department_id" required></select></label>
</div>
