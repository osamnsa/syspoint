<h1>Institutions, faculties &amp; departments</h1>
<div class="grid3">
<?php if ($user['role'] === 'super_admin'): ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="kind" value="institution"><h2>Add institution</h2>
  <label>Name<input name="name" required maxlength="190"></label><label>Short name<input name="short_name" maxlength="30"></label>
  <label>Type<select name="type" required><?php foreach (INSTITUTION_TYPES as $k => $ty): ?><option value="<?= e($k) ?>"><?= e($ty['label']) ?> (<?= e(implode(', ', array_map('level_short', $ty['levels']))) ?>)</option><?php endforeach; ?></select></label>
  <label>Email domain<input name="email_domain" placeholder="unn.edu.ng" maxlength="120"></label><small class="muted">If set, only addresses at this domain can sign up for it.</small>
  <p><button class="btn">Add</button></p></form>
<?php endif; ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="kind" value="faculty"><h2>Add faculty / school / college</h2>
  <?php if ($user['role'] === 'super_admin'): ?><label>Institution<select name="parent_id" required><?php foreach ($tree as $i): ?><option value="<?= $i['id'] ?>"><?= e($i['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <label>Name<input name="name" required maxlength="190"></label><p><button class="btn">Add</button></p></form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="kind" value="department"><h2>Add department</h2>
  <label>Faculty<select name="parent_id" required><?php foreach ($tree as $i) foreach ($i['faculties'] as $f): ?><option value="<?= $f['id'] ?>"><?= e($i['name'] . ' › ' . $f['name']) ?></option><?php endforeach; ?></select></label>
  <label>Name<input name="name" required maxlength="190"></label><p><button class="btn">Add</button></p></form>
</div>
<?php foreach ($tree as $i): ?><div class="card"><strong><?= e($i['name']) ?></strong> <span class="muted small"><?= e(INSTITUTION_TYPES[$i['type']]['label']) ?></span>
  <form method="post" class="policy" data-confirm="Save this setting for <?= e($i['name']) ?>?" data-confirm-button="Save"><?= csrf_field() ?><input type="hidden" name="kind" value="policy"><input type="hidden" name="institution_id" value="<?= (int) $i['id'] ?>">
    <label class="check"><input type="checkbox" name="cross_level_search" <?= $i['cross_level'] ? 'checked' : '' ?>> Students may opt in to searching and reading topics at other levels (downloads stay at their own level)</label>
    <button class="btn ghost small">Save</button></form>
  <?php foreach ($i['faculties'] as $f): ?><div class="indent"><?= e($f['name']) ?><div class="muted small indent"><?= e(implode(' · ', array_column($f['departments'], 'name'))) ?></div></div><?php endforeach; ?></div><?php endforeach; ?>
