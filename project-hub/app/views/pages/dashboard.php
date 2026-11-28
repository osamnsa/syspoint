<?php
/** @var array $d @var array $user */
$first = explode(' ', trim($user['name']))[0];
$admin = in_array($user['role'], ['inst_admin', 'super_admin'], true);
?>
<section class="finder">
  <div class="wordmark">📚 <?= e(config()['app']['name']) ?></div>
  <form action="<?= e(url('/search')) ?>" method="get" role="search" class="bigsearch" data-suggest="<?= e(url('/api/suggest')) ?>" data-topic="<?= e(url('/topic/')) ?>">
    <input name="q" maxlength="200" autocomplete="off" autofocus placeholder="Search every indexed project topic" aria-label="Search project topics" role="combobox" aria-expanded="false" aria-controls="suggest-list">
    <button class="btn">Search</button>
    <ul id="suggest-list" class="suggest" role="listbox" hidden></ul>
    <?php if ($user['role'] === 'student' && cross_level_allowed($user)): ?><label class="check scope-check"><input type="checkbox" name="levels" value="all"> Search all levels, not just <?= e(level_short($user['level'])) ?></label><?php endif; ?>
  </form>
  <p class="muted small"><?= (int) $d['stats']['topics'] ?> <?= $user['role'] === 'student' ? e(level_short($user['level'])) . ' ' : '' ?>topic<?= (int) $d['stats']['topics'] === 1 ? '' : 's' ?> indexed from <?= (int) $d['stats']['institutions'] ?> institution<?= (int) $d['stats']['institutions'] === 1 ? '' : 's' ?>
    · finds the same idea even when it is worded differently</p>
</section>

<?php if ($user['role'] === 'student'): ?>
  <h2>Your project <span class="muted small">· <?= e(level_label($user['level'])) ?></span></h2>
  <?php $slots = $d['slots']; require __DIR__ . '/_slots.php'; ?>
<?php endif; ?>

<?php if (!empty($d['copies'])): ?>
<h2>Copy requests</h2>
<?php foreach ($d['copies'] as $c): ?>
  <article class="card copyreq">
    <strong><?= e($c['title']) ?></strong>
    <?php if ($c['status'] === 'approved'): ?>
      <p class="small"><a class="btn small" href="<?= e(url('/topic/' . $c['topic_id'] . '/file')) ?>">Download my file</a>
        <span class="muted">valid until <?= e(substr($c['expires_at'], 0, 16)) ?> · <?= (int) $c['downloads_left'] ?> download<?= (int) $c['downloads_left'] === 1 ? '' : 's' ?> left</span></p>
    <?php elseif ($c['status'] === 'pending'): ?><p class="muted small">Waiting for an admin to approve (sent <?= e(time_ago($c['created_at'])) ?>).</p>
    <?php else: ?><p class="notice err small"><strong>Declined.</strong> <?= e($c['decision_note'] ?? '') ?></p><?php endif; ?>
  </article>
<?php endforeach; endif; ?>

<?php if (is_staff($user)): ?>
<h2>Waiting to be indexed</h2>
<section class="tiles">
  <a class="tile hot" href="<?= e(url('/review')) ?>"><b><?= (int) $d['queue']['topics'] ?></b><span>topic<?= $d['queue']['topics'] === 1 ? '' : 's' ?> to review</span><?php if ($d['queue']['oldest']): ?><small>oldest: <?= e(time_ago($d['queue']['oldest'])) ?></small><?php endif; ?></a>
  <a class="tile" href="<?= e(url('/review')) ?>"><b><?= (int) $d['queue']['files'] ?></b><span>finished work to check</span></a>
  <div class="tile"><b><?= (int) $d['reviewed30'] ?></b><span>decisions by you, 30 days</span></div>
</section>
<?php foreach ($d['queue']['next'] as $t): ?>
  <a class="card linkcard" href="<?= e(url('/review/' . $t['id'])) ?>"><strong><?= e($t['title']) ?></strong>
    <span class="muted small"><?= e(level_short($t['level'])) ?> · <?= e($t['dname']) ?> · <?= e(time_ago($t['created_at'])) ?><?= ($t['top_match_score'] ?? 0) >= SIM_HIGH ? ' · <span class="badge b-high">close match flagged</span>' : '' ?></span></a>
<?php endforeach; ?>
<?php endif; ?>

<?php if ($admin): $t = $d['coverage']['totals']; ?>
<h2>Index coverage <a class="small" href="<?= e(url('/admin/index')) ?>">full report →</a></h2>
<section class="tiles">
  <div class="tile ok"><b><?= (int) $t['indexed'] ?></b><span>indexed</span></div>
  <div class="tile hot"><b><?= (int) $t['pending'] ?></b><span>pending</span></div>
  <div class="tile <?= (int) $t['rejected'] ? 'bad' : '' ?>"><b><?= (int) $t['rejected'] ?></b><span>not indexed</span></div>
  <a class="tile <?= $d['copy_pending'] ? 'hot' : '' ?>" href="<?= e(url('/admin/requests')) ?>"><b><?= (int) $d['copy_pending'] ?></b><span>file copy request<?= $d['copy_pending'] === 1 ? '' : 's' ?> waiting</span></a>
  <a class="tile" href="<?= e(url('/admin/users')) ?>"><b><?= (int) $d['people']['total'] ?></b><span>active users · <?= (int) $d['people']['reviewers'] ?> reviewers</span></a>
</section>
<?php endif; ?>

<?php if ($d['recent']): ?>
<h2>Recently indexed</h2>
<?php foreach ($d['recent'] as $t): require __DIR__ . '/_topic_row.php'; endforeach; ?>
<?php endif; ?>
