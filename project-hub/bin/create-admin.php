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

// Ask for the password (twice). On Mac/Linux the typing is hidden; Windows cannot hide it here, so it says so.
$windows = stripos(PHP_OS, 'WIN') === 0;
$tty = !$windows && function_exists('posix_isatty') && posix_isatty(STDIN);
$ask = static function (string $label) use ($windows, $tty): string {
    echo $label . ($windows ? ' (it will be visible as you type): ' : ': ');
    if ($tty) system('stty -echo');
    $v = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) { system('stty echo'); echo "\n"; }
    return $v;
};
$pw = $ask('Password');
if ($pw !== $ask('Type it again')) { fwrite(STDERR, "The two passwords do not match.\n"); exit(1); }
if ($windows) echo "Tip: type  cls  now to clear the screen.\n";
if ($err = password_problem($pw, $email)) { fwrite(STDERR, "$err\n"); exit(1); }

$st = db()->prepare("INSERT INTO users (email, name, password_hash, role) VALUES (?,?,?,'super_admin')
    ON DUPLICATE KEY UPDATE name = VALUES(name), password_hash = VALUES(password_hash), role = 'super_admin', active = 1");
$st->execute([$email, trim($name), hash_password($pw)]);
audit('admin_created_cli', $email, null, null);
echo "Platform admin ready: $email. They will be asked to set up two-factor on first login.\n";
