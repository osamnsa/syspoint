<?php
/**
 * Copy requests. Nobody downloads archived projects, not even their author. An author who has lost their file applies to an
 * admin; once approved, a link shows on their dashboard for COPY_LINK_DAYS days and COPY_MAX_DOWNLOADS uses, every use logged.
 */
declare(strict_types=1);

const COPY_LINK_DAYS = 7;
const COPY_MAX_DOWNLOADS = 3;
const COPY_REQUESTS_PER_DAY = 3;

/** @return string|null an error message, or null when the request was recorded */
function copy_request_create(array $u, array $t, string $reason): ?string
{
    if ((int) $t['submitted_by'] !== (int) $u['id']) return 'You can only ask for a copy of your own project.';
    if (!$t['file_key'] || $t['file_status'] !== 'approved') return 'There is no archived file for this project yet.';
    if (mb_strlen($reason) < 10) return 'Tell the admin briefly why you need a copy (at least 10 characters).';
    if (throttle_count('copyreq:' . $u['id'], 86400) >= COPY_REQUESTS_PER_DAY) return 'You have made several requests today. Please try again tomorrow.';
    try {
        db()->prepare('INSERT INTO file_requests (topic_id, user_id, reason) VALUES (?,?,?)')->execute([$t['id'], $u['id'], mb_substr($reason, 0, 500)]);
    } catch (PDOException $e) {
        if ($e->getCode() !== '23000') throw $e;
        return 'You already have a request waiting for this project.';
    }
    throttle_hit('copyreq:' . $u['id']);
    audit('file_request', 'topic:' . $t['id'], $reason, (int) $u['id']);
    return null;
}

/** The latest request a student made for one topic. */
function copy_request_latest(int $userId, int $topicId): ?array
{
    $st = db()->prepare('SELECT * FROM file_requests WHERE user_id = ? AND topic_id = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$userId, $topicId]);
    return $st->fetch() ?: null;
}

/** A usable grant: approved, not expired, uses left. */
function active_grant(int $userId, int $topicId): ?array
{
    $st = db()->prepare("SELECT * FROM file_requests WHERE user_id = ? AND topic_id = ? AND status = 'approved' AND expires_at > NOW() AND downloads_left > 0 ORDER BY id DESC LIMIT 1");
    $st->execute([$userId, $topicId]);
    return $st->fetch() ?: null;
}

/** Spend one use of a grant. Atomic: two simultaneous clicks cannot both take the last use. */
function copy_grant_consume(int $grantId): bool
{
    $st = db()->prepare("UPDATE file_requests SET downloads_left = downloads_left - 1 WHERE id = ? AND status = 'approved' AND expires_at > NOW() AND downloads_left > 0");
    $st->execute([$grantId]);
    return $st->rowCount() === 1;
}

/** Requests shown on a student's dashboard: waiting, denied (recent) and usable links. */
function copy_requests_for_user(int $userId): array
{
    $st = db()->prepare("SELECT r.*, t.title, (r.status = 'approved' AND r.expires_at > NOW() AND r.downloads_left > 0) AS usable
        FROM file_requests r JOIN topics t ON t.id = r.topic_id WHERE r.user_id = ?
        AND (r.status = 'pending' OR (r.status = 'approved' AND r.expires_at > NOW() AND r.downloads_left > 0) OR (r.status = 'denied' AND r.decided_at > (NOW() - INTERVAL 14 DAY)))
        ORDER BY r.id DESC LIMIT 10");
    $st->execute([$userId]);
    return $st->fetchAll();
}

function copy_requests_pending(array $admin): array
{
    $w = $admin['role'] === 'super_admin' ? '' : ' AND i.id = ' . (int) $admin['institution_id'];
    return db()->query("SELECT r.*, t.title, t.level, t.file_name, u.name AS student, u.email, d.name AS dname, i.name AS iname
        FROM file_requests r JOIN topics t ON t.id = r.topic_id JOIN users u ON u.id = r.user_id
        JOIN departments d ON d.id = t.department_id JOIN faculties f ON f.id = d.faculty_id JOIN institutions i ON i.id = f.institution_id
        WHERE r.status = 'pending' $w ORDER BY r.created_at")->fetchAll();
}

/** @return string|null an error message, or null on success */
function copy_request_decide(int $id, string $decision, string $note, array $admin): ?string
{
    if (!in_array($admin['role'], ['inst_admin', 'super_admin'], true)) return 'Only admins can decide copy requests.';
    $st = db()->prepare('SELECT r.*, t.department_id FROM file_requests r JOIN topics t ON t.id = r.topic_id WHERE r.id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) return 'Request not found.';
    if ($admin['role'] === 'inst_admin' && dept_institution((int) $r['department_id']) !== (int) $admin['institution_id']) return 'That request belongs to another institution.';
    if ($r['status'] !== 'pending') return 'That request was already decided.';
    if ($decision === 'approve') {
        db()->prepare("UPDATE file_requests SET status = 'approved', decided_by = ?, decided_at = NOW(), decision_note = ?, expires_at = (NOW() + INTERVAL " . COPY_LINK_DAYS . " DAY), downloads_left = " . COPY_MAX_DOWNLOADS . " WHERE id = ? AND status = 'pending'")
            ->execute([$admin['id'], $note ?: null, $id]);
        audit('file_request_approved', 'request:' . $id, 'topic:' . $r['topic_id']);
    } else {
        if (mb_strlen($note) < 10) return 'Give the student a reason (at least 10 characters).';
        db()->prepare("UPDATE file_requests SET status = 'denied', decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ? AND status = 'pending'")->execute([$admin['id'], $note, $id]);
        audit('file_request_denied', 'request:' . $id, $note);
    }
    return null;
}
