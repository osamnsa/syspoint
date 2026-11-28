<section class="hero">
  <h1>Know what's been done before you pick your topic.</h1>
  <p class="lead">An archive of approved project topics, past and present, across institutions, with duplicate detection by words <em>and</em> by meaning.</p>
  <?php if ($show): ?>
  <form class="searchbar" action="<?= e(url('/browse')) ?>"><input name="q" placeholder="Search by idea, e.g. online pupil attendance register" maxlength="200" aria-label="Search"><button class="btn">Search</button></form>
  <?php elseif (!$user): ?>
  <p><a class="btn" href="<?= e(url('/login')) ?>">Log in</a> <a class="btn ghost" href="<?= e(url('/register')) ?>">Create an account</a></p>
  <?php endif; ?>
</section>
<section class="stats">
  <div class="card"><b><?= (int) $stats['topics'] ?></b><span>approved topics</span></div>
  <div class="card"><b><?= (int) $stats['files'] ?></b><span>finished works archived</span></div>
  <div class="card"><b><?= (int) $stats['institutions'] ?></b><span>institution<?= (int) $stats['institutions'] === 1 ? '' : 's' ?></span></div>
</section>
<?php if ($show && $tree): ?>
<h2>Browse by institution</h2>
<?php foreach ($tree as $i): ?>
<div class="card"><strong><a href="<?= e(url('/browse?institution=' . $i['id'])) ?>"><?= e($i['name']) ?></a></strong>
  <?php foreach ($i['faculties'] as $f): ?>
  <details><summary><?= e($f['name']) ?></summary><ul class="plain">
    <?php foreach ($f['departments'] as $d): ?><li><a href="<?= e(url('/browse?department=' . $d['id'])) ?>"><?= e($d['name']) ?></a></li><?php endforeach; ?>
  </ul></details>
  <?php endforeach; ?></div>
<?php endforeach; endif; ?>
<?php if ($recent): ?><h2>Recently approved</h2>
<?php foreach ($recent as $t): require __DIR__ . '/_topic_row.php'; endforeach; endif; ?>
