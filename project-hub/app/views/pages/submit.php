<h1>Register your project topic</h1>
<p class="muted">Your topic is checked against the archive as you type. It is indexed, and appears in search, only after a reviewer approves it. It is compared only with topics at your level.</p>
<form method="post" id="submit-form"><?= csrf_field() ?>
  <section class="card">
    <?php $selectedDept = $form['department_id'] ?? null; require dirname(__DIR__) . '/_hier.php'; ?>
    <label>Topic / title<input name="title" id="title" required minlength="10" maxlength="300" value="<?= e($form['title'] ?? '') ?>"></label>
    <label>Short description<textarea name="abstract" id="abstract" rows="5" required minlength="40" maxlength="4000" placeholder="What will you build or investigate, for whom, and how?"><?= e($form['abstract'] ?? '') ?></textarea></label>
    <label>Keywords (comma separated)<input name="keywords" id="keywords" maxlength="400" value="<?= e($form['keywords'] ?? '') ?>"></label>
    <label>Compare against<select id="scope"><option value="department">My department</option><option value="faculty">My faculty</option><option value="institution" selected>My whole institution</option><option value="all">Every institution</option></select></label>
  </section>
  <section class="card" id="check" hidden aria-live="polite"></section>
  <?php if (llm_enabled()): ?><p class="small muted"><button type="button" class="btn ghost small" id="deep">🤖 Check deeper with AI</button> Catches reworded repeats the quick check can miss. Sends your topic text (not your name) to Anthropic's Claude for analysis. It also runs when you submit.</p><?php endif; ?>
  <?php if ($needNote): ?><section class="card"><label>This is very close to an existing topic. How is yours different?
    <textarea name="similarity_note" rows="4" minlength="40" maxlength="1000" required><?= e($form['similarity_note'] ?? '') ?></textarea></label></section>
  <?php else: ?><input type="hidden" name="similarity_note" value="<?= e($form['similarity_note'] ?? '') ?>"><?php endif; ?>
  <section class="card"><div class="grid3">
    <label>Author<input name="author" required maxlength="150" value="<?= e($form['author'] ?? '') ?>"></label>
    <label>Supervisor<input name="supervisor" maxlength="150" value="<?= e($form['supervisor'] ?? '') ?>"></label>
    <label>Year<input name="year" type="number" min="1980" max="<?= (int) date('Y') + 1 ?>" value="<?= e((string) ($form['year'] ?? '')) ?>"></label>
    <?php if ($user['role'] === 'student'): ?><label>Level<input value="<?= e(level_label($user['level'])) ?>" disabled><input type="hidden" name="level" value="<?= e((string) $user['level']) ?>"></label>
    <?php else: ?><label>Level<select name="level" required><?php foreach ($levels as $l): ?><option value="<?= e($l) ?>" <?= ($form['level'] ?? '') === $l ? 'selected' : '' ?>><?= e(level_label($l)) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <label>Project status<select name="work_status"><option value="ongoing">Ongoing</option><option value="completed" <?= ($form['work_status'] ?? '') === 'completed' ? 'selected' : '' ?>>Already completed</option></select></label>
  </div></section>
  <button class="btn" data-confirm="Submit this topic for review?" data-confirm-button="Submit">Submit for review</button>
</form>
<div id="check-config" data-url="<?= e(url('/api/check')) ?>" data-csrf="<?= e(csrf_token()) ?>" data-topic="<?= e(url('/topic/')) ?>" data-ai="<?= llm_enabled() ? '1' : '' ?>" hidden></div>
