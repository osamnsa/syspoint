<?php
// Local development only:  php -S 127.0.0.1:8000 -t public bin/dev-router.php
$p = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
if ($p !== '/' && !str_ends_with($p, '.php') && is_file(__DIR__ . '/../public' . $p)) return false;
require __DIR__ . '/../public/index.php';
