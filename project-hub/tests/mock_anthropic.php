<?php
/** Stand-in for POST /v1/messages used by tests/run.php. Rejects malformed requests like the real API would. */
$raw = file_get_contents('php://input');
$req = json_decode($raw, true);
$h = array_change_key_case(getallheaders(), CASE_LOWER);
$fail = static function (int $code, string $msg) { http_response_code($code); header('content-type: application/json'); echo json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => $msg]]); exit; };

if (($_SERVER['REQUEST_URI'] ?? '') !== '/v1/messages' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $fail(404, 'not found');
if (($h['x-api-key'] ?? '') !== 'test-key') $fail(401, 'bad key');
if (($h['anthropic-version'] ?? '') !== '2023-06-01') $fail(400, 'missing anthropic-version');
if (!is_array($req) || !isset($req['model'], $req['max_tokens'], $req['messages'][0]['content'])) $fail(400, 'missing fields');
foreach (['temperature', 'top_p', 'top_k', 'budget_tokens'] as $banned) if (array_key_exists($banned, $req)) $fail(400, "$banned not supported");
if (($req['output_config']['format']['type'] ?? '') !== 'json_schema') $fail(400, 'output_config.format required');

file_put_contents(getenv('MOCK_LOG') ?: '/dev/null', $raw . "\n", FILE_APPEND);
$user = $req['messages'][0]['content'];
if (str_contains($user, 'FORCE500')) $fail(500, 'overloaded');

$props = $req['output_config']['format']['schema']['properties'] ?? [];
if (isset($props['ideas'])) {
    $out = ['ideas' => [
        ['title' => 'Online Student Attendance System with Fingerprint Verification', 'description' => 'A web portal for recording student attendance in lectures using fingerprints. Reports go to lecturers.', 'keywords' => 'attendance, fingerprint'],
        ['title' => 'Mobile App for Smallholder Farmers to Track Cassava Prices in Local Markets', 'description' => 'An Android app that collects and shows market prices for cassava across Enugu markets. It helps farmers decide when to sell.', 'keywords' => 'cassava, prices, farmers'],
        ['title' => 'Solar-Powered Cold Storage Monitoring for Fish Vendors in Lagos', 'description' => 'A sensor-based system that monitors cold room temperature using solar power. It alerts vendors by SMS.', 'keywords' => 'solar, cold storage, fish'],
        ['title' => 'Low-Cost Rainwater Harvesting Controller for Rural Schools', 'description' => 'A microcontroller that manages tank levels in rainwater systems. It reduces water shortages in schools.', 'keywords' => 'rainwater, controller, schools'],
    ]];
} elseif (isset($props['terms'])) {
    $out = ['terms' => ['register', 'pupil', 'roll call', 'class', 'school', 'attendance', 'digital']];
} else {
    $results = [];
    preg_match('#<proposed>(.*?)</proposed>#s', $user, $p);
    $proposed = strtolower($p[1] ?? '');
    preg_match_all('#<existing n="(\d+)">(.*?)</existing>#s', $user, $m, PREG_SET_ORDER);
    foreach ($m as $e) {
        $same = str_contains(strtolower($e[2]), 'attendance') && (str_contains($proposed, 'register') || str_contains($proposed, 'roll'));
        $results[] = ['n' => (int) $e[1], 'verdict' => $same ? 'same_idea' : 'different', 'reason' => $same ? 'Both build a digital register for taking class attendance.' : 'Different problem and method.'];
    }
    $out = ['results' => $results];
}
header('content-type: application/json');
echo json_encode(['id' => 'msg_mock', 'type' => 'message', 'role' => 'assistant', 'model' => $req['model'], 'stop_reason' => 'end_turn',
    'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'x'], ['type' => 'text', 'text' => json_encode($out)]], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]]);
