<section class="finder">
  <div class="wordmark">📚 <?= e(config()['app']['name']) ?></div>
  <?php if ($show): ?>
  <form action="<?= e(url('/search')) ?>" method="get" role="search" class="bigsearch" data-suggest="<?= e(url('/api/suggest')) ?>" data-topic="<?= e(url('/topic/')) ?>">
    <input name="q" maxlength="200" autocomplete="off" placeholder="Search every indexed project topic" aria-label="Search project topics" role="combobox" aria-expanded="false" aria-controls="suggest-list">
    <button class="btn">Search</button><ul id="suggest-list" class="suggest" role="listbox" hidden></ul>
  </form>
  <?php else: ?>
  <p class="lead">The search engine for project topics. Find out what has already been done, even when it is worded differently, before you choose yours.</p>
  <p><a class="btn" href="<?= e(url('/login')) ?>">Log in</a> <a class="btn ghost" href="<?= e(url('/register')) ?>">Create an account</a></p>
  <?php endif; ?>
  <p class="muted small"><?= (int) $stats['topics'] ?> topic<?= (int) $stats['topics'] === 1 ? '' : 's' ?> indexed from <?= (int) $stats['institutions'] ?> institution<?= (int) $stats['institutions'] === 1 ? '' : 's' ?></p>
</section>
<?php if ($recent): ?><h2>Recently indexed</h2><?php foreach ($recent as $t): require __DIR__ . '/_topic_row.php'; endforeach; endif; ?>
