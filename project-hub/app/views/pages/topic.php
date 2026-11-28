<?php if (!empty($otherLevel)): ?><p class="notice small">This is a <strong><?= e(level_short($t['level'])) ?></strong> topic, outside your own level. You are reading it for reference.</p><?php endif; ?>
<article class="card">
  <div class="muted small"><?= e($t['iname']) ?> › <?= e($t['fname']) ?> › <?= e($t['dname']) ?></div>
  <h1><?= e($t['title']) ?></h1>
  <p class="tags"><?= badge($t['review_status']) ?> <?= badge($t['work_status']) ?></p>
  <p><strong><?= e($t['author']) ?></strong><?= $t['supervisor'] ? ' · supervised by ' . e($t['supervisor']) : '' ?><?= $t['year'] ? ' · ' . (int) $t['year'] : '' ?><?= $t['level'] ? ' · ' . e(level_short($t['level'])) : '' ?></p>
  <?php if ($t['abstract']): ?><h2>Abstract</h2><p class="pre"><?= e($t['abstract']) ?></p><?php endif; ?>
  <?php if ($t['keywords']): ?><p class="muted">Keywords: <?= e($t['keywords']) ?></p><?php endif; ?>
  <?php if ($t['review_status'] === 'rejected' && $t['review_note']): ?><p class="notice err"><strong><?= e(REJECT_CATEGORIES[$t['reject_category'] ?? 'other'] ?? 'Not indexed') ?>.</strong> <?= e($t['review_note']) ?></p><?php endif; ?>
  <?php if ($reviewer && $t['similarity_note']): ?><p class="notice"><strong>Student says this is different because:</strong> <?= e($t['similarity_note']) ?></p><?php endif; ?>
</article>

<?php if ($t['review_status'] === 'approved'): ?>
<section class="card"><h2>Finished work</h2>
  <?php if ($t['file_key']): ?>
    <p><?= badge_file($t['file_status']) ?></p>
    <?php if ($owner || $reviewer): ?>
      <p class="muted small"><?= e($t['file_name']) ?> · <?= number_format($t['file_size'] / 1048576, 1) ?> MB</p>
      <?php if ($t['file_status'] === 'rejected' && $t['file_review_note']): ?><p class="notice err"><?= e($t['file_review_note']) ?></p><?php endif; ?>
      <?php if ($reviewer && $canOpenFile): ?><a class="btn ghost" href="<?= e(url('/topic/' . $t['id'] . '/file')) ?>">Open file to check</a><?php endif; ?>
    <?php elseif ($t['file_status'] === 'approved'): ?>
      <p class="muted">The finished work is archived with this topic and is not available for download. Everyone reads the abstract here.</p>
    <?php endif; ?>
  <?php if ($owner && $t['file_status'] === 'approved'): ?>
    <div class="copybox">
      <?php if ($grant): ?>
        <p><strong>Your copy is ready.</strong> <a class="btn small" href="<?= e(url('/topic/' . $t['id'] . '/file')) ?>">Download my file</a>
          <span class="muted small">valid until <?= e(substr($grant['expires_at'], 0, 16)) ?> · <?= (int) $grant['downloads_left'] ?> download<?= (int) $grant['downloads_left'] === 1 ? '' : 's' ?> left</span></p>
      <?php elseif ($copy && $copy['status'] === 'pending'): ?>
        <p class="muted">Your request for a copy is waiting for an admin (sent <?= e(time_ago($copy['created_at'])) ?>).</p>
      <?php else: ?>
        <?php if ($copy && $copy['status'] === 'denied'): ?><p class="notice err small"><strong>Your last request was declined.</strong> <?= e($copy['decision_note'] ?? '') ?></p><?php endif; ?>
        <p class="muted small">Lost your copy? The archive does not hand out files, but you can ask an admin for a temporary download link.</p>
        <form method="post" action="<?= e(url('/topic/' . $t['id'] . '/request-copy')) ?>"><?= csrf_field() ?><input type="hidden" name="note" value="">
          <button class="btn ghost small" data-needs-reason data-reason-neutral data-reason-title="Request a copy of your file" data-reason-text="Tell the admin why you need it. If approved, a link appears on your dashboard." data-reason-button="Send request">Request a copy</button></form>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <?php else: ?><p class="muted">No finished work has been archived yet.</p><?php endif; ?>
  <?php if ($owner || $reviewer): ?>
  <form method="post" action="<?= e(url('/topic/' . $t['id'] . '/upload')) ?>" enctype="multipart/form-data" class="uploader"><?= csrf_field() ?>
    <label><?= $t['file_key'] ? 'Replace the file' : 'Upload the finished work' ?> (PDF, DOC or DOCX, up to <?= intdiv(config()['app']['max_upload'], 1048576) ?> MB)
      <input type="file" name="file" accept=".pdf,.doc,.docx" required></label>
    <button class="btn" data-confirm="Upload this file? A reviewer will check it before it is archived." data-confirm-button="Upload">Upload</button>
  </form><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($similar): ?><section class="card"><h2>Related topics</h2>
  <?php foreach ($similar as $s): ?>
  <div class="sim"><a href="<?= e(url('/topic/' . $s['id'])) ?>"><?= e($s['title']) ?></a> <?= badge($s['band']) ?><?= $s['review_status'] === 'pending' ? ' ' . badge('pending') : '' ?>
    <div class="muted small">Same words <?= (int) round($s['wording'] * 100) ?>% · same meaning <?= (int) round($s['meaning'] * 100) ?>% · <?= e($s['dname']) ?>, <?= e($s['iname']) ?></div></div>
  <?php endforeach; ?></section><?php endif; ?>

<?php if ($owner && $t['review_status'] !== 'approved'): ?>
<form method="post" action="<?= e(url('/topic/' . $t['id'] . '/delete')) ?>" data-confirm="Withdraw this submission? This cannot be undone." data-confirm-button="Withdraw" data-danger><?= csrf_field() ?><button class="btn danger ghost">Withdraw submission</button></form>
<?php endif; ?>
<?php if ($user && in_array($user['role'], ['inst_admin', 'super_admin'], true) && can_review($user, $t)): ?>
<form method="post" action="<?= e(url('/topic/' . $t['id'] . '/delete')) ?>" data-confirm="Permanently delete this topic and its file?" data-confirm-button="Delete" data-danger><?= csrf_field() ?><button class="btn danger ghost">Delete topic</button></form>
<?php endif; ?>
