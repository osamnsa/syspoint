<?php
declare(strict_types=1);

const LEVELS = ['ND', 'HND', 'BSc', 'PGD', 'MSc', 'PhD'];

function safe_next(?string $n): string { return ($n && $n[0] === '/' && !str_starts_with($n, '//') && !str_contains($n, '\\')) ? $n : '/'; }

/** Departments the user may submit to. */
function allowed_tree(array $u): array { return hierarchy_tree($u['role'] === 'super_admin' ? null : ((int) $u['institution_id'] ?: -1)); }

function dept_allowed(array $u, int $deptId): bool
{
    $inst = dept_institution($deptId);
    return $inst !== null && ($u['role'] === 'super_admin' || (int) $u['institution_id'] === $inst);
}

/** Cost cap for AI checks: 30 per user per hour. Returns false (use local scoring only) when exceeded. */
function deep_allowed(int $userId): bool
{
    if (!llm_enabled() || throttle_count("deep:$userId", 3600) >= 30) return false;
    throttle_hit("deep:$userId");
    return true;
}

function topic_visible_to(?array $u, array $t): bool
{
    if ($t['review_status'] === 'approved') return $u !== null || config()['app']['public_index'];
    return $u && ((int) $t['submitted_by'] === (int) $u['id'] || can_review($u, $t));
}

// ---------- public ----------
function page_home(): never
{
    $u = current_user();
    if ($u) { require_login(); render('dashboard', ['d' => dashboard_data($u)], 'Dashboard'); }
    $show = $u || config()['app']['public_index'];
    $recent = [];
    if ($show) $recent = db()->query(TOPIC_SELECT . " WHERE t.review_status = 'approved' ORDER BY t.reviewed_at DESC LIMIT 6")->fetchAll();
    render('home', ['stats' => archive_stats(), 'recent' => $recent, 'show' => $show, 'tree' => $show ? hierarchy_tree() : []], 'Home');
}

function page_register(): never
{
    if (current_user()) redirect('/');
    $form = [];
    if (is_post()) {
        csrf_check();
        throttle_or_abort('register:' . client_ip(), 5, 3600);
        $form = ['name' => post_str('name', 150), 'email' => strtolower(post_str('email', 190)), 'department_id' => post_int('department_id')];
        $pw = (string) ($_POST['password'] ?? '');
        $dept = $form['department_id'] ? dept_context($form['department_id']) : null;
        $err = null;
        if (mb_strlen($form['name']) < 3) $err = 'Enter your full name.';
        elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email address.';
        elseif (!$dept) $err = 'Choose your institution, faculty and department.';
        elseif ($pw !== ($_POST['password2'] ?? '')) $err = 'The two passwords do not match.';
        else $err = password_problem($pw, $form['email']);
        if (!$err) {
            $dom = db()->prepare('SELECT email_domain FROM institutions WHERE id = ?');
            $dom->execute([$dept['iid']]);
            $domain = (string) $dom->fetchColumn();
            if ($domain !== '' && !str_ends_with($form['email'], '@' . strtolower($domain))) $err = "This institution only accepts @$domain email addresses.";
        }
        if (!$err) {
            try {
                db()->prepare("INSERT INTO users (email, name, password_hash, role, institution_id, department_id) VALUES (?,?,?,'student',?,?)")
                    ->execute([$form['email'], $form['name'], hash_password($pw), $dept['iid'], $dept['did']]);
                $id = (int) db()->lastInsertId();
                audit('register', "user:$id", null, $id);
                establish_session($id);
                flash('success', 'Welcome to ' . config()['app']['name'] . '!');
                redirect('/');
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23000') throw $ex;
                $err = 'An account with that email already exists. Try logging in.';
            }
        }
        flash('error', $err);
    }
    render('register', ['form' => $form, 'tree' => hierarchy_tree()], 'Create account');
}

function page_login(): never
{
    if (current_user()) redirect('/');
    $email = '';
    if (is_post()) {
        csrf_check();
        $email = strtolower(post_str('email', 190));
        $r = attempt_login($email, (string) ($_POST['password'] ?? ''));
        if ($r['ok']) {
            $_SESSION['next'] = safe_next($_GET['next'] ?? null);
            redirect($r['twofa'] ? '/login/2fa' : $_SESSION['next']);
        }
        flash('error', $r['error']);
    }
    render('login', ['email' => $email], 'Log in');
}

