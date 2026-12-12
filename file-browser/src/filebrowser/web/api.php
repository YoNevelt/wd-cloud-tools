<?php
// File Browser - JSON API for the page. Every request: POST, from this site (same origin), with the
// X-FileBrowser header. Everything but "whoami" and "signin" needs a signed-in user.
// Upload pieces: api.php?action=upload_chunk&id=..&offset=..[&as=..], the piece as the form field "chunk"
// (multipart/form-data, like any browser upload) or as the raw request body.
// "as": an administrator working as another user, with that user's rights.
// A PHP error becomes an answer the page can show (instead of an empty "500" page)
ini_set('display_errors', '0');
register_shutdown_function(function () {
    $e = error_get_last();
    if (!$e || !in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR), true)) return;
    if (!headers_sent()) { http_response_code(200); header('Content-Type: application/json; charset=utf-8'); }
    echo json_encode(array('ok' => false, 'error' => 'PHP error on the NAS: ' . $e['message'] . ' (' . basename($e['file']) . ', line ' . $e['line'] . ')'),
        JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
});
require __DIR__ . '/lib.php';
// PHP may still have older copies of these files in its cache right after an update: then drop them
if (!defined('FB_BUILD') || FB_BUILD !== 29) {
    if (function_exists('opcache_invalidate')) foreach (glob(__DIR__ . '/*.php') ?: array() as $f) @opcache_invalidate($f, true);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => false, 'error' => 'The File Browser was just updated. Please reload the page.'));
    exit;
}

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

// the page asks for some things by itself, now and then (the badge on the Download manager button): that is not
// working here, so it keeps neither the app's sign-in nor the dashboard's login alive
if ($action === 'dl_counts' || (in_array($action, array('dl_lists', 'dl_item', 'dl_log'), true) && !empty($in['passive']))) define('FB_PASSIVE', true);
$how = '';
$real = fb_current_user($how);
if ($how === 'dashboard' && !defined('FB_PASSIVE')) fb_dashboard_touch();          // working here keeps the dashboard login alive
$user = $real;
$error = '';
$as = $action === 'upload_chunk' ? (isset($_GET['as']) ? (string)$_GET['as'] : '') : $s('as');
if ($real !== '' && $as !== '') {
    $user = fb_act_as($real, $as, $error);
    if ($user === '') fb_fail($error);
}

