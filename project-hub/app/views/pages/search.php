<?php /** @var array $res @var string $q @var array $f @var array $terms */ ?>
<form class="bigsearch compact" action="<?= e(url('/search')) ?>" method="get" role="search" data-suggest="<?= e(url('/api/suggest')) ?>" data-topic="<?= e(url('/topic/')) ?>">
  <input name="q" value="<?= e($q) ?>" maxlength="200" autocomplete="off" placeholder="Search every indexed project topic" aria-label="Search project topics" role="combobox" aria-expanded="false" aria-controls="suggest-list">
  <?php if ($allLevels): ?><input type="hidden" name="levels" value="all"><?php endif; ?>
  <button class="btn">Search</button>
  <ul id="suggest-list" class="suggest" role="listbox" hidden></ul>
</form>
<form class="filterbar" method="get" action="<?= e(url('/search')) ?>"><input type="hidden" name="q" value="<?= e($q) ?>"><?php if ($allLevels): ?><input type="hidden" name="levels" value="all"><?php endif; ?>
  <label>Institution<select name="institution"><option value="">Any</option><?php foreach ($tree as $i): ?><option value="<?= (int) $i['id'] ?>" <?= ($f['institution'] ?? 0) === $i['id'] ? 'selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?></select></label>
  <?php if (!$confined): ?><label>Level<select name="level"><option value="">Any</option><?php foreach (LEVELS as $code => $lv): ?><option value="<?= e($code) ?>" <?= ($f['level'] ?? '') === $code ? 'selected' : '' ?>><?= e($lv['short']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <label>Year<input name="year" type="number" min="1980" max="2100" value="<?= e((string) ($f['year'] ?? '')) ?>" class="short"></label>
  <label>Status<select name="work_status"><option value="">Any</option><option value="ongoing" <?= ($f['work_status'] ?? '') === 'ongoing' ? 'selected' : '' ?>>Ongoing</option><option value="completed" <?= ($f['work_status'] ?? '') === 'completed' ? 'selected' : '' ?>>Completed</option></select></label>
  <?php foreach (['faculty', 'department'] as $k) if (!empty($f[$k])): ?><input type="hidden" name="<?= $k ?>" value="<?= (int) $f[$k] ?>"><?php endif; ?>
  <button class="btn ghost small">Apply</button>
</form>

<?php if ($crossAvailable): $qs = $_GET; unset($qs['page']); ?>
<p class="scope-toggle" role="group" aria-label="Which levels to search">
  <?php $qa = $qs; unset($qa['levels']); $qb = $qs; $qb['levels'] = 'all'; ?>
  <a href="<?= e('?' . http_build_query($qa)) ?>" class="<?= $allLevels ? '' : 'on' ?>" <?= $allLevels ? '' : 'aria-current="true"' ?>>My level (<?= e(level_short($user['level'])) ?>)</a>
  <a href="<?= e('?' . http_build_query($qb)) ?>" class="<?= $allLevels ? 'on' : '' ?>" <?= $allLevels ? 'aria-current="true"' : '' ?>>All levels</a>
</p>
<?php endif; ?>
<p class="muted small stats-line"><?php if ($confined): ?><span class="badge">Showing <?= e(level_short($confined)) ?> topics</span> <?php endif; ?>About <?= number_format((int) $res['total']) ?> result<?= $res['total'] === 1 ? '' : 's' ?> (<?= number_format($secs, 2) ?> seconds)
  <?php if ($semantic): ?><span class="badge b-file" title="Also matched topics that use different words for the same idea">🤖 meaning-aware</span><?php endif; ?></p>

<?php foreach ($res['rows'] as $t): ?>
<article class="result">
  <div class="crumb"><?= e($t['iname']) ?> › <?= e($t['fname']) ?> › <?= e($t['dname']) ?></div>
  <a class="rtitle" href="<?= e(url('/topic/' . $t['id'])) ?>"><?= highlight($t['title'], $terms) ?></a>
  <?php if ($t['abstract']): ?><p class="snip"><?= highlight(snippet($t['abstract'], $terms), $terms) ?></p><?php endif; ?>
  <div class="meta muted small"><?= e($t['author']) ?><?= $t['year'] ? ' · ' . (int) $t['year'] : '' ?> · <span class="lvlchip<?= ($user && $user['level'] === $t['level']) ? '' : ' other' ?>"><?= e(level_short($t['level'])) ?></span>
    <?= badge($t['work_status']) ?><?php if ($t['file_status'] === 'approved'): ?> <span class="badge b-file">Work archived</span><?php endif; ?></div>
</article>
<?php endforeach; ?>

<?php if (!$res['rows']): ?>
<div class="card empty-state">
  <?php if ($q !== ''): ?>
    <h2>Nothing in the archive matches “<?= e($q) ?>”</h2>
    <p>That may mean it is a <strong>fresh idea</strong>. Check the spelling, try fewer words, or:</p>
    <p class="actions"><a class="btn" href="<?= e(url('/submit?title=' . rawurlencode($q))) ?>">Register “<?= e(mb_strimwidth($q, 0, 40, '…')) ?>” as my topic</a> <a class="btn ghost" href="<?= e(url('/ideas')) ?>">Get fresh topic ideas</a></p>
  <?php else: ?><p class="muted">No indexed topics yet.</p><?php endif; ?>
</div>
<?php elseif ($q !== '' && $user && $user['role'] === 'student'): ?>
<p class="muted small">Not what you wanted? <a href="<?= e(url('/ideas')) ?>">Get fresh topic ideas</a> that are not already in the archive.</p>
<?php endif; ?>

<?php if ($links['prev'] || $links['next']): ?><p class="pager"><?php if ($links['prev']): ?><a class="btn ghost" href="<?= e($links['prev']) ?>">← Previous</a><?php endif; ?> <span class="muted small">Page <?= (int) $page ?> of <?= (int) $res['pages'] ?></span> <?php if ($links['next']): ?><a class="btn ghost" href="<?= e($links['next']) ?>">Next →</a><?php endif; ?></p><?php endif; ?>
