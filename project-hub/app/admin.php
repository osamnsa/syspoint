<?php
/** Institution structure and user administration, always scoped to what the acting admin controls. */
declare(strict_types=1);

function hierarchy_tree(?int $onlyInstitution = null): array
{
    $sql = 'SELECT i.id iid, i.name iname, i.type itype, i.cross_level_search xl, f.id fid, f.name fname, d.id did, d.name dname FROM institutions i
        LEFT JOIN faculties f ON f.institution_id = i.id LEFT JOIN departments d ON d.faculty_id = f.id'
        . ($onlyInstitution ? ' WHERE i.id = ' . (int) $onlyInstitution : '') . ' ORDER BY i.name, f.name, d.name';
    $out = [];
    foreach (db()->query($sql)->fetchAll() as $r) {
        $i = &$out[$r['iid']];
        $i ??= ['id' => (int) $r['iid'], 'name' => $r['iname'], 'type' => $r['itype'], 'cross_level' => (bool) $r['xl'], 'levels' => array_map(static fn($c) => ['code' => $c, 'label' => level_label($c)], levels_for_type($r['itype'])), 'faculties' => []];
        if ($r['fid']) {
            $f = &$i['faculties'][$r['fid']];
            $f ??= ['id' => (int) $r['fid'], 'name' => $r['fname'], 'departments' => []];
            if ($r['did']) $f['departments'][] = ['id' => (int) $r['did'], 'name' => $r['dname']];
            unset($f);
        }
        unset($i);
    }
    foreach ($out as &$i) $i['faculties'] = array_values($i['faculties']);
    return array_values($out);
}

/** Institution id a department belongs to. */
function dept_institution(int $deptId): ?int
{
    $c = dept_context($deptId);
    return $c ? (int) $c['iid'] : null;
}

function users_in_scope(array $admin, string $q = ''): array
{
    $w = ' WHERE 1=1';
    $p = [];
    if ($admin['role'] === 'inst_admin') { $w .= ' AND u.institution_id = ?'; $p[] = $admin['institution_id']; }
    if ($q !== '') { $w .= ' AND (u.email LIKE ? OR u.name LIKE ?)'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($p, $like, $like); }
    $st = db()->prepare("SELECT u.id, u.email, u.name, u.role, u.level, u.active, u.totp_enabled, u.last_login_at, i.name iname, d.name dname
        FROM users u LEFT JOIN institutions i ON i.id = u.institution_id LEFT JOIN departments d ON d.id = u.department_id $w ORDER BY u.created_at DESC LIMIT 200");
    $st->execute($p);
    return $st->fetchAll();
}

/** Returns an error string or null on success. Enforces who may grant which role. */
function user_update(array $admin, int $targetId, string $role, ?int $deptId, bool $active, ?string $level = null): ?string
{
    if (!in_array($admin['role'], ['inst_admin', 'super_admin'], true)) return 'You cannot manage users.';   // defence in depth: never rely on the route alone
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$targetId]);
    $t = $st->fetch();
    if (!$t) return 'User not found.';
    if ($targetId === (int) $admin['id']) return 'You cannot change your own role or status.';
    if ($t['role'] === 'super_admin' && $admin['role'] !== 'super_admin') return 'Only a platform admin can change a platform admin.';
    if ($admin['role'] === 'inst_admin' && (int) $t['institution_id'] !== (int) $admin['institution_id']) return 'That user belongs to another institution.';

    $grantable = $admin['role'] === 'super_admin' ? ['student', 'reviewer', 'inst_admin'] : ['student', 'reviewer'];
    if (!in_array($role, $grantable, true) && $role !== $t['role']) return 'You cannot grant that role.';
    if ($t['role'] === 'super_admin') $role = 'super_admin';

    $instId = $t['institution_id'];
    if ($deptId) {
        $di = dept_institution($deptId);
        if (!$di || ($admin['role'] === 'inst_admin' && $di !== (int) $admin['institution_id'])) return 'Choose a department in your institution.';
        $instId = $di;
    }
    if ($role === 'reviewer' && !$deptId && !$t['department_id']) return 'A reviewer needs a department.';
    if ($role === 'inst_admin' && !$instId) return 'An institution admin needs an institution.';

    // Students carry a level; it must be one their institution offers. Other roles have none.
    $newLevel = null;
    if ($role === 'student') {
        $newLevel = ($level !== null && $level !== '') ? $level : $t['level'];
        $inst = $instId ? $instId : null;
        $type = $inst ? db()->query('SELECT type FROM institutions WHERE id = ' . (int) $inst)->fetchColumn() : null;
        if ($newLevel !== null && $type && !in_array($newLevel, levels_for_type((string) $type), true)) return 'That level is not offered by this institution.';
    }
    db()->prepare('UPDATE users SET role = ?, department_id = ?, institution_id = ?, level = ?, active = ? WHERE id = ?')
        ->execute([$role, $deptId ?: $t['department_id'], $instId, $newLevel, $active ? 1 : 0, $targetId]);
    audit('user_updated', "user:$targetId", "role=$role level=" . ($newLevel ?? '-') . ' active=' . (int) $active);
    return null;
}