if ($action === 'signin') {
    if ($real !== '' && $how !== 'test') fb_reply(array('ok' => true));
    $token = fb_sign_in($s('user'), isset($in['pass']) && is_string($in['pass']) ? $in['pass'] : '', $error);
    if ($token === '') fb_fail($error);
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie(FB_COOKIE, $token, array('expires' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict'));
    fb_reply(array('ok' => true));
}

if ($action === 'whoami') {
    if ($real === '') fb_reply(array('ok' => true, 'user' => '', 'version' => FB_VERSION));
    $locs = array();
    foreach (fb_locations($user) as $id => $l) {
        $locs[] = array('id' => $id, 'label' => $l['label'], 'kind' => $l['kind'], 'access' => $l['access'],
            'real' => fb_user_is_admin($user) ? $l['path'] : '');
    }
    $realAdmin = fb_user_is_admin($real);
    $users = array();
    if ($realAdmin) {
        $list = fb_sign_in_users();
        if (!in_array($real, $list, true)) array_unshift($list, $real);
        foreach ($list as $u) $users[] = array('user' => $u) + fb_user_level($u);
    }
    fb_reply(array('ok' => true, 'user' => $user, 'real' => $real, 'admin' => fb_user_is_admin($user), 'realAdmin' => $realAdmin,
        'how' => $how, 'version' => FB_VERSION, 'settings' => fb_settings($real), 'locations' => $locs, 'users' => $users,
        'owners' => fb_user_is_admin($user) ? fb_owner_choices() : array(), 'host' => (string)gethostname(), 'wget' => fb_wget_info(), 'maxPiece' => fb_max_piece(),
        'missing' => $realAdmin ? fb_missing_functions() : array(), 'others' => $realAdmin ? fb_app_config()['others'] : ''));
}

if ($real === '') fb_fail('Your sign-in has expired. Please sign in again.', 401);
fb_dl_ensure_runner();                                  // the download lists' runner (started at boot; this is in case it stopped)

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

    case 'tar_size':
        $r = fb_tar_size($user, $s('loc'), $s('path'), isset($in['names']) && is_array($in['names']) ? $in['names'] : array(), $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true) + $r);

    case 'wget':
        $r = fb_wget_start($user, $in, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'id' => $r['id']));

    // download lists (dllists.php)
    case 'dl_lists':
        fb_reply(array('ok' => true, 'lists' => fb_dl_lists($user), 'now' => fb_dl_now()));

    case 'dl_counts':
        fb_reply(array('ok' => true, 'counts' => fb_dl_counts($user)));

    case 'dl_add':
        $r = fb_dl_add($user, $in, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true) + $r);

    case 'dl_check_item':
        $r = fb_dl_check_item($user, isset($in['item']) ? $in['item'] : null, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'item' => array('kind' => $r['kind'], 'label' => $r['label'], 'size' => $r['size'])));

    case 'dl_save':
        $r = fb_dl_save_page($user, $in, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'list' => $r));

    case 'dl_cmd':
        if (!fb_dl_cmd($user, $in, $error)) fb_fail($error);
        fb_reply(array('ok' => true, 'message' => $error));

    case 'dl_delete':
        fb_dl_delete($user, $in, $error);
        fb_reply(array('ok' => true, 'message' => $error));

    case 'dl_item':
        $r = fb_dl_item_get($user, $in, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true) + $r);

    case 'dl_item_save':
        $r = fb_dl_item_save($user, $in, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'list' => $r));

    case 'dl_log':
        $r = fb_dl_log_get($user, $in, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true) + $r);

    case 'dl_target_check':
        $r = fb_dl_target_check($user, $in, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true) + $r);

    case 'keepalive':                                                    // the page reports activity: fb_dashboard_touch() did the rest
        fb_reply(array('ok' => true));

    case 'app_config':                                                   // what other users may browse: administrators only
        if (!fb_user_is_admin($real)) fb_fail('Only administrators can change this.');
        fb_reply(array('ok' => true) + fb_save_app_config($in));

    case 'ai_query':
        $r = fb_ai_query($user, $in, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true) + $r);

    case 'ai_start':
        $r = fb_ai_start($user, $in, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'id' => $r['id']));

    case 'search_start':
        $r = fb_search_start($user, $in, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'id' => $r['id']));

    case 'search_status':
        $r = fb_search_status($user, $s('id'), isset($in['from']) ? (int)$in['from'] : 0, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true) + $r);

    case 'read_bytes':
        $r = fb_read_bytes($user, $s('loc'), $s('path'), $s('name'), isset($in['offset']) ? $in['offset'] : 0, isset($in['length']) ? $in['length'] : 65536, $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'bytes' => $r));

    case 'save_text':
        $t = fb_save_text($user, $s('loc'), $s('path'), $s('name'), isset($in['text']) && is_string($in['text']) ? $in['text'] : null,
            isset($in['mtime']) && $in['mtime'] !== null ? (int)$in['mtime'] : null, $error);
        if ($t === false) fb_fail($error);
        fb_reply(array('ok' => true, 'mtime' => $t));

    case 'info':
        $r = fb_info($user, $s('loc'), $s('path'), $s('name'), $error);
        if ($r === null) fb_fail($error);
        fb_reply(array('ok' => true, 'info' => $r));

    case 'chattr':
        if (!fb_chattr($user, $s('loc'), $s('path'), $s('name'), isset($in['mode']) && is_string($in['mode']) ? $in['mode'] : null,
            $s('owner'), $s('group'), !empty($in['recursive']), $error)) fb_fail($error);
        fb_reply(array('ok' => true, 'info' => fb_info($user, $s('loc'), $s('path'), $s('name'), $error)));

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
        $r = fb_save_settings($real, isset($in['settings']) ? $in['settings'] : null);
        if ($r === null) fb_fail('The settings could not be saved.');
        fb_reply(array('ok' => true, 'settings' => $r));

    case 'upload_start':
        $r = fb_upload_start($user, $s('loc'), $s('path'), $s('name'), isset($in['size']) ? $in['size'] : -1,
            $s('policy'), $error, $s('owner'));
        if ($r === null) {
            if ($error === 'exists') fb_reply(array('ok' => false, 'exists' => true, 'error' => '"' . $s('name') . '" is already there.'));
            fb_fail($error);
        }
        fb_reply(array('ok' => true, 'upload' => $r));

    case 'upload_chunk':
        $id = isset($_GET['id']) ? (string)$_GET['id'] : '';
        $off = fb_bytes_arg(isset($_GET['offset']) ? (string)$_GET['offset'] : '');
        if (isset($_FILES['chunk'])) {
            $f = $_FILES['chunk'];
            if (!isset($f['error']) || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                $code = isset($f['error']) ? (int)$f['error'] : -1;
                if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) fb_reply(array('ok' => false, 'smaller' => true, 'error' => 'The piece is too large for PHP here.'));
                fb_fail('The NAS did not receive the piece (upload error ' . $code . ').');
            }
            $body = fopen($f['tmp_name'], 'rb');
        } else {
            $body = fopen('php://input', 'rb');
        }
        if (!$body) fb_fail('The NAS could not read the piece.');
        $r = fb_upload_chunk($user, $id, $off, $body, $error);
        fclose($body);
        if (isset($f['tmp_name'])) @unlink($f['tmp_name']);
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