function page_login_2fa(): never
{
    if (empty($_SESSION['pre2fa'])) redirect('/login');
    if (is_post()) {
        csrf_check();
        $next = $_SESSION['next'] ?? '/';
        $err = complete_2fa(post_str('code', 12));
        if (!$err) redirect(safe_next($next));
        flash('error', $err);
        if (empty($_SESSION['pre2fa'])) redirect('/login');
    }
    render('login_2fa', [], 'Two-factor code');
}

function do_logout(): never
{
    csrf_check();
    audit('logout');
    destroy_session();
    flash('info', 'You have been logged out.');
    redirect('/');
}

function page_account_2fa(): never
{
    $u = require_login(true);
    $err = null;
    if (is_post()) {
        csrf_check();
        $act = post_str('action', 10);
        if ($act === 'enable' && !$u['totp_enabled'] && !empty($_SESSION['totp_pending'])) {
            $step = totp_verify($_SESSION['totp_pending'], post_str('code', 12));
            if ($step === null) $err = 'That code is not right. Check the time on your phone and try again.';
            else {
                db()->prepare('UPDATE users SET totp_secret = ?, totp_enabled = 1, totp_last_step = ? WHERE id = ?')
                    ->execute([encrypt_str($_SESSION['totp_pending']), $step, $u['id']]);
                unset($_SESSION['totp_pending']);
                audit('2fa_enabled');
                flash('success', 'Two-factor authentication is on.');
                redirect('/account/2fa');
            }
        } elseif ($act === 'disable' && $u['totp_enabled']) {
            $secret = decrypt_str((string) $u['totp_secret']);
            if (is_staff($u)) $err = 'Staff accounts must keep two-factor authentication on.';
            elseif (!password_verify((string) ($_POST['password'] ?? ''), $u['password_hash']) || !$secret
                || totp_verify($secret, post_str('code', 12), $u['totp_last_step'] !== null ? (int) $u['totp_last_step'] : null) === null) $err = 'Password or code is wrong.';
            else {
                db()->prepare('UPDATE users SET totp_secret = NULL, totp_enabled = 0, totp_last_step = NULL WHERE id = ?')->execute([$u['id']]);
                audit('2fa_disabled');
                flash('success', 'Two-factor authentication is off.');
                redirect('/account/2fa');
            }
        }
        if ($err) flash('error', $err);
    }
    $secret = null;
    if (!$u['totp_enabled']) $secret = $_SESSION['totp_pending'] ??= totp_new_secret();
    render('account_2fa', ['secret' => $secret, 'uri' => $secret ? totp_uri($secret, $u['email']) : null], 'Two-factor authentication');
}

// ---------- archive ----------
function page_browse(): never
{
    $u = current_user();
    if (!$u && !config()['app']['public_index']) require_login();
    $f = [];
    foreach (['institution', 'faculty', 'department', 'year'] as $k) if (!empty($_GET[$k]) && ctype_digit((string) $_GET[$k])) $f[$k] = (int) $_GET[$k];
    if (in_array($_GET['work_status'] ?? '', ['ongoing', 'completed'], true)) $f['work_status'] = $_GET['work_status'];
    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 200);
    $page = max(1, (int) ($_GET['page'] ?? 1));
    if ($q !== '') {
        throttle_or_abort('search:' . ($u['id'] ?? client_ip()), 120, 3600);
        $rows = archive_search($q, $f);
        $res = ['rows' => $rows, 'total' => count($rows), 'pages' => 1];
    } else {
        $res = archive_list($f, $page);
    }
    render('browse', ['res' => $res, 'q' => $q, 'f' => $f, 'page' => $page, 'tree' => hierarchy_tree(),
        'links' => paginate_links($page, $res['pages'], $f + ['q' => $q])], 'Browse the archive');
}

function page_topic(int $id): never
{
    $u = current_user();
    $t = topic_get($id);
    if (!$t || !topic_visible_to($u, $t)) abort(404);
    $ctx = ['did' => (int) $t['department_id'], 'fid' => (int) $t['fid'], 'iid' => (int) $t['iid']];
    $reviewer = $u && can_review($u, $t);
    $similar = sim_rank($t, topic_candidates(sim_doc($t), $ctx, 'institution', $reviewer ? ['approved', 'pending'] : ['approved'], $id), 6, 0.3);
    render('topic', ['t' => $t, 'similar' => $similar, 'reviewer' => $reviewer, 'owner' => $u && (int) $t['submitted_by'] === (int) $u['id'],
        'canDownload' => $u && can_download($u, $t)], $t['title']);
}

