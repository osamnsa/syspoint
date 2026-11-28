<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/controllers.php';

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$base = config()['app']['base_path'];
if ($base !== '' && str_starts_with($path, $base)) $path = substr($path, strlen($base)) ?: '/';
$path = '/' . trim(rawurldecode($path), '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// [method, regex, handler]
$routes = [
    ['GET', '#^/$#', fn() => page_home()],
    ['GET', '#^/(search|browse)$#', fn() => page_search()],
    ['GET', '#^/api/suggest$#', fn() => api_suggest()],
    ['GET', '#^/ideas$#', fn() => page_ideas()],
    ['POST', '#^/api/ideas$#', fn() => api_ideas()],
    ['GET', '#^/admin/index$#', fn() => page_admin_index()],
    ['GET', '#^/topic/(\d+)$#', fn($id) => page_topic((int) $id)],
    ['GET', '#^/topic/(\d+)/file$#', fn($id) => do_open_file((int) $id)],
    ['POST', '#^/topic/(\d+)/request-copy$#', fn($id) => do_copy_request((int) $id)],
    ['GET', '#^/admin/requests$#', fn() => page_admin_requests()],
    ['POST', '#^/admin/requests/(\d+)$#', fn($id) => do_decide_request((int) $id)],
    ['POST', '#^/topic/(\d+)/upload$#', fn($id) => do_upload((int) $id)],
    ['POST', '#^/topic/(\d+)/delete$#', fn($id) => do_delete((int) $id)],
    ['GET|POST', '#^/register$#', fn() => page_register()],
    ['GET|POST', '#^/login$#', fn() => page_login()],
    ['GET|POST', '#^/login/2fa$#', fn() => page_login_2fa()],
    ['POST', '#^/logout$#', fn() => do_logout()],
    ['GET|POST', '#^/account/2fa$#', fn() => page_account_2fa()],
    ['GET|POST', '#^/submit$#', fn() => page_submit()],
    ['POST', '#^/api/check$#', fn() => api_check()],
    ['GET', '#^/my$#', fn() => page_my()],
    ['GET', '#^/review$#', fn() => page_review_queue()],
    ['GET', '#^/review/(\d+)$#', fn($id) => page_review_topic((int) $id)],
    ['POST', '#^/review/(\d+)/topic$#', fn($id) => do_review((int) $id, 'topic')],
    ['POST', '#^/review/(\d+)/file$#', fn($id) => do_review((int) $id, 'file')],
    ['GET|POST', '#^/admin/structure$#', fn() => page_admin_structure()],
    ['GET|POST', '#^/admin/users$#', fn() => page_admin_users()],
    ['GET', '#^/admin/audit$#', fn() => page_admin_audit()],
];

try {
    $methodAllowed = true;
    foreach ($routes as [$m, $re, $handler]) {
        if (preg_match($re, $path, $mm)) {
            if (!in_array($method, explode('|', $m), true)) { $methodAllowed = false; continue; }
            array_shift($mm);
            $handler(...$mm);
        }
    }
    abort($methodAllowed ? 404 : 405);
} catch (Throwable $e) {
    error_log('[projecthub] ' . $e);
    http_response_code(500);
    if (config()['app']['debug']) throw $e;
    render('error', ['code' => 500, 'msg' => 'Something went wrong on our side. Please try again.'], 'Error');
}
