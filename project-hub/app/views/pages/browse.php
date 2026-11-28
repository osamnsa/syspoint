<h1>The archive</h1>
<form class="card filters" method="get">
  <label class="grow">Search<input name="q" value="<?= e($q) ?>" maxlength="200" placeholder="Words or ideas…"></label>
  <label>Institution<select name="institution"><option value="">All</option>
    <?php foreach ($tree as $i): ?><option value="<?= (int) $i['id'] ?>" <?= ($f['institution'] ?? 0) === $i['id'] ? 'selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?></select></label>
  <label>Status<select name="work_status"><option value="">Any</option>
    <option value="ongoing" <?= ($f['work_status'] ?? '') === 'ongoing' ? 'selected' : '' ?>>Ongoing</option>
    <option value="completed" <?= ($f['work_status'] ?? '') === 'completed' ? 'selected' : '' ?>>Completed</option></select></label>
  <label>Year<input name="year" type="number" min="1980" max="2100" value="<?= e((string) ($f['year'] ?? '')) ?>" class="short"></label>
  <?php foreach (['faculty', 'department'] as $k) if (!empty($f[$k])): ?><input type="hidden" name="<?= $k ?>" value="<?= (int) $f[$k] ?>"><?php endif; ?>
  <button class="btn">Search</button>
</form>
<p class="muted"><?= (int) $res['total'] ?> result<?= $res['total'] === 1 ? '' : 's' ?></p>
<?php foreach ($res['rows'] as $t): ?>
  <?php if ($q !== '' && ($t['score'] ?? 0) > 0): ?><div class="muted small match-hint">Relevance <?= (int) round($t['score'] * 100) ?>%</div><?php endif; ?>
  <?php require __DIR__ . '/_topic_row.php'; ?>
<?php endforeach; ?>
<?php if (!$res['rows']): ?><div class="card muted">Nothing found. Try different words, or fewer filters.</div><?php endif; ?>
<?php if ($links['prev'] || $links['next']): ?><p class="pager"><?php if ($links['prev']): ?><a class="btn ghost" href="<?= e($links['prev']) ?>">← Newer</a><?php endif; ?> <?php if ($links['next']): ?><a class="btn ghost" href="<?= e($links['next']) ?>">Older →</a><?php endif; ?></p><?php endif; ?>
