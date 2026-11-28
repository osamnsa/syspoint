<?php
declare(strict_types=1);

const STAFF_ROLES = ['reviewer', 'inst_admin', 'super_admin'];

function ua_hash(): string { return hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')); }

function current_user(bool $reset = false): ?array
{
    static $user = false;
    if ($reset) $user = false;
    if ($user !== false) return $user;
    $user = null;

    $uid = $_SESSION['uid'] ?? null;
    if (!$uid) return null;

    $now = time();
    $expired = ($now - ($_SESSION['last_seen'] ?? 0)) > SESSION_IDLE
        || ($now - ($_SESSION['login_at'] ?? 0)) > SESSION_MAX
        || !hash_equals((string) ($_SESSION['ua'] ?? ''), ua_hash());
    if ($expired) { destroy_session(); return null; }

    $st = db()->prepare('SELECT * FROM users WHERE id = ? AND active = 1');
    $st->execute([$uid]);
    $row = $st->fetch();
    if (!$row) { destroy_session(); return null; }

    $_SESSION['last_seen'] = $now;
    return $user = $row;
}

function destroy_session(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
    current_user(true);
}

function establish_session(int $uid): void
{
    session_regenerate_id(true);               // defeats session fixation
    $_SESSION = ['uid' => $uid, 'login_at' => time(), 'last_seen' => time(), 'ua' => ua_hash()];
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$uid]);
    current_user(true);
    audit('login', "user:$uid");
}

function is_staff(?array $u): bool { return $u && in_array($u['role'], STAFF_ROLES, true); }

/** @param bool $allowUnenrolled true only for the 2FA setup page itself */
function require_login(bool $allowUnenrolled = false): array
{
    $u = current_user();
    if (!$u) {
        flash('info', 'Please log in to continue.');
        redirect('/login?next=' . rawurlencode(strtok($_SERVER['REQUEST_URI'] ?? '/', '?')));
    }
    // Reviewers and admins hold power over the archive: they must have 2FA on.
    if (!$allowUnenrolled && is_staff($u) && !$u['totp_enabled']) {
        flash('info', 'Set up two-factor authentication to use your ' . str_replace('_', ' ', $u['role']) . ' account.');
        redirect('/account/2fa');
    }
    return $u;
}

function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        audit('denied', $_SERVER['REQUEST_URI'] ?? '', 'role ' . $u['role']);
        abort(403, 'You do not have access to that page.');
    }
    return $u;
}

/** Step 1 of login. Returns ['ok'=>bool, 'twofa'=>bool, 'error'=>?string]. */
function attempt_login(string $email, string $password): array
{
    $ip = client_ip();
    $eb = 'login:e:' . hash('sha1', $email);
    if (throttle_count($eb, 900) >= 5 || throttle_count("login:ip:$ip", 900) >= 30) {
        audit('login_locked', $email);
        return ['ok' => false, 'twofa' => false, 'error' => 'Too many attempts. Wait 15 minutes and try again.'];
    }

    $st = db()->prepare('SELECT * FROM users WHERE email = ? AND active = 1');
    $st->execute([$email]);
    $u = $st->fetch();
    // Always run a hash comparison so timing doesn't reveal whether the email exists.
    $valid = $u ? password_verify($password, $u['password_hash']) : (password_verify($password, hash_password(bin2hex(random_bytes(8)))) && false);

    if (!$valid) {
        throttle_hit($eb);
        throttle_hit("login:ip:$ip");
        audit('login_failed', $email);
        return ['ok' => false, 'twofa' => false, 'error' => 'Wrong email or password.'];
    }

    if (password_needs_rehash($u['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([hash_password($password), $u['id']]);
    }

    if ($u['totp_enabled']) {
        session_regenerate_id(true);
        $_SESSION = ['pre2fa' => (int) $u['id'], 'pre2fa_at' => time()];
        return ['ok' => true, 'twofa' => true, 'error' => null];
    }
    establish_session((int) $u['id']);
    return ['ok' => true, 'twofa' => false, 'error' => null];
}

/** Step 2 of login for accounts with 2FA. */
function complete_2fa(string $code): ?string
{
    $uid = $_SESSION['pre2fa'] ?? null;
    if (!$uid || time() - ($_SESSION['pre2fa_at'] ?? 0) > 300) {
        $_SESSION = [];
        return 'Your login timed out. Start again.';
    }
    $bucket = "2fa:$uid";
    if (throttle_count($bucket, 900) >= 5) return 'Too many wrong codes. Wait 15 minutes.';

    $st = db()->prepare('SELECT * FROM users WHERE id = ? AND active = 1');
    $st->execute([$uid]);
    $u = $st->fetch();
    $secret = $u ? decrypt_str((string) $u['totp_secret']) : null;
    $step = $secret ? totp_verify($secret, $code, $u['totp_last_step'] !== null ? (int) $u['totp_last_step'] : null) : null;
    if ($step === null) {
        throttle_hit($bucket);
        audit('2fa_failed', "user:$uid", null, (int) $uid);
        return 'That code is not right.';
    }
    db()->prepare('UPDATE users SET totp_last_step = ? WHERE id = ?')->execute([$step, $uid]);   // a code works once
    establish_session((int) $uid);
    return null;
}

function user_scope_label(array $u): string
{
    return match ($u['role']) { 'super_admin' => 'Platform admin', 'inst_admin' => 'Institution admin', 'reviewer' => 'Department reviewer', default => 'Student' };
}
