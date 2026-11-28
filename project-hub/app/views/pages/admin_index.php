<?php $t = $c['totals']; $total = max(1, (int) $t['indexed'] + (int) $t['pending'] + (int) $t['rejected']); $maxM = max(1, ...array_map(static fn($r) => (int) $r['n'], $c['monthly'] ?: [['n' => 1]])); ?>
<h1>Index coverage</h1>
<p class="muted">What has made it into the search index, what is waiting, and what was left out and why, like a search engine's coverage report.</p>
<section class="tiles">
  <div class="tile ok"><b><?= (int) $t['indexed'] ?></b><span>indexed (<?= (int) round($t['indexed'] / $total * 100) ?>%)</span></div>
  <div class="tile hot"><b><?= (int) $t['pending'] ?></b><span>pending indexing</span></div>
  <div class="tile <?= (int) $t['rejected'] ? 'bad' : '' ?>"><b><?= (int) $t['rejected'] ?></b><span>not indexed</span></div>
  <div class="tile"><b><?= (int) $t['files'] ?></b><span>finished works archived<?= (int) $t['files_pending'] ? ' · ' . (int) $t['files_pending'] . ' being checked' : '' ?></span></div>
</section>
<div class="cols even">
  <div><h2>Why topics were not indexed</h2><div class="card">
    <?php foreach ($c['reasons'] as $r): ?><div class="barrow"><span><?= e(REJECT_CATEGORIES[$r['cat']] ?? $r['cat']) ?></span><meter min="0" max="<?= (int) $t['rejected'] ?>" value="<?= (int) $r['n'] ?>"></meter><b><?= (int) $r['n'] ?></b></div><?php endforeach; ?>
    <?php if (!$c['reasons']): ?><span class="muted">Nothing has been turned down.</span><?php endif; ?></div></div>
  <div><h2>Indexed per month</h2><div class="card">
    <?php foreach ($c['monthly'] as $r): ?><div class="barrow"><span><?= e($r['m']) ?></span><meter min="0" max="<?= $maxM ?>" value="<?= (int) $r['n'] ?>"></meter><b><?= (int) $r['n'] ?></b></div><?php endforeach; ?>
    <?php if (!$c['monthly']): ?><span class="muted">Nothing indexed in the last 12 months.</span><?php endif; ?></div></div>
</div>
<?php if ($c['stale']): ?><h2>Waiting more than a week</h2>
<?php foreach ($c['stale'] as $r): ?><a class="card linkcard" href="<?= e(url('/review/' . $r['id'])) ?>"><strong><?= e($r['title']) ?></strong><span class="warn small"><?= e($r['dname']) ?> · pending <?= e(time_ago($r['created_at'])) ?></span></a><?php endforeach; endif; ?>
<h2>By department</h2>
<div class="card scroll"><table><thead><tr><th>Department</th><th>Indexed</th><th>Pending</th><th>Not indexed</th><th>Oldest pending</th></tr></thead><tbody>
<?php foreach ($c['depts'] as $r): ?><tr><td><?= e($r['dname']) ?><div class="muted small"><?= e($r['iname']) ?></div></td><td><?= (int) $r['indexed'] ?></td><td><?= (int) $r['pending'] ?></td><td><?= (int) $r['rejected'] ?></td><td><?= $r['oldest'] ? e(time_ago($r['oldest'])) : '—' ?></td></tr><?php endforeach; ?>
</tbody></table></div>
