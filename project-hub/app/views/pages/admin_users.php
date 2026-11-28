<h1>Users</h1>
<form class="card filters" method="get"><label class="grow">Search name or email<input name="q" value="<?= e($q) ?>"></label><button class="btn">Search</button></form>
<?php $depts = []; foreach ($tree as $i) foreach ($i['faculties'] as $f) foreach ($f['departments'] as $d) $depts[] = [$d['id'], $i['name'] . ' › ' . $f['name'] . ' › ' . $d['name']]; ?>
<?php foreach ($users as $x): $self = (int) $x['id'] === (int) $user['id']; $locked = $self || ($x['role'] === 'super_admin' && $user['role'] !== 'super_admin'); ?>
<form method="post" class="card userrow" data-confirm="Save changes to <?= e($x['name']) ?>?" data-confirm-button="Save"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $x['id'] ?>">
  <div><strong><?= e($x['name']) ?></strong><div class="muted small"><?= e($x['email']) ?> · 2FA <?= $x['totp_enabled'] ? 'on' : 'off' ?> · last login <?= e($x['last_login_at'] ?? 'never') ?></div></div>
  <label>Role<select name="role" <?= $locked ? 'disabled' : '' ?>><?php foreach (($user['role'] === 'super_admin' ? ['student', 'reviewer', 'inst_admin'] : ['student', 'reviewer']) as $r): ?>
    <option value="<?= $r ?>" <?= $x['role'] === $r ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $r)) ?></option><?php endforeach; ?>
    <?php if ($x['role'] === 'super_admin'): ?><option selected>platform admin</option><?php endif; ?></select></label>
  <label>Department<select name="department_id" <?= $locked ? 'disabled' : '' ?>><option value="">(unchanged: <?= e($x['dname'] ?? 'none') ?>)</option><?php foreach ($depts as [$id, $label]): ?><option value="<?= $id ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
  <label>Level<select name="level" <?= $locked || $x['role'] !== 'student' ? 'disabled' : '' ?>><option value="">(unchanged: <?= e($x['level'] ? level_short($x['level']) : 'none') ?>)</option><?php foreach (LEVELS as $code => $lv): ?><option value="<?= e($code) ?>"><?= e($lv['short']) ?></option><?php endforeach; ?></select></label>
  <label class="check"><input type="checkbox" name="active" <?= $x['active'] ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>> Active</label>
  <?php if (!$locked): ?><button class="btn small">Save</button><?php endif; ?>
</form>
<?php endforeach; ?>
