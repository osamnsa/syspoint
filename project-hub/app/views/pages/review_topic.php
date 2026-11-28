<p><a href="<?= e(url('/review')) ?>">← Review queue</a></p>
<article class="card">
  <div class="muted small"><?= e($t['iname']) ?> › <?= e($t['fname']) ?> › <?= e($t['dname']) ?></div>
  <h1><?= e($t['title']) ?></h1>
  <p class="tags"><?= badge($t['review_status']) ?> <?= badge($t['work_status']) ?></p>
  <p><strong><?= e($t['author']) ?></strong><?= $t['supervisor'] ? ' · supervised by ' . e($t['supervisor']) : '' ?><?= $t['year'] ? ' · ' . (int) $t['year'] : '' ?><?= $t['level'] ? ' · ' . e(level_short($t['level'])) : '' ?></p>
  <p class="pre"><?= e($t['abstract']) ?></p>
  <?php if ($t['keywords']): ?><p class="muted">Keywords: <?= e($t['keywords']) ?></p><?php endif; ?>
  <?php if ($t['similarity_note']): ?><p class="notice"><strong>Student says this is different because:</strong> <?= e($t['similarity_note']) ?></p><?php endif; ?>
</article>

<section class="card"><h2>Similar topics (archive + queue, all institutions)</h2>
<?php foreach ($similar as $s): ?>
  <div class="sim"><a href="<?= e(url('/topic/' . $s['id'])) ?>" target="_blank" rel="noopener"><?= e($s['title']) ?></a> <?= badge($s['band']) ?> <?= $s['review_status'] === 'pending' ? badge('pending') : '' ?>
    <div class="muted small">Same words <?= (int) round($s['wording'] * 100) ?>% · same meaning <?= (int) round($s['meaning'] * 100) ?>% · <?= e($s['author']) ?> · <?= e($s['dname']) ?>, <?= e($s['iname']) ?></div>
    <?php if (!empty($s['ai_reason'])): ?><div class="small ai">🤖 <?= e($s['ai_reason']) ?></div><?php endif; ?></div>
<?php endforeach; ?><?php if (!$similar): ?><p class="muted">No similar topics found. ✓</p><?php endif; ?></section>

<?php if ($self): ?><div class="notice err">This is your own submission. Another reviewer must decide it.</div>
<?php else: ?>
<?php if ($t['review_status'] === 'pending'): ?>
<section class="card"><h2>Index this topic?</h2>
  <form method="post" action="<?= e(url('/review/' . $t['id'] . '/topic')) ?>" data-review><?= csrf_field() ?><input type="hidden" name="note" value=""><input type="hidden" name="category" value="">
    <button class="btn" name="decision" value="approve" data-confirm="Index this topic so it appears in search?" data-confirm-button="Index it">Index it</button>
    <button class="btn danger" name="decision" value="reject" data-needs-reason data-categories="<?= e(json_attr(REJECT_CATEGORIES)) ?>">Do not index…</button></form></section>
<?php endif; ?>
<?php if ($t['review_status'] === 'approved' && $t['file_status'] === 'pending'): ?>
<section class="card"><h2>Finished work: <?= e($t['file_name']) ?> (<?= number_format($t['file_size'] / 1048576, 1) ?> MB)</h2>
  <p><a class="btn ghost" href="<?= e(url('/topic/' . $t['id'] . '/file')) ?>">Open file to check</a></p>
  <form method="post" action="<?= e(url('/review/' . $t['id'] . '/file')) ?>" data-review><?= csrf_field() ?><input type="hidden" name="note" value="">
    <button class="btn" name="decision" value="approve" data-confirm="Archive this file with the topic? Only the author and reviewers can ever open it." data-confirm-button="Archive file">Archive file</button>
    <button class="btn danger" name="decision" value="reject" data-needs-reason>Reject file…</button></form></section>
<?php endif; ?>
<?php endif; ?>
