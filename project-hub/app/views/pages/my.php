<h1>My projects</h1>
<p class="muted">You can have one project per level. Withdraw a pending one to change it; a topic that was not indexed frees the level for a new one.</p>
<?php require __DIR__ . '/_slots.php'; ?>
<?php if ($earlier): ?><h2>Earlier attempts</h2>
<?php foreach ($earlier as $t): ?><article class="card"><a class="title" href="<?= e(url('/topic/' . $t['id'])) ?>"><?= e($t['title']) ?></a> <?= badge('rejected') ?>
  <div class="muted small"><?= e(level_short($t['level'])) ?> · <?= e(REJECT_CATEGORIES[$t['reject_category'] ?? 'other'] ?? '') ?><?= $t['review_note'] ? ': ' . e($t['review_note']) : '' ?></div></article><?php endforeach; endif; ?>
