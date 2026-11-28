<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
$config = config();

if (strlen($config['app']['key']) < 32) {
    http_response_code(500);
    exit('APP_KEY must be set (32+ random characters). See README.');
}

ini_set('display_errors', $config['app']['debug'] ? '1' : '0');
ini_set('log_errors', '1');
date_default_timezone_set('Africa/Lagos');

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config()['db'];
        $pdo = new PDO("mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/levels.php';
require_once __DIR__ . '/similarity.php';
require_once __DIR__ . '/llm.php';
require_once __DIR__ . '/topics.php';
require_once __DIR__ . '/ideas.php';
require_once __DIR__ . '/filerequests.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/dashboard.php';

if (PHP_SAPI !== 'cli') {
    send_security_headers();
    start_session();
}
