<h1>My topics</h1>
<?php foreach ($rows as $t): ?>
<article class="card">
  <a class="title" href="<?= e(url('/topic/' . $t['id'])) ?>"><?= e($t['title']) ?></a>
  <p class="tags"><?= badge($t['review_status']) ?> <?= badge($t['work_status']) ?> <?php if ($t['file_status'] !== 'none'): ?>File: <?= badge($t['file_status']) ?><?php endif; ?></p>
  <?php if ($t['review_status'] === 'rejected' && $t['review_note']): ?><p class="notice err"><strong>Reviewer's reason:</strong> <?= e($t['review_note']) ?></p><?php endif; ?>
</article>
<?php endforeach; ?>
<?php if (!$rows): ?><div class="card muted">You haven't submitted a topic yet. <a href="<?= e(url('/submit')) ?>">Submit one</a>.</div><?php endif; ?>
