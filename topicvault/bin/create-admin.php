<?php
/**
 * Create (or reset) a platform admin from the command line:
 *   php bin/create-admin.php admin@example.com "Full Name"
 * Admins are never created through the website. The password is asked for
 * here (hidden), and two-factor setup is forced on first login.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';

[$self, $email, $name] = $argv + [null, null, null];
$email = strtolower(trim((string) $email));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || trim((string) $name) === '') {
    fwrite(STDERR, "Usage: php bin/create-admin.php email \"Full Name\"\n");
    exit(1);
}

$tty = function_exists('posix_isatty') && posix_isatty(STDIN);
if ($tty) { echo 'Password (hidden): '; system('stty -echo'); }
$pw = rtrim((string) fgets(STDIN), "\r\n");
if ($tty) { system('stty echo'); echo "\n"; }
if ($err = password_problem($pw, $email)) { fwrite(STDERR, "$err\n"); exit(1); }

$st = db()->prepare("INSERT INTO users (email, name, password_hash, role) VALUES (?,?,?,'super_admin')
    ON DUPLICATE KEY UPDATE name = VALUES(name), password_hash = VALUES(password_hash), role = 'super_admin', active = 1");
$st->execute([$email, trim($name), hash_password($pw)]);
audit('admin_created_cli', $email, null, null);
echo "Platform admin ready: $email. They will be asked to set up two-factor on first login.\n";
