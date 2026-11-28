<?php
// Test helper: the sign-up rate limit (5/hour/IP) would otherwise stop a test that registers many accounts from one machine.
putenv('DB_NAME=' . (getenv('DB_NAME') ?: 'projecthub_test'));
require __DIR__ . '/../../app/bootstrap.php';
if (!str_contains((string) getenv('DB_NAME'), 'test')) exit("Refusing: not a test database\n");
db()->exec('DELETE FROM throttle');
