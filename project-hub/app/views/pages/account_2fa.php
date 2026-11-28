<section class="card narrow wide"><h1>Two-factor authentication</h1>
<?php if ($user['totp_enabled']): ?>
  <p><span class="badge b-approved">On</span> Your account asks for a code from your authenticator app every time you log in.</p>
  <?php if (is_staff($user)): ?><p class="muted">Reviewer and admin accounts must keep this on.</p>
  <?php else: ?>
  <form method="post" data-confirm="Turn off two-factor authentication?" data-confirm-button="Turn off" data-danger><?= csrf_field() ?><input type="hidden" name="action" value="disable">
    <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
    <label>Current code<input name="code" inputmode="numeric" maxlength="7" required></label>
    <button class="btn danger">Turn off</button></form>
  <?php endif; ?>
<?php else: ?>
  <p><span class="badge b-rejected">Off</span> Add a second step so a stolen password is not enough.<?= is_staff($user) ? ' <strong>Required for your role.</strong>' : '' ?></p>
  <ol>
    <li>Install an authenticator app (Google Authenticator, Microsoft Authenticator, Aegis, 1Password…).</li>
    <li>Add an account using this key: <code class="secret" id="totp-secret"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code>
      <button type="button" class="linklike" data-copy="#totp-secret">Copy</button>
      <br><small class="muted">On a phone you can also <a href="<?= e($uri) ?>">tap here</a> to open it in your app.</small></li>
    <li>Enter the 6-digit code it shows:</li>
  </ol>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="enable">
    <label>Code<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required></label>
    <button class="btn">Turn on</button></form>
<?php endif; ?></section>
