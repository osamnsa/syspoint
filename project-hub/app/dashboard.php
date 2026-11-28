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
    $d = ['role' => $u['role'], 'stats' => archive_stats(viewer_level($u))];
    $d['scope'] = $u['institution_id'] ? (dash_one('SELECT i.name iname, d.name dname FROM institutions i LEFT JOIN departments d ON d.id = ? WHERE i.id = ?', [$u['department_id'], $u['institution_id']])[0] ?? []) : [];

    // Students hold one project per level: show those slots, not a list of submissions.
    if ($u['role'] === 'student') { $d['slots'] = student_slots($u); $d['copies'] = copy_requests_for_user((int) $u['id']); }

    $lv = viewer_level($u) ? ' AND t.level = ' . db()->quote(viewer_level($u)) : '';
    $d['recent'] = $u['department_id'] ? dash_one(TOPIC_SELECT . " WHERE t.review_status = 'approved' AND t.department_id = ? $lv ORDER BY t.reviewed_at DESC LIMIT 4", [$u['department_id']]) : [];
    if (!$d['recent']) $d['recent'] = dash_one(TOPIC_SELECT . " WHERE t.review_status = 'approved' $lv ORDER BY t.reviewed_at DESC LIMIT 4");

    if (is_staff($u)) {
        $q = review_queue($u);
        $d['queue'] = ['topics' => count($q['topics']), 'files' => count($q['files']), 'next' => array_slice($q['topics'], 0, 4), 'oldest' => $q['topics'][0]['created_at'] ?? null];
        $d['reviewed30'] = (int) dash_one("SELECT COUNT(*) n FROM topics WHERE reviewed_by = ? AND reviewed_at > (NOW() - INTERVAL 30 DAY)", [$u['id']])[0]['n'];
    }
    if (in_array($u['role'], ['inst_admin', 'super_admin'], true)) {
        $d['coverage'] = index_coverage($u);
        $d['copy_pending'] = count(copy_requests_pending($u));
        $uw = $u['role'] === 'super_admin' ? '' : ' AND institution_id = ' . (int) $u['institution_id'];
        $d['people'] = dash_one("SELECT COUNT(*) total, SUM(role = 'reviewer') reviewers FROM users WHERE active = 1 $uw")[0];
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
    return ['topic_submitted' => 'submitted a topic for indexing', 'topic_approved' => 'indexed a topic', 'topic_rejected' => 'declined to index a topic', 'ideas_generated' => 'asked for topic ideas', 'file_uploaded' => 'uploaded finished work',
        'file_approved' => 'approved a file', 'file_rejected' => 'rejected a file', 'file_opened' => 'opened a stored file', 'file_request' => 'asked for a copy of their file', 'file_request_approved' => 'approved a copy request', 'file_request_denied' => 'declined a copy request', 'user_updated' => 'changed a user', 'register' => 'joined',
        'topic_deleted' => 'deleted a topic', 'submit_blocked_exact' => 'tried an exact duplicate', 'upload_blocked_duplicate' => 'tried a duplicate file', 'denied' => 'was refused access',
        'login_failed' => 'failed to log in', '2fa_failed' => 'entered a wrong 2FA code', '2fa_enabled' => 'turned on 2FA', 'admin_created_cli' => 'was made an admin', 'login_locked' => 'was locked out'][$a] ?? str_replace('_', ' ', $a);
}