// ---------- submitting ----------
function read_topic_form(array $u): array
{
    $year = post_int('year');
    return [
        'department_id' => post_int('department_id'), 'title' => post_str('title', 300), 'abstract' => post_str('abstract', 4000),
        'keywords' => post_str('keywords', 400), 'author' => post_str('author', 150) ?: $u['name'], 'supervisor' => post_str('supervisor', 150),
        'year' => ($year && $year >= 1980 && $year <= (int) date('Y') + 1) ? $year : null,
        'level' => in_array($_POST['level'] ?? '', LEVELS, true) ? $_POST['level'] : '',
        'work_status' => ($_POST['work_status'] ?? '') === 'completed' ? 'completed' : 'ongoing',
        'similarity_note' => post_str('similarity_note', 1000),
    ];
}

function page_submit(): never
{
    $u = require_login();
    $form = ['author' => $u['name'], 'department_id' => $u['department_id'], 'year' => (int) date('Y'), 'title' => mb_substr(trim((string) ($_GET['title'] ?? '')), 0, 300)];
    $needNote = false;
    if (is_post()) {
        csrf_check();
        throttle_or_abort('submit:' . $u['id'], 10, 3600);
        $form = read_topic_form($u);
        $err = null;
        if (!$form['department_id'] || !dept_allowed($u, $form['department_id'])) $err = 'Choose a department in your institution.';
        elseif (mb_strlen($form['title']) < 10) $err = 'Give the full topic title (at least 10 characters).';
        elseif (mb_strlen($form['abstract']) < 40) $err = 'Add a short description of what the project is about (at least 40 characters).';
        if (!$err) {
            $chk = topic_check($form, $form['department_id'], 'institution', deep_allowed((int) $u['id']));   // AI-assisted on every real submission (cost-capped)
            $top = $chk['approved'][0] ?? null;
            if ($chk['exact']) {
                audit('submit_blocked_exact', 'topic:' . $chk['exact']['id'], $form['title']);
                $err = 'A topic with the same title already exists in this department.';
            } elseif ($top && $top['band'] === 'high' && $form['similarity_note'] === '') {
                $needNote = true;
                $err = 'This is very close to “' . $top['title'] . '”. Explain below how your topic is different, or change it.';
            } elseif ($top && $top['band'] === 'high' && mb_strlen($form['similarity_note']) < 40) {
                $needNote = true;
                $err = 'Please explain in a bit more detail (at least 40 characters) how your topic differs.';
            }
        }
        if (!$err) {
            $id = topic_create($form, (int) $u['id'], $top ?? null);
            audit('topic_submitted', "topic:$id", $form['title']);
            flash('success', 'Submitted. It will appear in the archive once a reviewer approves it.');
            redirect('/my');
        }
        flash('error', $err);
    }
    render('submit', ['form' => $form, 'tree' => allowed_tree($u), 'levels' => LEVELS, 'needNote' => $needNote], 'Submit a topic');
}

function api_check(): never
{
    $u = current_user();
    if (!$u) json_out(['error' => 'login'], 401);
    csrf_check();
    throttle_or_abort('check:' . $u['id'], 200, 3600);
    $j = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($j)) json_out(['error' => 'bad request'], 400);
    $dept = isset($j['department_id']) && ctype_digit((string) $j['department_id']) ? (int) $j['department_id'] : 0;
    if (!$dept || !dept_allowed($u, $dept)) json_out(['matches' => [], 'pending_conflict' => false, 'exact' => null]);
    $q = ['title' => mb_substr((string) ($j['title'] ?? ''), 0, 300), 'abstract' => mb_substr((string) ($j['abstract'] ?? ''), 0, 4000), 'keywords' => mb_substr((string) ($j['keywords'] ?? ''), 0, 400)];
    if (mb_strlen($q['title']) < 6) json_out(['matches' => [], 'pending_conflict' => false, 'exact' => null]);
    $scope = in_array($j['scope'] ?? '', ['department', 'faculty', 'institution', 'all'], true) ? $j['scope'] : 'institution';
    $wantDeep = !empty($j['deep']) && llm_enabled();
    $deep = $wantDeep && deep_allowed((int) $u['id']);
    $r = topic_check($q, $dept, $scope, $deep);
    json_out(['matches' => array_map('match_public', $r['approved']), 'pending_conflict' => $r['pending_conflict'], 'ai' => $r['ai'], 'ai_limited' => $wantDeep && !$deep,
        'exact' => $r['exact'] ? ['title' => $r['exact']['title']] : null]);
}

