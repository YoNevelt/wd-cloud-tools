<?php
// Boot Restore - JSON API for the settings page. Every request must come from a logged-in
// dashboard administrator, from this page (same origin), as a POST with the X-Bootrestore header.
require __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function br_reply($data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

$user = '';
$denied = br_check_admin($user);
if ($denied !== '') {
    br_reply(array('ok' => false, 'error' => $denied), 403);
}
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_SERVER['HTTP_X_BOOTRESTORE']) || $_SERVER['HTTP_X_BOOTRESTORE'] !== '1'
    || !br_same_origin()) {
    br_reply(array('ok' => false, 'error' => 'Request refused.'), 403);
}

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in) || !isset($in['action']) || !is_string($in['action'])) {
    br_reply(array('ok' => false, 'error' => 'Bad request.'), 400);
}

$error = '';
switch ($in['action']) {
    case 'status':
        br_reply(array('ok' => true, 'user' => $user, 'status' => br_status()));

    case 'save_settings':
        $conf = br_conf_write($in, $error);
        if ($conf === false) br_reply(array('ok' => false, 'error' => $error));
        br_reply(array('ok' => true, 'message' => 'Settings saved. They apply at the next boot, or now with "Run restore now".'));

    case 'test_path':
        $rel = isset($in['path']) ? trim((string)$in['path'], " /") : '';
        if (!br_valid_source($rel)) {
            br_reply(array('ok' => false, 'error' => 'The path may only contain letters, digits, ".", "_", "-" and "/" (no ".." parts).'));
        }
        $p = br_paths();
        $full = $p['nas_prog'] . '/' . $rel;
        br_reply(array('ok' => true, 'path' => $rel, 'exists' => is_dir($full), 'is_file' => is_file($full)));

    case 'create_path':
        $rel = isset($in['path']) ? trim((string)$in['path'], " /") : '';
        if (!br_create_source($rel, $error)) br_reply(array('ok' => false, 'error' => $error));
        br_reply(array('ok' => true, 'message' => 'Created ' . br_nas_prog() . '/' . $rel));

    case 'list_path':
        $rel = isset($in['path']) ? trim((string)$in['path'], " /") : '';
        $target = isset($in['target']) ? (string)$in['target'] : BR_DEFAULT_TARGET;
        if (!br_valid_source($rel) || !br_valid_target($target)) {
            br_reply(array('ok' => false, 'error' => 'Invalid path or target.'));
        }
        $rows = br_scan($rel, $target);
        if ($rows === null) br_reply(array('ok' => false, 'error' => 'The folder does not exist.'));
        br_reply(array('ok' => true, 'rows' => $rows));

    case 'save_keys':
        if (!br_save_keys($error)) br_reply(array('ok' => false, 'error' => $error));
        br_reply(array('ok' => true, 'message' => 'Current SSH keys saved.'));

    case 'save_profile':
        if (!br_save_profile($error)) br_reply(array('ok' => false, 'error' => $error));
        br_reply(array('ok' => true, 'message' => 'Current .profile saved.'));

    case 'run_now':
        if (!br_run_now($error)) br_reply(array('ok' => false, 'error' => $error));
        br_reply(array('ok' => true, 'message' => 'Restore finished - see the log below.'));

    default:
        br_reply(array('ok' => false, 'error' => 'Unknown action.'), 400);
}
