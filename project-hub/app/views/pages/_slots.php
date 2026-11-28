<?php /** @var array $slots  level => ['level'=>code, 'topic'=>?row]. One card per level the institution offers. */ ?>
<div class="slots">
<?php foreach ($slots as $lv => $sl): $t = $sl['topic']; ?>
  <article class="card slot <?= $t ? 'is-' . e($t['review_status']) : 'is-empty' ?>">
    <div class="slot-head"><span class="lvl"><?= e(level_short($lv)) ?> project<?= empty($sl['current']) ? ' · earlier level' : '' ?></span>
      <?php if (!$t): ?><span class="badge">Not started</span><?php else: ?><?= badge($t['review_status']) ?><?php endif; ?></div>

    <?php if (!$t): ?>
      <p class="muted">Your <?= e(level_short($lv)) ?> project isn't registered yet. You can have one.</p>
      <p class="actions"><a class="btn" href="<?= e(url('/ideas?level=' . $lv)) ?>">Find a fresh topic</a> <a class="btn ghost" href="<?= e(url('/submit?level=' . $lv)) ?>">I have a topic</a></p>

    <?php elseif ($t['review_status'] === 'pending'): ?>
      <a class="title" href="<?= e(url('/topic/' . $t['id'])) ?>"><?= e($t['title']) ?></a>
      <p class="muted small">Waiting for a reviewer to index it. Submitted <?= e(time_ago($t['created_at'])) ?>.</p>
      <form method="post" action="<?= e(url('/topic/' . $t['id'] . '/delete')) ?>" data-confirm="Withdraw this topic? You can then register a different one." data-confirm-button="Withdraw" data-danger><?= csrf_field() ?><button class="btn danger ghost small">Withdraw</button></form>

    <?php elseif ($t['review_status'] === 'approved'): ?>
      <a class="title" href="<?= e(url('/topic/' . $t['id'])) ?>"><?= e($t['title']) ?></a>
      <p class="small"><?= badge_file($t['file_status']) ?></p>
      <?php if (in_array($t['file_status'], ['none', 'rejected'], true)): ?><p class="actions"><a class="btn small" href="<?= e(url('/topic/' . $t['id'])) ?>">Upload finished work</a></p><?php endif; ?>

    <?php else: /* rejected */ ?>
      <a class="title" href="<?= e(url('/topic/' . $t['id'])) ?>"><?= e($t['title']) ?></a>
      <p class="notice err small"><strong><?= e(REJECT_CATEGORIES[$t['reject_category'] ?? 'other'] ?? 'Not indexed') ?>.</strong> <?= e($t['review_note'] ?? '') ?></p>
      <?php if (!empty($sl['current'])): ?><p class="actions"><a class="btn" href="<?= e(url('/ideas?level=' . $lv)) ?>">Find a fresh topic</a> <a class="btn ghost" href="<?= e(url('/submit?level=' . $lv)) ?>">Submit a new topic</a></p><?php endif; ?>
    <?php endif; ?>
  </article>
<?php endforeach; ?>
</div>
