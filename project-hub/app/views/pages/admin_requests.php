<h1>Copy requests</h1>
<p class="muted">Students cannot download archived projects. When an author has lost their own file they ask here. Approving puts a download link on their dashboard for <?= (int) COPY_LINK_DAYS ?> days and <?= (int) COPY_MAX_DOWNLOADS ?> downloads; every use is logged.</p>
<?php foreach ($rows as $r): ?>
<article class="card">
  <strong><?= e($r['student']) ?></strong> <span class="muted small">· <?= e($r['email']) ?> · <?= e(level_short($r['level'])) ?> · <?= e($r['dname']) ?>, <?= e($r['iname']) ?> · <?= e(time_ago($r['created_at'])) ?></span>
  <p><a href="<?= e(url('/topic/' . $r['topic_id'])) ?>"><?= e($r['title']) ?></a> <span class="muted small">(<?= e($r['file_name']) ?>)</span></p>
  <p class="pre">“<?= e($r['reason']) ?>”</p>
  <form method="post" action="<?= e(url('/admin/requests/' . $r['id'])) ?>" class="actions"><?= csrf_field() ?><input type="hidden" name="note" value="">
    <button class="btn" name="decision" value="approve" data-confirm="Give <?= e($r['student']) ?> a temporary download link?" data-confirm-button="Approve">Approve</button>
    <button class="btn danger ghost" name="decision" value="deny" data-needs-reason data-reason-title="Why decline this request?" data-reason-text="The student will see this." data-reason-button="Decline">Decline…</button></form>
</article>
<?php endforeach; ?>
<?php if (!$rows): ?><div class="card muted">No requests waiting.</div><?php endif; ?>
