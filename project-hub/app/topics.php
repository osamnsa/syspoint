<?php
/** Topics: retrieval, duplicate checks, submission, review and file storage. */
declare(strict_types=1);

const TOPIC_SELECT = 'SELECT t.*, d.name AS dname, f.id AS fid, f.name AS fname, i.id AS iid, i.name AS iname
    FROM topics t JOIN departments d ON d.id = t.department_id
    JOIN faculties f ON f.id = d.faculty_id JOIN institutions i ON i.id = f.institution_id';

function dept_context(int $deptId): ?array
{
    $st = db()->prepare('SELECT d.id AS did, f.id AS fid, i.id AS iid FROM departments d
        JOIN faculties f ON f.id = d.faculty_id JOIN institutions i ON i.id = f.institution_id WHERE d.id = ?');
    $st->execute([$deptId]);
    return $st->fetch() ?: null;
}

function topic_get(int $id): ?array
{
    $st = db()->prepare(TOPIC_SELECT . ' WHERE t.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** SQL fragment limiting rows to a scope around a department. */
function scope_sql(array $ctx, string $scope): array
{
    return match ($scope) {
        'department' => [' AND d.id = ?', [$ctx['did']]],
        'faculty' => [' AND f.id = ?', [$ctx['fid']]],
        'institution' => [' AND i.id = ?', [$ctx['iid']]],
        default => ['', []],      // 'all': every institution
    };
}

/**
 * Fetch a few hundred plausible rows with FULLTEXT (query expanded to synonyms),
 * plus the department's latest rows so typos still get compared.
 * $statuses: which review statuses to include (students only ever see 'approved').
 */
function topic_candidates(string $text, array $ctx, string $scope, array $statuses, ?int $excludeId = null, array $extraTerms = [], ?string $level = null): array
{
    [$sw, $sp] = scope_sql($ctx, $scope);
    // Topics are only ever compared within a level: a Master's topic and an OND topic may legitimately be similar.
    if ($level !== null && isset(LEVELS[$level])) $sw .= ' AND t.level = ' . db()->quote($level);
    $in = implode(',', array_fill(0, count($statuses), '?'));
    $ex = $excludeId ? ' AND t.id <> ' . (int) $excludeId : '';
    $rows = [];

    $ft = sim_fulltext_query($text, $extraTerms);
    if ($ft !== '') {
        $st = db()->prepare(TOPIC_SELECT . " WHERE MATCH(t.title, t.keywords, t.abstract) AGAINST (? IN BOOLEAN MODE)
            AND t.review_status IN ($in) $sw $ex ORDER BY MATCH(t.title, t.keywords, t.abstract) AGAINST (? IN BOOLEAN MODE) DESC LIMIT 200");
        $st->execute(array_merge([$ft], $statuses, $sp, [$ft]));
        foreach ($st->fetchAll() as $r) $rows[$r['id']] = $r;
    }
    $lvOnly = ($level !== null && isset(LEVELS[$level])) ? ' AND t.level = ' . db()->quote($level) : '';
    $st = db()->prepare(TOPIC_SELECT . " WHERE t.review_status IN ($in) AND d.id = ? $lvOnly $ex ORDER BY t.id DESC LIMIT 100");
    $st->execute(array_merge($statuses, [$ctx['did']]));
    foreach ($st->fetchAll() as $r) $rows[$r['id']] ??= $r;
    return array_values($rows);
}

/** What a student is allowed to see about a match (no pending work of other people). */
function match_public(array $m): array
{
    return array_intersect_key($m, array_flip(['id', 'title', 'author', 'year', 'level', 'dname', 'fname', 'iname', 'wording', 'meaning', 'score', 'band', 'work_status', 'ai_verdict', 'ai_reason']));
}

/**
 * Full duplicate verdict for a proposed topic.
 * 'approved' = matches in the archive (shown to the student);
 * 'pending_conflict' = a similar topic is waiting for review (existence only, never details).
 */
function topic_check(array $q, int $deptId, string $scope = 'institution', bool $deep = false, ?string $level = null): array
{
    $level ??= isset(LEVELS[$q['level'] ?? '']) ? $q['level'] : null;
    $ctx = dept_context($deptId);
    if (!$ctx) return ['approved' => [], 'pending_conflict' => false, 'exact' => null, 'ai' => false];
    $text = sim_doc($q);

    // Fast local pass always runs. With $deep, the LLM widens retrieval (paraphrase vocabulary) and judges the closest few.
    $extra = ($deep && llm_enabled()) ? (llm_expand($q) ?? []) : [];
    $ranked = sim_rank($q, topic_candidates($text, $ctx, $scope, ['approved'], null, $extra, $level), 12, $extra ? 0.03 : 0.2);
    $ai = false;
    if ($deep && llm_enabled() && $ranked && ($verdicts = llm_judge($q, $ranked))) {
        $ranked = llm_apply($ranked, $verdicts);
        $ai = true;
    }
    $approved = array_slice(array_values(array_filter($ranked, static fn($m) => $m['score'] >= 0.2)), 0, 8);
    $exact = null;
    $st = db()->prepare("SELECT t.id, t.title FROM topics t WHERE t.fingerprint = ? AND t.department_id = ? AND (? IS NULL OR t.level = ?) AND t.review_status IN ('approved','pending') LIMIT 1");
    $st->execute([sim_fingerprint((string) $q['title']), $deptId, $level, $level]);
    if ($row = $st->fetch()) $exact = $row;

    $pending = sim_rank($q, array_filter(topic_candidates($text, $ctx, 'institution', ['pending'], null, [], $level), static fn($r) => $r['review_status'] === 'pending'), 1, SIM_HIGH);
    return ['approved' => $approved, 'pending_conflict' => (bool) $pending, 'exact' => $exact, 'ai' => $ai];
}

function topic_create(array $d, int $userId, ?array $top): int
{
    db()->prepare('INSERT INTO topics (department_id, title, abstract, keywords, author, supervisor, year, level, fingerprint,
        similarity_note, top_match_id, top_match_score, work_status, submitted_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$d['department_id'], $d['title'], $d['abstract'] ?: null, $d['keywords'] ?: null, $d['author'], $d['supervisor'] ?: null,
            $d['year'], $d['level'], sim_fingerprint($d['title']), $d['similarity_note'] ?: null,
            $top['id'] ?? null, $top['score'] ?? null, $d['work_status'], $userId]);
    return (int) db()->lastInsertId();
}

// ---------- review ----------
function can_review(array $u, array $t): bool
{
    return match ($u['role']) {
        'super_admin' => true,
        'inst_admin' => (int) $u['institution_id'] === (int) $t['iid'],
        'reviewer' => (int) $u['department_id'] === (int) $t['department_id'],
        default => false,
    };
}

const REJECT_CATEGORIES = ['duplicate' => 'Too similar to an indexed topic', 'unclear' => 'Too vague or incomplete', 'level' => 'Not suitable for this level', 'other' => 'Other'];

function topic_decide(int $id, string $decision, string $note, array $reviewer, ?string $category = null): void
{
    $new = $decision === 'approve' ? 'approved' : 'rejected';
    $cat = ($new === 'rejected' && isset(REJECT_CATEGORIES[$category])) ? $category : null;
    db()->prepare("UPDATE topics SET review_status = ?, review_note = ?, reject_category = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND review_status = 'pending'")
        ->execute([$new, $note ?: null, $cat, $reviewer['id'], $id]);
    audit("topic_$new", "topic:$id", ($cat ? "[$cat] " : '') . $note);
}

function file_decide(int $id, string $decision, string $note, array $reviewer): void
{
    $new = $decision === 'approve' ? 'approved' : 'rejected';
    db()->prepare("UPDATE topics SET file_status = ?, file_review_note = ?, work_status = IF(? = 'approved','completed',work_status) WHERE id = ? AND file_status = 'pending'")
        ->execute([$new, $note ?: null, $new, $id]);
    audit("file_$new", "topic:$id", $note);
}

/** Pending topics and files inside the reviewer's authority. */
function review_queue(array $u): array
{
    [$w, $p] = match ($u['role']) {
        'super_admin' => ['', []],
        'inst_admin' => [' AND i.id = ?', [$u['institution_id']]],
        default => [' AND d.id = ?', [$u['department_id']]],
    };
    $q = static function (string $cond) use ($w, $p): array {
        $st = db()->prepare(TOPIC_SELECT . " WHERE $cond $w ORDER BY t.created_at");
        $st->execute($p);
        return $st->fetchAll();
    };
    return ['topics' => $q("t.review_status = 'pending'"), 'files' => $q("t.review_status = 'approved' AND t.file_status = 'pending'")];
}

// ---------- archive listing ----------
/** WHERE fragment + params for the archive filters (always approved topics only). */
function archive_filter_sql(array $f): array
{
    $w = " WHERE t.review_status = 'approved'";
    $p = [];
    foreach (['institution' => 'i.id', 'faculty' => 'f.id', 'department' => 'd.id', 'year' => 't.year', 'work_status' => 't.work_status', 'level' => 't.level'] as $k => $col) {
        if (!empty($f[$k])) { $w .= " AND $col = ?"; $p[] = $f[$k]; }
    }
    return [$w, $p];
}

function archive_list(array $f, int $page, int $per = 10): array
{
    [$w, $p] = archive_filter_sql($f);
    $count = db()->prepare('SELECT COUNT(*) FROM topics t JOIN departments d ON d.id = t.department_id JOIN faculties f ON f.id = d.faculty_id
        JOIN institutions i ON i.id = f.institution_id' . $w);
    $count->execute($p);
    $total = (int) $count->fetchColumn();
    $st = db()->prepare(TOPIC_SELECT . $w . ' ORDER BY t.reviewed_at DESC, t.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
    $st->execute($p);
    return ['rows' => $st->fetchAll(), 'total' => $total, 'pages' => max(1, (int) ceil($total / $per))];
}

/**
 * The search engine. Retrieval is FULLTEXT over title/keywords/abstract plus plain substring hits; with $semantic,
 * the LLM first adds other ways of phrasing the query so reworded topics are found too. Ranking is local (TF-IDF + concepts).
 * @return array{rows: array[], semantic: bool, terms: string[]}
 */
function archive_search(string $q, array $f, bool $semantic = false): array
{
    [$w, $p] = archive_filter_sql($f);
    $extra = $semantic ? (llm_expand(['title' => $q, 'abstract' => '', 'keywords' => '']) ?? []) : [];
    $ft = sim_fulltext_query($q, $extra);
    $rows = [];
    if ($ft !== '') {
        $st = db()->prepare(TOPIC_SELECT . $w . ' AND MATCH(t.title, t.keywords, t.abstract) AGAINST (? IN BOOLEAN MODE) LIMIT 400');
        $st->execute(array_merge($p, [$ft]));
        $rows = $st->fetchAll();
    }
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $st = db()->prepare(TOPIC_SELECT . $w . ' AND (t.title LIKE ? OR t.keywords LIKE ? OR t.author LIKE ?) LIMIT 100');
    $st->execute(array_merge($p, [$like, $like, $like]));
    $byId = [];
    foreach (array_merge($rows, $st->fetchAll()) as $r) $byId[$r['id']] = $r;
    $ranked = sim_rank(['title' => $q, 'abstract' => '', 'keywords' => ''], array_values($byId), 300, $extra ? 0.03 : 0.1);
    $seen = array_column($ranked, 'id');
    foreach ($byId as $r) if (!in_array($r['id'], $seen, true)) $ranked[] = $r + ['score' => 0, 'band' => 'low'];
    return ['rows' => $ranked, 'semantic' => (bool) $extra, 'terms' => sim_tokens($q)];
}

/** Type-ahead: indexed titles whose words start with what has been typed. */
function archive_suggest(string $q, int $limit = 6, ?string $level = null): array
{
    $lv = ($level !== null && isset(LEVELS[$level])) ? ' AND t.level = ' . db()->quote($level) : '';
    $tokens = array_values(array_filter(sim_tokens($q), static fn($t) => strlen($t) >= 2));
    if (!$tokens) return [];
    $long = array_filter($tokens, static fn($t) => strlen($t) >= 3);
    if ($long) {
        $bool = implode(' ', array_map(static fn($t) => '+' . $t . '*', $long));
        $st = db()->prepare("SELECT t.id, t.title FROM topics t WHERE t.review_status = 'approved'$lv AND MATCH(t.title, t.keywords, t.abstract) AGAINST (? IN BOOLEAN MODE) LIMIT $limit");
        $st->execute([$bool]);
    } else {
        $st = db()->prepare("SELECT t.id, t.title FROM topics t WHERE t.review_status = 'approved'$lv AND t.title LIKE ? LIMIT $limit");
        $st->execute([addcslashes($tokens[0], '%_\\') . '%']);
    }
    return $st->fetchAll();
}

/** Index coverage, Search-Console style: what is indexed, pending or not indexed (and why), per department and over time. */
function index_coverage(array $u): array
{
    $w = $u['role'] === 'super_admin' ? '' : ' AND i.id = ' . (int) $u['institution_id'];
    $q = static function (string $sql, array $p = []): array { $st = db()->prepare($sql); $st->execute($p); return $st->fetchAll(); };
    $from = 'FROM topics t JOIN departments d ON d.id = t.department_id JOIN faculties f ON f.id = d.faculty_id JOIN institutions i ON i.id = f.institution_id';
    $c = ['totals' => $q("SELECT SUM(t.review_status = 'approved') indexed, SUM(t.review_status = 'pending') pending, SUM(t.review_status = 'rejected') rejected,
            SUM(t.file_status = 'approved') files, SUM(t.file_status = 'pending') files_pending $from WHERE 1=1 $w")[0]];
    $c['reasons'] = $q("SELECT COALESCE(t.reject_category, 'other') cat, COUNT(*) n $from WHERE t.review_status = 'rejected' $w GROUP BY cat ORDER BY n DESC");
    $c['monthly'] = $q("SELECT DATE_FORMAT(t.reviewed_at, '%Y-%m') m, COUNT(*) n $from WHERE t.review_status = 'approved' AND t.reviewed_at > (NOW() - INTERVAL 12 MONTH) $w GROUP BY m ORDER BY m");
    $c['depts'] = $q("SELECT d.name dname, i.name iname, SUM(t.review_status = 'approved') indexed, SUM(t.review_status = 'pending') pending, SUM(t.review_status = 'rejected') rejected,
            MIN(IF(t.review_status = 'pending', t.created_at, NULL)) oldest FROM departments d JOIN faculties f ON f.id = d.faculty_id JOIN institutions i ON i.id = f.institution_id
            LEFT JOIN topics t ON t.department_id = d.id WHERE 1=1 $w GROUP BY d.id ORDER BY indexed DESC, d.name LIMIT 60");
    $c['stale'] = $q("SELECT t.id, t.title, t.created_at, d.name dname $from WHERE t.review_status = 'pending' AND t.created_at < (NOW() - INTERVAL 7 DAY) $w ORDER BY t.created_at LIMIT 10");
    return $c;
}

function archive_stats(?string $level = null): array
{
    $lv = ($level !== null && isset(LEVELS[$level])) ? ' AND level = ' . db()->quote($level) : '';
    return db()->query("SELECT COUNT(*) AS topics, COALESCE(SUM(file_status = 'approved'), 0) AS files,
        COUNT(DISTINCT (SELECT f.institution_id FROM departments d JOIN faculties f ON f.id = d.faculty_id WHERE d.id = department_id)) AS institutions FROM topics WHERE review_status = 'approved'$lv")->fetch();
}

// ---------- files ----------
const ALLOWED_FILES = ['pdf', 'doc', 'docx'];

/** Validates an uploaded file by extension, real MIME type AND magic bytes. Returns [ext|null, error|null]. */
function file_validate(array $f): array
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, 'Choose a file to upload.'];
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, $f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE ? 'That file is too large.' : 'The upload failed. Try again.'];
    if ($f['size'] > config()['app']['max_upload'] || $f['size'] < 100) return [null, 'The file must be between 100 bytes and ' . intdiv(config()['app']['max_upload'], 1048576) . ' MB.'];
    if (PHP_SAPI !== 'cli' && !is_uploaded_file($f['tmp_name'])) return [null, 'Invalid upload.'];

    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_FILES, true)) return [null, 'Only PDF, DOC or DOCX files are accepted.'];

    $head = (string) file_get_contents($f['tmp_name'], false, null, 0, 8);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ok = match ($ext) {
        'pdf' => str_starts_with($head, '%PDF-') && $mime === 'application/pdf',
        'doc' => str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") && in_array($mime, ['application/msword', 'application/x-ole-storage', 'application/CDFV2'], true),
        'docx' => str_starts_with($head, "PK\x03\x04") && in_array($mime, ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'], true) && docx_has_document($f['tmp_name']),
    };
    return $ok ? [$ext, null] : [null, 'That file does not look like a real ' . strtoupper($ext) . ' document.'];
}

function docx_has_document(string $path): bool
{
    $z = new ZipArchive();
    if ($z->open($path) !== true) return false;
    $ok = $z->locateName('word/document.xml') !== false;
    $z->close();
    return $ok;
}

function storage_path(string $key): string
{
    return rtrim(config()['app']['storage'], '/') . '/' . substr($key, 0, 2) . '/' . $key;
}

/** Moves a validated upload into storage under a random name. Returns metadata for the topics row. */
function file_store(array $f, string $ext): array
{
    $key = bin2hex(random_bytes(16));
    $dest = storage_path($key);
    if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0750, true) && !is_dir(dirname($dest))) throw new RuntimeException('Storage is not writable.');
    $moved = PHP_SAPI === 'cli' ? copy($f['tmp_name'], $dest) : move_uploaded_file($f['tmp_name'], $dest);
    if (!$moved) throw new RuntimeException('Could not store the file.');
    chmod($dest, 0640);
    $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', pathinfo((string) $f['name'], PATHINFO_FILENAME));
    return ['key' => $key, 'sha' => hash_file('sha256', $dest), 'size' => (int) filesize($dest),
        'name' => mb_substr(trim($name, ' ._') ?: 'project', 0, 120) . '.' . $ext];
}

function file_attach(int $topicId, array $meta): void
{
    $st = db()->prepare('SELECT file_key FROM topics WHERE id = ?');
    $st->execute([$topicId]);
    $old = $st->fetchColumn();
    db()->prepare("UPDATE topics SET file_key = ?, file_sha256 = ?, file_size = ?, file_name = ?, file_status = 'pending', file_review_note = NULL WHERE id = ?")
        ->execute([$meta['key'], $meta['sha'], $meta['size'], $meta['name'], $topicId]);
    if ($old && is_file(storage_path((string) $old))) @unlink(storage_path((string) $old));
}

/** Another topic already holds a byte-identical file? */
function file_duplicate_of(string $sha, int $exceptTopicId): ?array
{
    $st = db()->prepare("SELECT id, title FROM topics WHERE file_sha256 = ? AND id <> ? AND file_status IN ('pending','approved') LIMIT 1");
    $st->execute([$sha, $exceptTopicId]);
    return $st->fetch() ?: null;
}

function can_download(array $u, array $t): bool
{
    if ($t['file_status'] !== 'approved' && !($t['file_key'] && (can_review($u, $t) || (int) $t['submitted_by'] === (int) $u['id']))) return false;
    if (!$t['file_key']) return false;
    $lvl = viewer_level($u);                       // a student can only download work at their own level (or their own work)
    if ($lvl !== null && $lvl !== $t['level'] && (int) $t['submitted_by'] !== (int) $u['id']) return false;
    if ($u['role'] === 'super_admin' || (int) $t['submitted_by'] === (int) $u['id']) return true;
    return config()['app']['cross_institution_downloads'] || (int) $u['institution_id'] === (int) $t['iid'];
}

function topic_delete(array $t): void
{
    if ($t['file_key'] && is_file(storage_path($t['file_key']))) @unlink(storage_path($t['file_key']));
    db()->prepare('DELETE FROM topics WHERE id = ?')->execute([$t['id']]);
    audit('topic_deleted', 'topic:' . $t['id'], $t['title']);
}
