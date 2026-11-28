<section class="card narrow"><h1>Log in</h1>
<form method="post" autocomplete="on"><?= csrf_field() ?>
  <label>Email<input type="email" name="email" value="<?= e($email) ?>" required autocomplete="username" autofocus></label>
  <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
  <button class="btn">Log in</button>
</form>
<p class="muted small">No account? <a href="<?= e(url('/register')) ?>">Sign up</a></p></section>
