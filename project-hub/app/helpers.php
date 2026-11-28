<?php
declare(strict_types=1);

function e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function url(string $path = '/'): string { return config()['app']['base_path'] . '/' . ltrim($path, '/'); }

function redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)), true, 303);
    exit;
}

function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }

function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }

function take_flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

/** Trimmed, length-capped, control characters stripped. */
function post_str(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    if (!is_string($v)) return '';
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr(trim($v), 0, $max);
}

function post_int(string $key): ?int
{
    $v = $_POST[$key] ?? '';
    return is_string($v) && ctype_digit($v) ? (int) $v : null;
}

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function render(string $view, array $vars = [], string $title = ''): never
{
    $vars += ['user' => current_user()];
    extract($vars, EXTR_SKIP);
    ob_start();
    require __DIR__ . '/views/pages/' . $view . '.php';
    $content = ob_get_clean();
    $flashes = take_flashes();
    require __DIR__ . '/views/layout.php';
    exit;
}

function abort(int $code, string $msg = ''): never
{
    http_response_code($code);
    $titles = [403 => 'Not allowed', 404 => 'Not found', 400 => 'Bad request', 429 => 'Slow down', 405 => 'Method not allowed'];
    render('error', ['code' => $code, 'msg' => $msg ?: ($titles[$code] ?? 'Error')], $titles[$code] ?? 'Error');
}

function paginate_links(int $page, int $pages, array $query): array
{
    $mk = static fn(int $p) => '?' . http_build_query(array_filter($query + ['page' => $p], static fn($v) => $v !== '' && $v !== null));
    return ['prev' => $page > 1 ? $mk($page - 1) : null, 'next' => $page < $pages ? $mk($page + 1) : null];
}

function badge(string $status): string
{
    $labels = ['pending' => 'Awaiting review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'ongoing' => 'Ongoing', 'completed' => 'Completed',
        'none' => 'No file', 'high' => 'Very close', 'possible' => 'Possible match', 'low' => 'Weak match'];
    return '<span class="badge b-' . e($status) . '">' . e($labels[$status] ?? $status) . '</span>';
}

function asset(string $path): string
{
    $f = dirname(__DIR__) . '/public/assets/' . $path;
    return url('assets/' . $path) . (is_file($f) ? '?v=' . filemtime($f) : '');
}

/** JSON safe to place inside an HTML attribute or a non-executed <script type="application/json"> block. */
function json_attr(mixed $v): string { return json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); }
