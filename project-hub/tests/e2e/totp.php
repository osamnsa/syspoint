<?php
require __DIR__ . '/../../app/security.php';
echo totp_code($argv[1], intdiv(time(), 30));
