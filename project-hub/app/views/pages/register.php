<section class="card narrow wide"><h1>Create your account</h1>
<form method="post" autocomplete="on"><?= csrf_field() ?>
  <label>Full name<input name="name" value="<?= e($form['name'] ?? '') ?>" required maxlength="150" autocomplete="name"></label>
  <label>Email<input type="email" name="email" value="<?= e($form['email'] ?? '') ?>" required autocomplete="username"></label>
  <?php $selectedDept = $form['department_id'] ?? null; require dirname(__DIR__) . '/_hier.php'; ?>
  <label>Your level<select name="level" data-level-select data-selected-level="<?= e($form['level'] ?? '') ?>" required><option value="">Choose your institution first</option></select>
    <small class="muted">You will see, search and register topics at this level only. An administrator can change it later if you move up.</small></label>
  <div class="grid2">
    <label>Password<input type="password" name="password" required minlength="10" autocomplete="new-password"><small class="muted">10+ characters, mixing letters with numbers or symbols.</small></label>
    <label>Confirm password<input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>
  </div>
  <button class="btn">Create account</button>
</form></section>
