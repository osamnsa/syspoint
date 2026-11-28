<?php
/**
 * Project levels. What a student may register depends on the kind of institution, and a student
 * may hold only ONE live (pending or approved) project per level:
 *   Polytechnic          OND, HND
 *   University           Undergraduate, Master's, Doctorate
 *   College of Education NCE
 */
declare(strict_types=1);

const INSTITUTION_TYPES = [
    'university' => ['label' => 'University', 'levels' => ['UG', 'MASTERS', 'PHD']],
    'polytechnic' => ['label' => 'Polytechnic', 'levels' => ['OND', 'HND']],
    'college_of_education' => ['label' => 'College of Education', 'levels' => ['NCE']],
];

const LEVELS = [
    'UG' => ['label' => "Bachelor's degree (undergraduate)", 'short' => 'Undergraduate', 'brief' => "a final-year undergraduate project for a bachelor's degree"],
    'MASTERS' => ['label' => "Master's degree", 'short' => "Master's", 'brief' => "a master's dissertation or project"],
    'PHD' => ['label' => 'Doctorate (PhD)', 'short' => 'Doctorate', 'brief' => 'a doctoral thesis that makes an original contribution to knowledge'],
    'OND' => ['label' => 'Ordinary National Diploma (OND)', 'short' => 'OND', 'brief' => 'a practical, small-scope OND final project'],
    'HND' => ['label' => 'Higher National Diploma (HND)', 'short' => 'HND', 'brief' => 'an HND final project with a working practical or applied component'],
    'NCE' => ['label' => 'Nigeria Certificate in Education (NCE)', 'short' => 'NCE', 'brief' => 'a small NCE project in education or the teaching subject'],
];

function level_short(?string $code): string { return LEVELS[$code]['short'] ?? (string) $code; }
function level_label(?string $code): string { return LEVELS[$code]['label'] ?? (string) $code; }

function levels_for_type(string $type): array { return INSTITUTION_TYPES[$type]['levels'] ?? INSTITUTION_TYPES['university']['levels']; }

/** Level codes allowed for the institution that owns a department. */
function levels_for_dept(int $deptId): array
{
    $st = db()->prepare('SELECT i.type FROM departments d JOIN faculties f ON f.id = d.faculty_id JOIN institutions i ON i.id = f.institution_id WHERE d.id = ?');
    $st->execute([$deptId]);
    $t = $st->fetchColumn();
    return $t === false ? [] : levels_for_type((string) $t);
}

function institution_type_of_user(array $u): string
{
    if (!$u['institution_id']) return 'university';
    $st = db()->prepare('SELECT type FROM institutions WHERE id = ?');
    $st->execute([$u['institution_id']]);
    return (string) ($st->fetchColumn() ?: 'university');
}

/** The student's live (pending/approved) project for a level, if any. */
function slot_holder(int $userId, string $level): ?array
{
    $st = db()->prepare("SELECT id, title, review_status FROM topics WHERE submitted_by = ? AND level = ? AND review_status IN ('pending','approved') LIMIT 1");
    $st->execute([$userId, $level]);
    return $st->fetch() ?: null;
}

function slot_message(string $level, array $holder): string
{
    return 'You already have a ' . ($holder['review_status'] === 'approved' ? 'indexed' : 'pending') . ' ' . level_short($level)
        . ' project (“' . $holder['title'] . '”). Each student can have only one project per level'
        . ($holder['review_status'] === 'pending' ? '. Withdraw the pending one first if you want to change it.' : '.');
}

/** Does this student's institution let them search and read topics at other levels? (Nobody downloads other students' projects at all.) */
function cross_level_allowed(?array $u): bool
{
    if (!$u || !$u['institution_id']) return true;
    $st = db()->prepare('SELECT cross_level_search FROM institutions WHERE id = ?');
    $st->execute([(int) $u['institution_id']]);
    $v = $st->fetchColumn();
    return $v === false || (int) $v === 1;      // PDO returns a native int; no row (should not happen) is treated as the default (allowed)
}

/**
 * The level a viewer is confined to: students are held to their own level's topics by default.
 * With $all (the student opted in to "All levels") and an institution that allows it, they are not confined for search and reading.
 * Staff (reviewers/admins) are never confined.
 */
function viewer_level(?array $u, bool $all = false): ?string
{
    if (!$u || $u['role'] !== 'student' || !isset(LEVELS[$u['level'] ?? ''])) return null;
    return ($all && cross_level_allowed($u)) ? null : $u['level'];
}

/**
 * The student's project cards: their current level first (always), then any other level where they already hold a project
 * (earlier levels, read-only). A student never sees empty slots for levels they are not at.
 */
function student_slots(array $u): array
{
    $cur = $u['level'] ?: null;
    $slots = [];
    $latest = static function (int $uid, string $lv): ?array {
        $st = db()->prepare(TOPIC_SELECT . " WHERE t.submitted_by = ? AND t.level = ? ORDER BY (t.review_status = 'rejected'), t.id DESC LIMIT 1");
        $st->execute([$uid, $lv]);
        return $st->fetch() ?: null;
    };
    if ($cur) $slots[$cur] = ['level' => $cur, 'topic' => $latest((int) $u['id'], $cur), 'current' => true];
    foreach (array_keys(LEVELS) as $lv) {
        if ($lv === $cur) continue;
        if ($t = $latest((int) $u['id'], $lv)) $slots[$lv] = ['level' => $lv, 'topic' => $t, 'current' => false];
    }
    return $slots;
}

/** A student's own earlier-level project that the new topic is too close to (the OND topic resubmitted as HND, etc.). */
function own_earlier_match(array $q, int $userId, string $level): ?array
{
    $st = db()->prepare(TOPIC_SELECT . " WHERE t.submitted_by = ? AND t.level <> ? AND t.review_status IN ('approved','pending')");
    $st->execute([$userId, $level]);
    $r = sim_rank($q, $st->fetchAll(), 1, SIM_HIGH);
    return $r[0] ?? null;
}
