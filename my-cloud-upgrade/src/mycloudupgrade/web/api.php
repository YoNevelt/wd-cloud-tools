<?php
// My Cloud Upgrade - JSON API for the settings page. Every request must come from a logged-in
// dashboard administrator, from this page (same origin), as a POST with the X-MyCloudUpgrade header.
require __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function mcu_reply($data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function mcu_result($ok, $message, $error, $extra = array())
{
    mcu_reply(array_merge($ok ? array('ok' => true, 'message' => $message) : array('ok' => false, 'error' => $error), $extra));
}

$user = '';
$denied = mcu_check_admin($user);
if ($denied !== '') {
    mcu_reply(array('ok' => false, 'error' => $denied), 403);
}
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_SERVER['HTTP_X_MYCLOUDUPGRADE']) || $_SERVER['HTTP_X_MYCLOUDUPGRADE'] !== '1'
    || !mcu_same_origin()) {
    mcu_reply(array('ok' => false, 'error' => 'Request refused.'), 403);
}

$error = '';

// Uploads send the file content as the request body, in pieces; the details are in the URL.
if (isset($_GET['action']) && $_GET['action'] === 'upload') {
    $done = false;
    $ok = mcu_upload_chunk(
        isset($_GET['path']) ? trim((string)$_GET['path'], ' /') : '',
        isset($_GET['name']) ? (string)$_GET['name'] : '',
        isset($_GET['offset']) ? (int)$_GET['offset'] : -1,
        isset($_GET['total']) ? (int)$_GET['total'] : 0,
        file_get_contents('php://input'),
        !empty($_GET['overwrite']),
        $done,
        $error
    );
    mcu_reply($ok ? array('ok' => true, 'done' => $done) : array('ok' => false, 'error' => $error, 'exists' => $error === 'exists'));
}

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in) || !isset($in['action']) || !is_string($in['action'])) {
    mcu_reply(array('ok' => false, 'error' => 'Bad request.'), 400);
}
$path = isset($in['path']) ? trim((string)$in['path'], " /") : '';

switch ($in['action']) {
    case 'keepalive':                    // the page reports work in it: the login was refreshed above
        mcu_reply(array('ok' => true));

    case 'status':
        mcu_reply(array('ok' => true, 'user' => $user, 'status' => mcu_status()));

    case 'save_settings':
        $fields = array();
        foreach (array('restore_ssh_keys', 'restore_profile', 'link_commands', 'commands_source', 'commands_target') as $k) {
            if (array_key_exists($k, $in)) $fields[$k] = $in[$k];
        }
        $ok = mcu_conf_write($fields, $error) !== false;
        mcu_result($ok, 'Settings saved. They apply at the next boot, or now with "Run restore now".', $error);

    case 'save_keys':
        $count = 0;
        $ok = mcu_save_keys_text(isset($in['text']) ? $in['text'] : '', $count, $error);
        mcu_result($ok, 'Stored ' . $count . ' key(s).', $error);

    case 'save_profile':
        $ok = mcu_save_profile_text(isset($in['text']) ? $in['text'] : '', $error);
        mcu_result($ok, 'Profile stored. It applies at your next SSH login.', $error);

    case 'ssh_mode':
        $mode = isset($in['mode']) ? (string)$in['mode'] : '';
        $ok = mcu_ssh_apply($mode, $error);
        if ($ok) {
            $ok = mcu_conf_write(array('ssh_login' => $mode), $error) !== false;
        }
        mcu_result($ok, $mode === 'key'
            ? 'SSH login is now key only. Open sessions stay connected - test a new login before closing them.'
            : 'SSH login now accepts keys and passwords.', $error);

    case 'test_path':
        if (!mcu_valid_source($path)) {
            mcu_result(false, '', 'The path may only contain letters, digits, ".", "_", "-" and "/" (no ".." parts).');
        }
        $p = mcu_paths();
        $full = $p['nas_prog'] . '/' . $path;
        mcu_reply(array('ok' => true, 'path' => $path, 'exists' => is_dir($full), 'is_file' => is_file($full)));

    case 'create_path':
        $ok = mcu_create_source($path, $error);
        mcu_result($ok, 'Created ' . mcu_nas_prog() . '/' . $path, $error);

    case 'list_path':
        $target = isset($in['target']) ? (string)$in['target'] : MCU_DEFAULT_TARGET;
        if (!mcu_valid_source($path) || !mcu_valid_target($target)) {
            mcu_result(false, '', 'Invalid path or target.');
        }
        $rows = mcu_scan($path, $target);
        if ($rows === null) mcu_result(false, '', 'The folder does not exist.');
        mcu_reply(array('ok' => true, 'rows' => $rows));

    case 'install':
        $installed = array();
        $ok = mcu_install_archive($path, isset($in['name']) ? (string)$in['name'] : '', !empty($in['remove']), $installed, $error);
        mcu_result($ok, 'Installed: ' . (count($installed) ? implode(', ', $installed) : 'nothing new')
            . '. Use "Run restore now" to link the new commands.', $error);

    case 'delete':
        $deleted = array();
        $ok = mcu_delete($path, isset($in['names']) ? $in['names'] : null, $deleted, $error);
        mcu_result($ok, 'Deleted: ' . implode(', ', $deleted) . '.', $error);

    case 'chmod':
        $ok = mcu_make_executable($path, isset($in['name']) ? (string)$in['name'] : '', $error);
        mcu_result($ok, 'Made executable.', $error);

    case 'run_now':
        $ok = mcu_run_now($error);
        mcu_result($ok, 'Restore finished - see the log below.', $error);

    default:
        mcu_reply(array('ok' => false, 'error' => 'Unknown action.'), 400);
}
