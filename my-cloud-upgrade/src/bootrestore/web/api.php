<?php
// My Cloud Upgrade - JSON API for the settings page. Every request must come from a logged-in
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

function br_result($ok, $message, $error, $extra = array())
{
    br_reply(array_merge($ok ? array('ok' => true, 'message' => $message) : array('ok' => false, 'error' => $error), $extra));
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

$error = '';

// Uploads send the file content as the request body, in pieces; the details are in the URL.
if (isset($_GET['action']) && $_GET['action'] === 'upload') {
    $done = false;
    $ok = br_upload_chunk(
        isset($_GET['path']) ? trim((string)$_GET['path'], ' /') : '',
        isset($_GET['name']) ? (string)$_GET['name'] : '',
        isset($_GET['offset']) ? (int)$_GET['offset'] : -1,
        isset($_GET['total']) ? (int)$_GET['total'] : 0,
        file_get_contents('php://input'),
        !empty($_GET['overwrite']),
        $done,
        $error
    );
    br_reply($ok ? array('ok' => true, 'done' => $done) : array('ok' => false, 'error' => $error, 'exists' => $error === 'exists'));
}

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in) || !isset($in['action']) || !is_string($in['action'])) {
    br_reply(array('ok' => false, 'error' => 'Bad request.'), 400);
}
$path = isset($in['path']) ? trim((string)$in['path'], " /") : '';

switch ($in['action']) {
    case 'status':
        br_reply(array('ok' => true, 'user' => $user, 'status' => br_status()));

    case 'save_settings':
        $fields = array();
        foreach (array('restore_ssh_keys', 'restore_profile', 'link_commands', 'commands_source', 'commands_target') as $k) {
            if (array_key_exists($k, $in)) $fields[$k] = $in[$k];
        }
        $ok = br_conf_write($fields, $error) !== false;
        br_result($ok, 'Settings saved. They apply at the next boot, or now with "Run restore now".', $error);

    case 'save_keys':
        $count = 0;
        $ok = br_save_keys_text(isset($in['text']) ? $in['text'] : '', $count, $error);
        br_result($ok, 'Stored ' . $count . ' key(s).', $error);

    case 'save_profile':
        $ok = br_save_profile_text(isset($in['text']) ? $in['text'] : '', $error);
        br_result($ok, 'Profile stored. It applies at your next SSH login.', $error);

    case 'ssh_mode':
        $mode = isset($in['mode']) ? (string)$in['mode'] : '';
        $ok = br_ssh_apply($mode, $error);
        if ($ok) {
            $ok = br_conf_write(array('ssh_login' => $mode), $error) !== false;
        }
        br_result($ok, $mode === 'key'
            ? 'SSH login is now key only. Open sessions stay connected - test a new login before closing them.'
            : 'SSH login now accepts keys and passwords.', $error);

    case 'test_path':
        if (!br_valid_source($path)) {
            br_result(false, '', 'The path may only contain letters, digits, ".", "_", "-" and "/" (no ".." parts).');
        }
        $p = br_paths();
        $full = $p['nas_prog'] . '/' . $path;
        br_reply(array('ok' => true, 'path' => $path, 'exists' => is_dir($full), 'is_file' => is_file($full)));

    case 'create_path':
        $ok = br_create_source($path, $error);
        br_result($ok, 'Created ' . br_nas_prog() . '/' . $path, $error);

    case 'list_path':
        $target = isset($in['target']) ? (string)$in['target'] : BR_DEFAULT_TARGET;
        if (!br_valid_source($path) || !br_valid_target($target)) {
            br_result(false, '', 'Invalid path or target.');
        }
        $rows = br_scan($path, $target);
        if ($rows === null) br_result(false, '', 'The folder does not exist.');
        br_reply(array('ok' => true, 'rows' => $rows));

    case 'install':
        $installed = array();
        $ok = br_install_archive($path, isset($in['name']) ? (string)$in['name'] : '', !empty($in['remove']), $installed, $error);
        br_result($ok, 'Installed: ' . (count($installed) ? implode(', ', $installed) : 'nothing new')
            . '. Use "Run restore now" to link the new commands.', $error);

    case 'delete':
        $deleted = array();
        $ok = br_delete($path, isset($in['names']) ? $in['names'] : null, $deleted, $error);
        br_result($ok, 'Deleted: ' . implode(', ', $deleted) . '.', $error);

    case 'chmod':
        $ok = br_make_executable($path, isset($in['name']) ? (string)$in['name'] : '', $error);
        br_result($ok, 'Made executable.', $error);

    case 'run_now':
        $ok = br_run_now($error);
        br_result($ok, 'Restore finished - see the log below.', $error);

    default:
        br_reply(array('ok' => false, 'error' => 'Unknown action.'), 400);
}
