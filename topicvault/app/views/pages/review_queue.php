<h1>Review queue</h1>
<h2>Topics awaiting approval (<?= count($q['topics']) ?>)</h2>
<?php foreach ($q['topics'] as $t): ?>
<article class="card row"><div><a class="title" href="<?= e(url('/review/' . $t['id'])) ?>"><?= e($t['title']) ?></a>
  <div class="muted small"><?= e($t['author']) ?> · <?= e($t['dname']) ?>, <?= e($t['iname']) ?> · submitted <?= e(substr($t['created_at'], 0, 10)) ?></div></div>
  <div class="tags"><?php if ($t['top_match_score'] !== null && $t['top_match_score'] >= SIM_HIGH): ?><span class="badge b-high">Close match flagged</span><?php endif; ?></div></article>
<?php endforeach; ?>
<?php if (!$q['topics']): ?><div class="card muted">Nothing waiting. 🎉</div><?php endif; ?>
<h2>Finished work awaiting approval (<?= count($q['files']) ?>)</h2>
<?php foreach ($q['files'] as $t): ?>
<article class="card row"><div><a class="title" href="<?= e(url('/review/' . $t['id'])) ?>"><?= e($t['title']) ?></a>
  <div class="muted small"><?= e($t['file_name']) ?> · <?= number_format($t['file_size'] / 1048576, 1) ?> MB · <?= e($t['author']) ?></div></div></article>
<?php endforeach; ?>
<?php if (!$q['files']): ?><div class="card muted">No files waiting.</div><?php endif; ?>
