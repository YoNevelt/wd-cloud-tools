<?php
// File Browser - JSON API for the page. Every request: POST, from this site (same origin), with the
// X-FileBrowser header. Everything but "whoami" and "signin" needs a signed-in user.
// Upload pieces come as the raw request body: api.php?action=upload_chunk&id=..&offset=..
require __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function fb_reply($data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function fb_fail($msg, $code = 200)
{
    fb_reply(array('ok' => false, 'error' => $msg), $code);
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_SERVER['HTTP_X_FILEBROWSER']) || $_SERVER['HTTP_X_FILEBROWSER'] !== '1' || !fb_same_origin()) {
    fb_fail('Request refused.', 403);
}
@set_time_limit(300);

$action = isset($_GET['action']) ? (string)$_GET['action'] : '';
$in = array();
if ($action !== 'upload_chunk') {
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) fb_fail('Bad request.', 400);
    $action = isset($in['action']) ? (string)$in['action'] : '';
}
$s = function ($k) use (&$in) { return isset($in[$k]) && is_scalar($in[$k]) ? (string)$in[$k] : ''; };

$how = '';
$user = fb_current_user($how);
$error = '';

if ($action === 'signin') {
    if ($user !== '' && $how !== 'test') fb_reply(array('ok' => true));
    $token = fb_sign_in($s('user'), isset($in['pass']) && is_string($in['pass']) ? $in['pass'] : '', $error);
    if ($token === '') fb_fail($error);
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie(FB_COOKIE, $token, array('expires' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict'));
    fb_reply(array('ok' => true));
}

if ($action === 'whoami') {
    if ($user === '') fb_reply(array('ok' => true, 'user' => '', 'version' => FB_VERSION));
    $locs = array();
    foreach (fb_locations($user) as $id => $l) {
        $locs[] = array('id' => $id, 'label' => $l['label'], 'kind' => $l['kind'], 'access' => $l['access'],
            'real' => fb_user_is_admin($user) ? $l['path'] : '');
    }
    fb_reply(array('ok' => true, 'user' => $user, 'admin' => fb_user_is_admin($user), 'how' => $how,
        'version' => FB_VERSION, 'settings' => fb_settings($user), 'locations' => $locs));
}

if ($user === '') fb_fail('Your sign-in has expired. Please sign in again.', 401);

switch ($action) {
    case 'signout':
        fb_sign_out();
        setcookie(FB_COOKIE, '', array('expires' => 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict'));
        fb_reply(array('ok' => true));

    case 'list':
        $r = fb_list($user, $s('loc'), $s('path'), $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'list' => $r));

    case 'tree':
        $r = fb_tree($user, $s('loc'), $s('path'), $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'tree' => $r));

    case 'mkdir':
        if (!fb_mkdir($user, $s('loc'), $s('path'), $s('name'), $error)) fb_fail($error);
        fb_reply(array('ok' => true));

    case 'rename':
        if (!fb_rename($user, $s('loc'), $s('path'), $s('from'), $s('to'), $error)) fb_fail($error);
        fb_reply(array('ok' => true));

    case 'read_text':
        $max = $s('mode') === 'edit' ? FB_TEXT_EDIT_MAX : FB_TEXT_VIEW_MAX;
        $r = fb_read_text($user, $s('loc'), $s('path'), $s('name'), $max, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'file' => $r));

    case 'save_text':
        $t = fb_save_text($user, $s('loc'), $s('path'), $s('name'), isset($in['text']) && is_string($in['text']) ? $in['text'] : null,
            isset($in['mtime']) && $in['mtime'] !== null ? (int)$in['mtime'] : null, $error);
        if ($t === false) fb_fail($error);
        fb_reply(array('ok' => true, 'mtime' => $t));

    case 'conflicts':
        $r = fb_conflicts($user, $s('dest_loc'), $s('dest_path'), isset($in['names']) && is_array($in['names']) ? $in['names'] : array(), $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'conflicts' => $r));

    case 'job_start':
        $j = fb_job_start($user, $in, $error);
        if ($j === null) fb_fail($error);
        fb_reply(array('ok' => true, 'job' => array('id' => $j['id'], 'label' => $j['label'])));

    case 'jobs':
        fb_reply(array('ok' => true, 'jobs' => fb_jobs($user)));

    case 'job_cancel':
        if (!fb_job_cancel($user, $s('id'))) fb_fail('No such job.');
        fb_reply(array('ok' => true));

    case 'settings':
        $r = fb_save_settings($user, isset($in['settings']) ? $in['settings'] : null);
        if ($r === null) fb_fail('The settings could not be saved.');
        fb_reply(array('ok' => true, 'settings' => $r));

    case 'upload_start':
        $r = fb_upload_start($user, $s('loc'), $s('path'), $s('name'), isset($in['size']) && is_int($in['size']) ? $in['size'] : -1,
            $s('policy'), $error);
        if ($r === null) {
            if ($error === 'exists') fb_reply(array('ok' => false, 'exists' => true, 'error' => '"' . $s('name') . '" is already there.'));
            fb_fail($error);
        }
        fb_reply(array('ok' => true, 'upload' => $r));

    case 'upload_chunk':
        $id = isset($_GET['id']) ? (string)$_GET['id'] : '';
        $off = isset($_GET['offset']) && ctype_digit((string)$_GET['offset']) ? (int)$_GET['offset'] : -1;
        $body = fopen('php://input', 'rb');
        $r = fb_upload_chunk($user, $id, $off, $body, $error);
        fclose($body);
        if ($r === false) fb_fail($error);
        if ($error === 'out of step') fb_reply(array('ok' => false, 'resync' => true, 'have' => $r['have']));
        fb_reply(array('ok' => true, 'have' => $r['have']));

    case 'upload_finish':
        $r = fb_upload_finish($user, $s('id'), $error);
        if ($r === false) fb_fail($error);
        fb_reply(array('ok' => true, 'name' => $r['name']));

    case 'upload_abort':
        fb_upload_abort($user, $s('id'));
        fb_reply(array('ok' => true));

    default:
        fb_fail('Unknown action.', 400);
}
