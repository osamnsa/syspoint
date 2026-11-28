<h1>Audit log</h1><p class="muted">The latest 200 sensitive actions.</p>
<div class="card scroll"><table><thead><tr><th>When</th><th>Who</th><th>Action</th><th>Target</th><th>Detail</th><th>IP</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['email'] ?? '—') ?></td><td><?= e($r['action']) ?></td><td><?= e($r['target'] ?? '') ?></td><td><?= e($r['detail'] ?? '') ?></td><td><?= e($r['ip']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
