<?php /** @var array $t */ ?>
<article class="card row">
  <div>
    <a class="title" href="<?= e(url('/topic/' . $t['id'])) ?>"><?= e($t['title']) ?></a>
    <div class="muted small"><?= e($t['author']) ?> · <?= e($t['dname']) ?>, <?= e($t['iname']) ?><?= $t['year'] ? ' · ' . (int) $t['year'] : '' ?><?= $t['level'] ? ' · ' . e(level_short($t['level'])) : '' ?></div>
  </div>
  <div class="tags"><?= badge($t['work_status']) ?><?php if (($t['file_status'] ?? '') === 'approved'): ?><span class="badge b-file">Work archived</span><?php endif; ?></div>
</article>
