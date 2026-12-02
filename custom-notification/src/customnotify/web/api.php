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
        if (!cn_save($s, $error)) cn_reply(array('ok' => false, 'error' => $error));
        $out = '';
        cn_run(array('sh', cn_paths()['app'] . '/bin/cn-hook.sh', 'install'), $out, 15);
        $how = array('sms' => 'by the NAS\'s own SMS settings', 'telegram' => 'to Telegram', 'custom' => 'to your custom service');
        cn_reply(array('ok' => true, 'message' => 'Saved. NAS alerts are now sent ' . $how[$s['mode']] . '.'));

    case 'test':
        $s = cn_clean(isset($in['settings']) ? $in['settings'] : array(), $error);
        if ($s === null) cn_reply(array('ok' => false, 'error' => $error));
        if ($s['mode'] === 'sms') cn_reply(array('ok' => false, 'error' => 'In SMS mode, use "Test SMS" under Settings > Notifications > SMS, or "Simulate a NAS alert" here.'));
        $line = '';
        $ok = cn_test($s, $line);
        cn_reply($ok ? array('ok' => true, 'message' => 'Test sent: ' . $line) : array('ok' => false, 'error' => 'Not sent: ' . $line));

    case 'simulate':
        $line = '';
        $ok = cn_simulate($line);
        cn_reply($ok ? array('ok' => true, 'message' => 'Alert sent the way the NAS sends it. ' . $line)
            : array('ok' => false, 'error' => 'The alert was not sent: ' . ($line !== '' ? $line : 'no details')));

    case 'chats':
        $chats = cn_tg_chats(isset($in['token']) ? trim((string)$in['token']) : '', $error);
        if ($chats === null) cn_reply(array('ok' => false, 'error' => $error));
        cn_reply(array('ok' => true, 'chats' => $chats));

    case 'log':
        cn_reply(array('ok' => true, 'log' => cn_log_tail(80)));

    default:
        cn_reply(array('ok' => false, 'error' => 'Unknown action.'), 400);
}
