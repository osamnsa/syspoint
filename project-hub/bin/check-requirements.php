<?php
/**
 * Checks that this machine is ready to run Project Hub. Safe to run any time; it changes nothing.
 *   Windows/XAMPP:  C:\xampp\php\php.exe bin\check-requirements.php
 *   Mac/Linux:      php bin/check-requirements.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/config.php';

$fail = 0;
$warn = 0;
function line(string $level, string $msg, ?string $hint = null): void
{
    global $fail, $warn;
    if ($level === 'FAIL') $fail++;
    if ($level === 'WARN') $warn++;
    echo str_pad("[$level]", 7) . $msg . "\n";
    if ($hint) echo "       -> $hint\n";
}
function ini_bytes(string $v): int
{
    $n = (int) $v;
    return match (strtoupper(substr(trim($v), -1))) { 'G' => $n * 1073741824, 'M' => $n * 1048576, 'K' => $n * 1024, default => $n };
}

echo "Project Hub: requirements check\n\n";

// PHP
PHP_VERSION_ID >= 80100 ? line('OK', 'PHP ' . PHP_VERSION) : line('FAIL', 'PHP ' . PHP_VERSION . ' is too old (8.1 or newer is needed).', 'Install a newer XAMPP (8.2.x recommended).');
foreach (['pdo_mysql' => 'database', 'mbstring' => 'text handling', 'fileinfo' => 'checking uploaded files', 'openssl' => 'security', 'sodium' => 'encrypting two-factor secrets', 'zip' => 'checking .docx uploads', 'ctype' => 'input checks'] as $ext => $why) {
    extension_loaded($ext) ? line('OK', "PHP extension $ext") : line('FAIL', "PHP extension $ext is switched off (used for $why).", "Open php.ini, remove the ';' in front of extension=$ext, save, restart Apache.");
}
extension_loaded('curl') ? line('OK', 'PHP extension curl (needed only for the optional AI features)') : line('WARN', 'PHP extension curl is off. The optional AI features will not work.', 'Remove the ; before extension=curl in php.ini.');

// php.ini
$ini = php_ini_loaded_file();
line('OK', 'php.ini in use: ' . ($ini ?: '(none)'));
foreach (['upload_max_filesize', 'post_max_size'] as $k) {
    ini_bytes((string) ini_get($k)) >= 26 * 1048576 ? line('OK', "$k = " . ini_get($k)) : line('WARN', "$k is " . ini_get($k) . ' (finished-work uploads of 25 MB would fail).', "In php.ini set $k = 30M, then restart Apache.");
}

// .env
$cfg = config();
$envFile = dirname(__DIR__) . '/.env';
is_file($envFile) ? line('OK', '.env file found') : line('FAIL', '.env file not found.', 'Copy .env.example to .env and fill it in.');
strlen($cfg['app']['key']) >= 32 ? line('OK', 'APP_KEY is set') : line('FAIL', 'APP_KEY is missing or shorter than 32 characters.', "Generate one:  php -r \"echo bin2hex(random_bytes(32));\"  and put it in .env");
line('OK', 'APP_BASE_PATH = "' . $cfg['app']['base_path'] . '"' . ($cfg['app']['base_path'] === '' ? ' (site is at the root of its address)' : ''));

// Database
try {
    $d = $cfg['db'];
    $pdo = new PDO("mysql:host={$d['host']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    line('OK', "Connected to database \"{$d['name']}\" (server " . $pdo->query('SELECT VERSION()')->fetchColumn() . ')');
    $have = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $need = ['institutions', 'faculties', 'departments', 'users', 'topics', 'audit_log', 'throttle', 'llm_cache', 'file_requests'];
    $missing = array_diff($need, $have);
    $missing ? line('FAIL', 'Database tables missing: ' . implode(', ', $missing), 'Import database/schema.sql (phpMyAdmin > Import).') : line('OK', 'All 9 tables are present');
    if (!$missing) {
        $n = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND active = 1")->fetchColumn();
        $n > 0 ? line('OK', "$n platform admin account(s)") : line('WARN', 'No platform admin yet.', 'Run:  php bin\\create-admin.php you@example.com "Your Name"');
    }
} catch (Throwable $e) {
    line('FAIL', 'Cannot connect to the database: ' . $e->getMessage(), 'Check DB_HOST / DB_NAME / DB_USER / DB_PASS in .env, and that MySQL is started in XAMPP.');
}

// Storage
$dir = $cfg['app']['storage'];
if (!is_dir($dir)) @mkdir($dir, 0750, true);
$probe = rtrim($dir, '/\\') . '/.write-test-' . bin2hex(random_bytes(3));
if (is_dir($dir) && @file_put_contents($probe, 'x') !== false) { @unlink($probe); line('OK', "Upload folder is writable: $dir"); }
else line('FAIL', "Upload folder is missing or not writable: $dir", 'Create it (or fix STORAGE_DIR in .env) and make sure Apache can write to it.');
if (str_contains(str_replace('\\', '/', realpath($dir) ?: $dir), '/htdocs/')) line('WARN', 'Uploads are stored inside htdocs. They are blocked from the web, but a folder outside htdocs is safer.', 'Set STORAGE_DIR=C:/projecthub-files in .env.');

// Optional AI
if ($cfg['llm']['key'] === '') line('OK', 'AI features are off (no ANTHROPIC_API_KEY). The system works fully without them.');
else {
    line('OK', 'AI features are on (model ' . $cfg['llm']['model'] . ')');
    if (stripos(PHP_OS, 'WIN') === 0 && !ini_get('curl.cainfo') && !ini_get('openssl.cafile')) line('WARN', 'On Windows, PHP often cannot verify HTTPS sites until a certificate file is set.', 'In php.ini set curl.cainfo="C:\\xampp\\apache\\bin\\curl-ca-bundle.crt", restart Apache.');
}

echo "\n" . ($fail ? "$fail problem(s) to fix before Project Hub will run." : ($warn ? "Ready, with $warn warning(s) worth a look." : 'All good. Project Hub is ready.')) . "\n";
exit($fail ? 1 : 0);
