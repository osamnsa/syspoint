<?php /** @var string $content @var string $title @var ?array $user @var array $flashes */ ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title ? $title . ' · ' : '') ?><?= e(config()['app']['name']) ?></title>
<link rel="stylesheet" href="<?= e(asset('vendor/sweetalert2/sweetalert2.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<header class="top"><div class="wrap bar">
  <a class="brand" href="<?= e(url('/')) ?>">📚 <?= e(config()['app']['name']) ?></a>
  <nav>
    <a href="<?= e(url('/search')) ?>">Search</a>
    <?php if ($user): ?>
      <?php if ($user['role'] === 'student'): ?><a href="<?= e(url('/my')) ?>">My projects</a><?php if (llm_enabled()): ?><a href="<?= e(url('/ideas')) ?>">Fresh ideas</a><?php endif; endif; ?>
      <?php if (is_staff($user)): ?><a href="<?= e(url('/review')) ?>">Review</a><?php endif; ?>
      <?php if (in_array($user['role'], ['inst_admin', 'super_admin'], true)): ?>
        <details class="menu"><summary>Admin</summary><div><a href="<?= e(url('/admin/index')) ?>">Index coverage</a><a href="<?= e(url('/admin/requests')) ?>">File requests</a><a href="<?= e(url('/admin/structure')) ?>">Structure</a><a href="<?= e(url('/admin/users')) ?>">Users</a><a href="<?= e(url('/admin/audit')) ?>">Audit log</a></div></details>
      <?php endif; ?>
      <a href="<?= e(url('/account/2fa')) ?>">Security</a>
      <form method="post" action="<?= e(url('/logout')) ?>" class="inline"><?= csrf_field() ?><button class="linklike" data-confirm="Log out of your account?" data-confirm-button="Log out"><?= e($user['name']) ?> · Log out</button></form>
    <?php else: ?>
      <a href="<?= e(url('/login')) ?>">Log in</a><a class="btn small" href="<?= e(url('/register')) ?>">Sign up</a>
    <?php endif; ?>
  </nav>
</div></header>
<main class="wrap"><?= $content ?></main>
<footer class="wrap muted small">Only reviewed topics are indexed · every access is logged · <?= e(config()['app']['name']) ?></footer>
<div id="flash-data" data-flash="<?= e(json_attr($flashes)) ?>" hidden></div>
<script src="<?= e(asset('vendor/sweetalert2/sweetalert2.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