function page_my(): never
{
    $u = require_login();
    $st = db()->prepare(TOPIC_SELECT . ' WHERE t.submitted_by = ? ORDER BY t.id DESC');
    $st->execute([$u['id']]);
    render('my', ['rows' => $st->fetchAll()], 'My topics');
}

function do_upload(int $id): never
{
    $u = require_login();
    csrf_check();
    $t = topic_get($id);
    if (!$t || !topic_visible_to($u, $t) || ((int) $t['submitted_by'] !== (int) $u['id'] && !can_review($u, $t))) abort(404);
    if ($t['review_status'] !== 'approved') { flash('error', 'You can upload the finished work once the topic is approved.'); redirect("/topic/$id"); }
    throttle_or_abort('upload:' . $u['id'], 10, 3600);
    [$ext, $err] = file_validate($_FILES['file'] ?? []);
    if (!$err) {
        $meta = file_store($_FILES['file'], $ext);
        if ($dup = file_duplicate_of($meta['sha'], $id)) {
            @unlink(storage_path($meta['key']));
            audit('upload_blocked_duplicate', "topic:$id", 'identical to topic:' . $dup['id']);
            $err = 'This exact file is already in the archive. Submit your own work.';
        } else {
            file_attach($id, $meta);
            audit('file_uploaded', "topic:$id", $meta['name'] . ' ' . $meta['size'] . 'B');
            flash('success', 'Uploaded. A reviewer will check it before it becomes available.');
        }
    }
    if ($err) flash('error', $err);
    redirect("/topic/$id");
}

function do_download(int $id): never
{
    $u = require_login();
    $t = topic_get($id);
    if (!$t || !can_download($u, $t) || !is_file(storage_path((string) $t['file_key']))) abort(404);
    throttle_or_abort('download:' . $u['id'], 60, 3600);
    audit('file_downloaded', "topic:$id");
    $name = str_replace(['"', "\r", "\n"], '', (string) $t['file_name']);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('Content-Length: ' . filesize(storage_path($t['file_key'])));
    readfile(storage_path($t['file_key']));
    exit;
}

function do_delete(int $id): never
{
    $u = require_login();
    csrf_check();
    $t = topic_get($id);
    if (!$t) abort(404);
    $owner = (int) $t['submitted_by'] === (int) $u['id'] && $t['review_status'] !== 'approved';
    $admin = in_array($u['role'], ['inst_admin', 'super_admin'], true) && can_review($u, $t);
    if (!$owner && !$admin) abort(403);
    topic_delete($t);
    flash('success', 'Removed.');
    redirect($admin ? '/review' : '/my');
}

// ---------- review ----------
function page_review_queue(): never
{
    $u = require_role('reviewer', 'inst_admin', 'super_admin');
    render('review_queue', ['q' => review_queue($u)], 'Review queue');
}

function page_review_topic(int $id): never
{
    $u = require_role('reviewer', 'inst_admin', 'super_admin');
    $t = topic_get($id);
    if (!$t || !can_review($u, $t)) abort(404);
    $ctx = ['did' => (int) $t['department_id'], 'fid' => (int) $t['fid'], 'iid' => (int) $t['iid']];
    $extra = llm_expand($t) ?? [];
    $similar = sim_rank($t, topic_candidates(sim_doc($t), $ctx, 'all', ['approved', 'pending'], $id, $extra), 10, $extra ? 0.03 : 0.25);
    if ($similar && ($verdicts = llm_judge($t, $similar))) $similar = llm_apply($similar, $verdicts);
    $similar = array_slice(array_filter($similar, static fn($m) => $m['score'] >= 0.25), 0, 8);
    $self = (int) $t['submitted_by'] === (int) $u['id'];
    render('review_topic', ['t' => $t, 'similar' => $similar, 'self' => $self], 'Review: ' . $t['title']);
}

