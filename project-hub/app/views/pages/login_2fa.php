<section class="card narrow"><h1>Two-factor code</h1>
<p class="muted">Open your authenticator app and enter the 6-digit code.</p>
<form method="post"><?= csrf_field() ?>
  <label>Code<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus></label>
  <button class="btn">Verify</button>
</form></section>
