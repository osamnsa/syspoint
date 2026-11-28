<?php
/** Data for the role-aware dashboard shown at "/" once logged in. */
declare(strict_types=1);

function dash_one(string $sql, array $p = []): array
{
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st->fetchAll();
}

function dashboard_data(array $u): array
{
    $d = ['role' => $u['role']];
    $d['scope'] = $u['institution_id'] ? (dash_one('SELECT i.name iname, d.name dname FROM institutions i LEFT JOIN departments d ON d.id = ? WHERE i.id = ?', [$u['department_id'], $u['institution_id']])[0] ?? []) : [];

    // What this person has submitted (every role can submit).
    $mine = dash_one("SELECT review_status s, COUNT(*) n FROM topics WHERE submitted_by = ? GROUP BY review_status", [$u['id']]);
    $d['mine'] = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
    foreach ($mine as $r) $d['mine'][$r['s']] = (int) $r['n'];
    $d['mine']['files_pending'] = (int) dash_one("SELECT COUNT(*) n FROM topics WHERE submitted_by = ? AND file_status = 'pending'", [$u['id']])[0]['n'];

    // Next steps for the author.
    $d['steps'] = [];
    foreach (dash_one("SELECT id, title, review_status, file_status FROM topics WHERE submitted_by = ? AND
        (review_status = 'rejected' OR (review_status = 'approved' AND file_status IN ('none','rejected'))) ORDER BY id DESC LIMIT 5", [$u['id']]) as $t) {
        $d['steps'][] = $t['review_status'] === 'rejected'
            ? ['id' => $t['id'], 'title' => $t['title'], 'text' => 'Read the reviewer’s reason and resubmit', 'kind' => 'rejected']
            : ['id' => $t['id'], 'title' => $t['title'], 'text' => $t['file_status'] === 'rejected' ? 'Your file was rejected, upload a corrected one' : 'Approved. Upload your finished work when it is ready', 'kind' => 'upload'];
    }

    $d['recent'] = $u['department_id'] ? dash_one(TOPIC_SELECT . " WHERE t.review_status = 'approved' AND t.department_id = ? ORDER BY t.reviewed_at DESC LIMIT 5", [$u['department_id']]) : [];
    if (!$d['recent']) $d['recent'] = dash_one(TOPIC_SELECT . " WHERE t.review_status = 'approved' ORDER BY t.reviewed_at DESC LIMIT 5");
    $d['stats'] = archive_stats();

    if (is_staff($u)) {
        $q = review_queue($u);
        $d['queue'] = ['topics' => count($q['topics']), 'files' => count($q['files']), 'next' => array_slice($q['topics'], 0, 5), 'oldest' => $q['topics'][0]['created_at'] ?? null];
        $d['reviewed30'] = (int) dash_one("SELECT COUNT(*) n FROM topics WHERE reviewed_by = ? AND reviewed_at > (NOW() - INTERVAL 30 DAY)", [$u['id']])[0]['n'];
    }

    if (in_array($u['role'], ['inst_admin', 'super_admin'], true)) {
        $w = $u['role'] === 'super_admin' ? '' : ' AND i.id = ' . (int) $u['institution_id'];
        $d['depts'] = dash_one("SELECT d.name dname, f.name fname, i.name iname,
            SUM(t.review_status = 'approved') approved, SUM(t.review_status = 'pending') pending, SUM(t.file_status = 'approved') files
            FROM departments d JOIN faculties f ON f.id = d.faculty_id JOIN institutions i ON i.id = f.institution_id
            LEFT JOIN topics t ON t.department_id = d.id WHERE 1=1 $w GROUP BY d.id ORDER BY approved DESC, d.name LIMIT 30");
        $uw = $u['role'] === 'super_admin' ? '' : ' WHERE institution_id = ' . (int) $u['institution_id'];
        $d['people'] = dash_one("SELECT COUNT(*) total, SUM(role = 'reviewer') reviewers, SUM(role = 'student') students FROM users $uw" . ($uw ? ' AND active = 1' : ' WHERE active = 1'))[0];
        $aw = $u['role'] === 'super_admin' ? '' : ' WHERE a.user_id IN (SELECT id FROM users WHERE institution_id = ' . (int) $u['institution_id'] . ')';
        $d['activity'] = dash_one("SELECT a.action, a.target, a.created_at, x.name FROM audit_log a LEFT JOIN users x ON x.id = a.user_id $aw
            " . ($aw ? ' AND' : ' WHERE') . " a.action NOT IN ('login','logout') ORDER BY a.id DESC LIMIT 8");
        $d['pending_total'] = array_sum(array_map(static fn($r) => (int) $r['pending'], $d['depts']));
    }
    return $d;
}

function time_ago(?string $ts): string
{
    if (!$ts) return '';
    $s = max(0, time() - strtotime($ts));
    return $s < 3600 ? max(1, intdiv($s, 60)) . ' min ago' : ($s < 86400 ? intdiv($s, 3600) . ' h ago' : intdiv($s, 86400) . ' days ago');
}

function action_label(string $a): string
{
    return ['topic_submitted' => 'submitted a topic', 'topic_approved' => 'approved a topic', 'topic_rejected' => 'rejected a topic', 'file_uploaded' => 'uploaded finished work',
        'file_approved' => 'approved a file', 'file_rejected' => 'rejected a file', 'file_downloaded' => 'downloaded a file', 'user_updated' => 'changed a user', 'register' => 'joined',
        'topic_deleted' => 'deleted a topic', 'submit_blocked_exact' => 'tried an exact duplicate', 'upload_blocked_duplicate' => 'tried a duplicate file', 'denied' => 'was refused access',
        'login_failed' => 'failed to log in', '2fa_failed' => 'entered a wrong 2FA code', '2fa_enabled' => 'turned on 2FA', 'admin_created_cli' => 'was made an admin', 'login_locked' => 'was locked out'][$a] ?? str_replace('_', ' ', $a);
}
