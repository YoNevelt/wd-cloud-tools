<?php
// Custom Notification - JSON API for the page. Only for logged-in dashboard administrators, from this page
// (same origin), as a POST with the X-CustomNotify header.
require __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function cn_reply($data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

$user = '';
$denied = cn_check_admin($user);
if ($denied !== '') cn_reply(array('ok' => false, 'error' => $denied), 403);
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_SERVER['HTTP_X_CUSTOMNOTIFY']) || $_SERVER['HTTP_X_CUSTOMNOTIFY'] !== '1' || !cn_same_origin()) {
    cn_reply(array('ok' => false, 'error' => 'Request refused.'), 403);
}
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in) || !isset($in['action']) || !is_string($in['action'])) cn_reply(array('ok' => false, 'error' => 'Bad request.'), 400);
@set_time_limit(180);
$error = '';

switch ($in['action']) {
    case 'status':
        cn_reply(array('ok' => true, 'status' => cn_status()));

    case 'save':
        $s = cn_clean(isset($in['settings']) ? $in['settings'] : array(), $error);
        if ($s === null) cn_reply(array('ok' => false, 'error' => $error));
        $msg = '';
        if (!cn_save($s, $user, $error, $msg)) cn_reply(array('ok' => false, 'error' => $error));
        cn_reply(array('ok' => true, 'message' => $msg));

    case 'test':
        $s = cn_clean(isset($in['settings']) ? $in['settings'] : array(), $error);
        if ($s === null) cn_reply(array('ok' => false, 'error' => $error));
        if ($s['mode'] === 'sms') cn_reply(array('ok' => false, 'error' => 'For the SMS provider, use "Send a test through the NAS", or Test SMS in the dashboard.'));
        $lines = array();
        $ok = cn_test($s, $lines);
        cn_reply(array('ok' => $ok, 'message' => ($ok ? 'Test sent. ' : '') . implode("\n", $lines), 'error' => 'Test not sent.' . "\n" . implode("\n", $lines)));

    case 'nas_test':
        $msg = '';
        $ok = cn_nas_test($msg);
        cn_reply($ok ? array('ok' => true, 'message' => $msg) : array('ok' => false, 'error' => $msg));

    case 'chats':
        $chats = cn_tg_chats(isset($in['token']) ? trim((string)$in['token']) : '', $error);
        if ($chats === null) cn_reply(array('ok' => false, 'error' => $error));
        cn_reply(array('ok' => true, 'chats' => $chats));

    default:
        cn_reply(array('ok' => false, 'error' => 'Unknown action.'), 400);
}
