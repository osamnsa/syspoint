<?php
/**
 * Security primitives: headers/CSP, sessions, CSRF, throttling, audit log,
 * encryption at rest, and TOTP two-factor.
 */
declare(strict_types=1);

const SESSION_IDLE = 1800;      // 30 min without activity
const SESSION_MAX = 28800;      // 8 h absolute

function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (config()['app']['trust_proxy']) {
        $fwd = trim(explode(',', (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
        if (filter_var($fwd, FILTER_VALIDATE_IP)) $ip = $fwd;
    }
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function request_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (config()['app']['trust_proxy'] && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
}

function send_security_headers(): void
{
    if (headers_sent()) return;
    // No inline script or style anywhere: everything is same-origin files.
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
        . "font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Cache-Control: no-store');   // sensitive pages are never cached by browsers or proxies
    if (request_is_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    header_remove('X-Powered-By');
}

function start_session(): void
{
    if (session_status() !== PHP_SESSION_NONE) return;
    $https = request_is_https();
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => $https]);
    session_name($https ? '__Host-ph_sid' : 'ph_sid');
    session_start();
}

// ---------- CSRF ----------
function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }

/** Every POST must carry the token (form field or X-CSRF header). */
function csrf_check(): void
{
    $sent = (string) ($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '');
    if (!hash_equals(csrf_token(), $sent)) abort(400, 'Your session expired. Reload the page and try again.');
}

// ---------- throttling ----------
function throttle_count(string $bucket, int $windowSeconds): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM throttle WHERE bucket = ? AND created_at > (NOW() - INTERVAL ? SECOND)');
    $st->execute([$bucket, $windowSeconds]);
    return (int) $st->fetchColumn();
}

function throttle_hit(string $bucket): void
{
    db()->prepare('INSERT INTO throttle (bucket) VALUES (?)')->execute([$bucket]);
    if (random_int(1, 100) === 1) db()->exec('DELETE FROM throttle WHERE created_at < (NOW() - INTERVAL 1 DAY)');
}

/** Record a hit and abort with 429 if the bucket is over its limit. */
function throttle_or_abort(string $bucket, int $max, int $windowSeconds): void
{
    if (throttle_count($bucket, $windowSeconds) >= $max) abort(429, 'Too many requests. Please wait a while and try again.');
    throttle_hit($bucket);
}

// ---------- audit ----------
function audit(string $action, ?string $target = null, ?string $detail = null, ?int $userId = null): void
{
    $userId ??= $_SESSION['uid'] ?? null;
    db()->prepare('INSERT INTO audit_log (user_id, action, target, detail, ip) VALUES (?,?,?,?,?)')
        ->execute([$userId, $action, $target, $detail !== null ? mb_substr($detail, 0, 500) : null, client_ip()]);
}

// ---------- passwords ----------
function hash_password(string $pw): string
{
    return password_hash($pw, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT);
}

/** Returns an error message, or null if the password is acceptable. */
function password_problem(string $pw, string $email = ''): ?string
{
    if (mb_strlen($pw) < 10) return 'Use at least 10 characters.';
    if (mb_strlen($pw) > 200) return 'That password is too long.';
    if ($email !== '' && stripos($pw, explode('@', $email)[0]) !== false && strlen(explode('@', $email)[0]) >= 4) return 'Your password should not contain your email name.';
    $common = ['password12', 'password123', '1234567890', 'qwertyuiop', 'iloveyou12', 'admin12345', 'welcome123', 'letmein123'];
    if (in_array(strtolower($pw), $common, true) || preg_match('/^(.)\1+$/', $pw)) return 'That password is too easy to guess.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/[0-9\W_]/', $pw)) return 'Mix letters with numbers or symbols.';
    return null;
}

// ---------- encryption at rest (TOTP secrets) ----------
function enc_key(): string { return hash('sha256', 'ph-enc|' . config()['app']['key'], true); }

function encrypt_str(string $plain): string
{
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, enc_key()));
}

function decrypt_str(string $blob): ?string
{
    $raw = base64_decode($blob, true);
    if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return null;
    $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
    $out = sodium_crypto_secretbox_open(substr($raw, $n), substr($raw, 0, $n), enc_key());
    return $out === false ? null : $out;
}

// ---------- TOTP (RFC 6238, SHA-1, 6 digits, 30 s) ----------
const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function base32_encode(string $bin): string
{
    $bits = '';
    foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= B32[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}

function base32_decode(string $s): string
{
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) {
        $bits .= str_pad(decbin((int) strpos(B32, $c)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}

function totp_new_secret(): string { return base32_encode(random_bytes(20)); }

function totp_code(string $secretB32, int $step): string
{
    $h = hash_hmac('sha1', pack('J', $step), base32_decode($secretB32), true);
    $o = ord($h[19]) & 0x0F;
    $n = ((ord($h[$o]) & 0x7F) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Returns the matched time step (for replay protection) or null. Accepts ±1 step of clock drift. */
function totp_verify(string $secretB32, string $code, ?int $lastUsedStep = null, ?int $now = null): ?int
{
    $code = preg_replace('/\s+/', '', $code);
    if (!preg_match('/^\d{6}$/', $code)) return null;
    $cur = intdiv($now ?? time(), 30);
    foreach ([0, -1, 1] as $d) {
        $step = $cur + $d;
        if ($lastUsedStep !== null && $step <= $lastUsedStep) continue;
        if (hash_equals(totp_code($secretB32, $step), $code)) return $step;
    }
    return null;
}

function totp_uri(string $secret, string $email): string
{
    $issuer = rawurlencode(config()['app']['name']);
    return "otpauth://totp/{$issuer}:" . rawurlencode($email) . "?secret={$secret}&issuer={$issuer}&digits=6&period=30";
}
