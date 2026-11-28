<h1>Find a fresh topic</h1>
<p class="muted">Ideas for your department, checked against all <?= (int) $archive['topics'] ?> indexed topics so you don't pick something that's already been done.</p>
<?php if (!$enabled): ?>
  <div class="card notice">Topic ideas use the AI service, which hasn't been switched on for this site yet. Ask your administrator. In the meantime, <a href="<?= e(url('/search')) ?>">search the archive</a> to see what exists.</div>
<?php elseif (!$levels): ?>
  <div class="card">You already have a project at every level, so there is nothing to find a topic for.</div>
<?php else: ?>
<form class="card" id="ideas-form" data-url="<?= e(url('/api/ideas')) ?>" data-csrf="<?= e(csrf_token()) ?>" data-submit="<?= e(url('/submit')) ?>" data-topic="<?= e(url('/topic/')) ?>">
  <label>For which project?<select name="level" id="idea-level"><?php foreach ($levels as $l): ?><option value="<?= e($l) ?>" <?= $want === $l ? 'selected' : '' ?>><?= e(level_label($l)) ?></option><?php endforeach; ?></select></label>
  <label>What are you interested in? <span class="muted small">(optional)</span><textarea id="idea-interests" rows="3" maxlength="300" placeholder="e.g. farming, hospitals, mobile payments, renewable energy, teaching mathematics"></textarea></label>
  <p><button class="btn" id="idea-go">Suggest fresh topics</button> <span class="muted small">Sends your interests (not your name) to Anthropic's Claude. About 10 to 20 seconds.</span></p>
</form>
<div id="idea-out" aria-live="polite"></div>
<?php endif; ?>
