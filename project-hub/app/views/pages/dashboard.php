<?php
/** @var array $d @var array $user */
$first = explode(' ', trim($user['name']))[0];
$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$admin = in_array($user['role'], ['inst_admin', 'super_admin'], true);
$maxApproved = max(1, ...array_map(static fn($r) => (int) $r['approved'], $d['depts'] ?? [['approved' => 1]]));
?>
<section class="dash-head">
  <div><h1><?= e($greet) ?>, <?= e($first) ?></h1>
    <p class="muted"><?= e(user_scope_label($user)) ?><?= !empty($d['scope']['dname']) ? ' · ' . e($d['scope']['dname']) : '' ?><?= !empty($d['scope']['iname']) ? ', ' . e($d['scope']['iname']) : '' ?></p></div>
</section>

<form class="card idea" action="<?= e(url('/submit')) ?>" method="get">
  <label for="idea">Got a project idea? See if it has been done before.</label>
  <div class="idea-row"><input id="idea" name="title" maxlength="300" placeholder="Type your topic, e.g. “Online pupil attendance register for secondary schools”" autocomplete="off"><button class="btn">Check my idea</button></div>
</form>

<?php if (is_staff($user)): ?>
<section class="tiles">
  <a class="tile hot" href="<?= e(url('/review')) ?>"><b><?= (int) $d['queue']['topics'] ?></b><span>topic<?= $d['queue']['topics'] === 1 ? '' : 's' ?> waiting for your review</span><?php if ($d['queue']['oldest']): ?><small>oldest: <?= e(time_ago($d['queue']['oldest'])) ?></small><?php endif; ?></a>
  <a class="tile" href="<?= e(url('/review')) ?>"><b><?= (int) $d['queue']['files'] ?></b><span>finished work to check</span></a>
  <div class="tile"><b><?= (int) $d['reviewed30'] ?></b><span>decisions by you, last 30 days</span></div>
  <?php if ($admin): ?><a class="tile" href="<?= e(url('/admin/users')) ?>"><b><?= (int) $d['people']['total'] ?></b><span>active users · <?= (int) $d['people']['reviewers'] ?> reviewers</span></a><?php endif; ?>
</section>
<?php else: ?>
<section class="tiles">
  <a class="tile" href="<?= e(url('/my')) ?>"><b><?= $d['mine']['pending'] ?></b><span>awaiting review</span></a>
  <a class="tile ok" href="<?= e(url('/my')) ?>"><b><?= $d['mine']['approved'] ?></b><span>approved</span></a>
  <a class="tile <?= $d['mine']['rejected'] ? 'bad' : '' ?>" href="<?= e(url('/my')) ?>"><b><?= $d['mine']['rejected'] ?></b><span>need changes</span></a>
  <a class="tile" href="<?= e(url('/my')) ?>"><b><?= $d['mine']['files_pending'] ?></b><span>files being checked</span></a>
</section>
<?php endif; ?>

<div class="cols">
  <div>
    <?php if (is_staff($user) && $d['queue']['next']): ?>
    <h2>Next in your queue</h2>
    <?php foreach ($d['queue']['next'] as $t): ?>
      <a class="card linkcard" href="<?= e(url('/review/' . $t['id'])) ?>"><strong><?= e($t['title']) ?></strong>
        <span class="muted small"><?= e($t['author']) ?> · <?= e($t['dname']) ?> · <?= e(time_ago($t['created_at'])) ?><?= ($t['top_match_score'] ?? 0) >= SIM_HIGH ? ' · <span class="badge b-high">close match flagged</span>' : '' ?></span></a>
    <?php endforeach; ?>
    <?php elseif (is_staff($user)): ?><h2>Review queue</h2><div class="card muted">Nothing waiting. 🎉</div><?php endif; ?>

    <?php if ($d['steps']): ?>
    <h2>Your next steps</h2>
    <?php foreach ($d['steps'] as $s): ?>
      <a class="card linkcard" href="<?= e(url('/topic/' . $s['id'])) ?>"><strong><?= e($s['title']) ?></strong><span class="small <?= $s['kind'] === 'rejected' ? 'warn' : 'muted' ?>"><?= e($s['text']) ?></span></a>
    <?php endforeach; ?>
    <?php elseif (!is_staff($user) && array_sum($d['mine']) === 0): ?>
    <h2>Get started</h2><div class="card"><p>You haven't submitted a topic yet. Type your idea above to check it, then submit it for review.</p><a class="btn" href="<?= e(url('/submit')) ?>">Submit a topic</a></div>
    <?php endif; ?>

    <?php if ($admin): ?>
    <h2>Departments</h2>
    <div class="card scroll"><table><thead><tr><th>Department</th><th>Approved</th><th></th><th>Pending</th><th>Files</th></tr></thead><tbody>
      <?php foreach ($d['depts'] as $r): ?><tr><td><?= e($r['dname']) ?><?php if ($user['role'] === 'super_admin'): ?><div class="muted small"><?= e($r['iname']) ?></div><?php endif; ?></td>
        <td><?= (int) $r['approved'] ?></td><td><meter min="0" max="<?= $maxApproved ?>" value="<?= (int) $r['approved'] ?>"></meter></td><td><?= (int) $r['pending'] ?></td><td><?= (int) $r['files'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div>

  <div>
    <h2><?= $user['department_id'] ? 'New in your department' : 'Recently approved' ?></h2>
    <?php foreach ($d['recent'] as $t): ?>
      <a class="card linkcard" href="<?= e(url('/topic/' . $t['id'])) ?>"><strong><?= e($t['title']) ?></strong><span class="muted small"><?= e($t['author']) ?><?= $t['year'] ? ' · ' . (int) $t['year'] : '' ?> · <?= e($t['work_status']) ?></span></a>
    <?php endforeach; ?>
    <?php if (!$d['recent']): ?><div class="card muted">No approved topics yet.</div><?php endif; ?>
    <p><a href="<?= e(url('/browse')) ?>">Browse the whole archive →</a> <span class="muted small">(<?= (int) $d['stats']['topics'] ?> topic<?= (int) $d['stats']['topics'] === 1 ? '' : 's' ?>)</span></p>

    <?php if ($admin && $d['activity']): ?>
    <h2>Recent activity</h2>
    <div class="card"><?php foreach ($d['activity'] as $a): ?><div class="act"><span><strong><?= e($a['name'] ?? 'Someone') ?></strong> <?= e(action_label($a['action'])) ?></span><span class="muted small"><?= e(time_ago($a['created_at'])) ?></span></div><?php endforeach; ?>
      <p class="small"><a href="<?= e(url('/admin/audit')) ?>">Full audit log →</a></p></div>
    <?php endif; ?>
  </div>
</div>