function do_review(int $id, string $what): never
{
    $u = require_role('reviewer', 'inst_admin', 'super_admin');
    csrf_check();
    $t = topic_get($id);
    if (!$t || !can_review($u, $t)) abort(404);
    if ((int) $t['submitted_by'] === (int) $u['id']) { flash('error', 'You cannot review your own submission. Ask another reviewer.'); redirect('/review'); }
    $dec = $_POST['decision'] ?? '';
    $note = post_str('note', 1000);
    if (!in_array($dec, ['approve', 'reject'], true)) abort(400);
    if ($dec === 'reject' && mb_strlen($note) < 10) { flash('error', 'Give the student a reason (at least 10 characters).'); redirect("/review/$id"); }
    if ($what === 'topic') {
        if ($t['review_status'] !== 'pending') { flash('info', 'That topic was already reviewed.'); redirect('/review'); }
        topic_decide($id, $dec, $note, $u);
    } else {
        if ($t['file_status'] !== 'pending') { flash('info', 'That file was already reviewed.'); redirect('/review'); }
        file_decide($id, $dec, $note, $u);
    }
    flash('success', $dec === 'approve' ? 'Approved.' : 'Rejected. The student can see your reason.');
    redirect('/review');
}

// ---------- admin ----------
function page_admin_structure(): never
{
    $u = require_role('inst_admin', 'super_admin');
    $tree = hierarchy_tree($u['role'] === 'super_admin' ? null : (int) $u['institution_id']);
    if (is_post()) {
        csrf_check();
        $kind = post_str('kind', 12);
        $name = post_str('name', 190);
        $parent = post_int('parent_id');
        try {
            if (mb_strlen($name) < 2) throw new InvalidArgumentException('Enter a name.');
            if ($kind === 'institution' && $u['role'] === 'super_admin') {
                $dom = strtolower(post_str('email_domain', 120));
                if ($dom !== '' && !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $dom)) throw new InvalidArgumentException('Enter the email domain like unn.edu.ng, without @.');
                db()->prepare('INSERT INTO institutions (name, short_name, email_domain) VALUES (?,?,?)')->execute([$name, post_str('short_name', 30) ?: null, $dom ?: null]);
            } elseif ($kind === 'faculty') {
                $iid = $u['role'] === 'super_admin' ? $parent : (int) $u['institution_id'];
                if (!$iid) throw new InvalidArgumentException('Choose an institution.');
                db()->prepare('INSERT INTO faculties (institution_id, name) VALUES (?,?)')->execute([$iid, $name]);
            } elseif ($kind === 'department') {
                $okFaculty = false;
                foreach ($tree as $i) foreach ($i['faculties'] as $f) if ($f['id'] === $parent) $okFaculty = true;
                if (!$okFaculty) throw new InvalidArgumentException('Choose a faculty.');
                db()->prepare('INSERT INTO departments (faculty_id, name) VALUES (?,?)')->execute([$parent, $name]);
            } else abort(400);
            audit("add_$kind", null, $name);
            flash('success', "Added $name.");
        } catch (InvalidArgumentException $ex) {
            flash('error', $ex->getMessage());
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') throw $ex;
            flash('error', 'That already exists.');
        }
        redirect('/admin/structure');
    }
    render('admin_structure', ['tree' => $tree], 'Institutions & departments');
}

function page_admin_users(): never
{
    $u = require_role('inst_admin', 'super_admin');
    if (is_post()) {
        csrf_check();
        $id = post_int('user_id');
        $err = $id ? user_update($u, $id, post_str('role', 20), post_int('department_id'), isset($_POST['active'])) : 'Unknown user.';
        flash($err ? 'error' : 'success', $err ?: 'User updated.');
        redirect('/admin/users');
    }
    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
    render('admin_users', ['users' => users_in_scope($u, $q), 'q' => $q, 'tree' => hierarchy_tree($u['role'] === 'super_admin' ? null : (int) $u['institution_id'])], 'Users');
}

function page_admin_audit(): never
{
    $u = require_role('inst_admin', 'super_admin');
    $w = '';
    $p = [];
    if ($u['role'] === 'inst_admin') { $w = ' WHERE a.user_id IN (SELECT id FROM users WHERE institution_id = ?)'; $p[] = $u['institution_id']; }
    $st = db()->prepare("SELECT a.*, x.email FROM audit_log a LEFT JOIN users x ON x.id = a.user_id $w ORDER BY a.id DESC LIMIT 200");
    $st->execute($p);
    render('admin_audit', ['rows' => $st->fetchAll()], 'Audit log');
}
