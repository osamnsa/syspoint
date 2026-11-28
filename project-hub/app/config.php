<?php
/** Config: real environment variables win, then .env beside the app. */
declare(strict_types=1);

function config(): array
{
    static $cfg = null;
    if ($cfg !== null) return $cfg;

    $env = [];
    $file = dirname(__DIR__) . '/.env';
    if (is_readable($file)) {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
            [$k, $v] = explode('=', $line, 2);
            $env[trim($k)] = trim(trim($v), "\"'");
        }
    }
    $get = static fn(string $k, string $d = '') => (string) (getenv($k) !== false ? getenv($k) : ($env[$k] ?? $d));

    $cfg = [
        'app' => [
            'name' => $get('APP_NAME', 'Project Hub'),
            'key' => $get('APP_KEY'),
            'base_path' => rtrim($get('APP_BASE_PATH'), '/'),
            'trust_proxy' => $get('TRUST_PROXY', '0') === '1',
            'debug' => $get('APP_DEBUG', '0') === '1',
            'public_index' => $get('PUBLIC_INDEX', '0') === '1',           // browse topics without logging in
            'cross_institution_downloads' => $get('CROSS_INSTITUTION_DOWNLOADS', '0') === '1',
            'storage' => $get('STORAGE_DIR', dirname(__DIR__) . '/storage/uploads'),
            'max_upload' => (int) $get('MAX_UPLOAD_MB', '25') * 1024 * 1024,
        ],
        'llm' => [
            'key' => $get('ANTHROPIC_API_KEY'),
            'model' => $get('LLM_MODEL', 'claude-haiku-5-5'),
            'ideas_model' => $get('LLM_IDEAS_MODEL', $get('LLM_MODEL', 'claude-haiku-5-5')),
            'base_url' => rtrim($get('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'), '/'),
            'timeout' => (int) $get('LLM_TIMEOUT', '15'),
        ],
        'db' => [
            'host' => $get('DB_HOST', '127.0.0.1'), 'name' => $get('DB_NAME', 'projecthub'),
            'user' => $get('DB_USER', 'root'), 'pass' => $get('DB_PASS'),
        ],
    ];
    return $cfg;
}
