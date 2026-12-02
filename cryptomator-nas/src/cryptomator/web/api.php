<?php
// Cryptomator Vaults - JSON API for the page. Every request must come from a logged-in dashboard administrator,
// from this page (same origin), as a POST with the X-Cryptomator header. Passwords are only passed on to the
// Cryptomator CLI through pipes; they are never stored or logged.
require __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function cv_reply($data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function cv_result($ok, $message, $error, $extra = array())
{
    cv_reply(array_merge($ok ? array('ok' => true, 'message' => $message) : array('ok' => false, 'error' => $error), $extra));
}

$user = '';
$denied = cv_check_admin($user);
if ($denied !== '') {
    cv_reply(array('ok' => false, 'error' => $denied), 403);
}
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_SERVER['HTTP_X_CRYPTOMATOR']) || $_SERVER['HTTP_X_CRYPTOMATOR'] !== '1'
    || !cv_same_origin()) {
    cv_reply(array('ok' => false, 'error' => 'Request refused.'), 403);
}

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in) || !isset($in['action']) || !is_string($in['action'])) {
    cv_reply(array('ok' => false, 'error' => 'Bad request.'), 400);
}
@set_time_limit(300);

// one change at a time (two browser tabs, or a double click)
$paths = cv_paths();
if (!is_dir($paths['run'])) @mkdir($paths['run'], 0700, true);
$lock = @fopen($paths['run'] . '/api.lock', 'c');
$readOnly = in_array($in['action'], array('status', 'browse', 'log', 'wait'), true);
if ($lock && !$readOnly) flock($lock, LOCK_EX);

$vaults = cv_vaults();
$error = '';
$v = null;
if (isset($in['id'])) {
    if (!is_string($in['id']) || !isset($vaults[$in['id']])) {
        cv_reply(array('ok' => false, 'error' => 'This vault is no longer in the list - reload the page.'));
    }
    $v = $vaults[$in['id']];
}
function cv_need($v)
{
    if ($v === null) cv_reply(array('ok' => false, 'error' => 'No vault selected.'), 400);
}
$pw = function ($k) use ($in) { return isset($in[$k]) && is_string($in[$k]) ? $in[$k] : ''; };

switch ($in['action']) {
    case 'status':
        cv_reply(array('ok' => true, 'status' => cv_status($user)));

    case 'browse':
        $r = cv_browse(isset($in['path']) ? (string)$in['path'] : '', $error);
        if ($r === null) cv_result(false, '', $error);
        cv_reply(array('ok' => true) + $r);

    case 'mkdir':
        $users = cv_users();
        $owner = isset($in['user'], $users[$in['user']]) ? $users[$in['user']] : null;
        $full = cv_make_folder(isset($in['parent']) ? (string)$in['parent'] : '', isset($in['name']) ? (string)$in['name'] : '', $owner, $error);
        cv_result($full !== '', 'Folder created.', $error, array('path' => $full));

    case 'create':
        $result = array();
        $ok = cv_create($vaults, $in, $result, $error);
        cv_result($ok, 'Vault created.', $error, $result);

    case 'add_existing':
        $id = '';
        $ok = cv_add_existing($vaults, $in, $id, $error);
        cv_result($ok, 'Vault added to the list.', $error, array('id' => $id));

    case 'remove':
        $ids = isset($in['ids']) && is_array($in['ids']) ? $in['ids'] : array();
        $removed = array();
        foreach ($ids as $id) {
            if (!is_string($id) || !isset($vaults[$id])) continue;
            $st = cv_vault_state($vaults, $vaults[$id]);
            if ($st['state'] !== 'locked') {
                cv_result(false, '', 'Lock "' . $vaults[$id]['name'] . '" first.');
            }
            $removed[] = $vaults[$id]['name'];
            unset($vaults[$id]);
        }
        $ok = cv_vaults_save($vaults, $error);
        cv_result($ok, 'Removed from the list: ' . implode(', ', $removed) . '. The vault files were not touched.', $error);

    case 'unlock':
        cv_need($v);
        if (!cv_unlock($vaults, $v, $pw('password'), $error)) cv_result(false, '', $error);
        $st = cv_wait_unlock($vaults, $v, 45);
        if ($st['state'] === 'locked') cv_result(false, '', $st['error'] !== '' ? $st['error'] : cv_unlock_error($v['id']));
        cv_reply(array('ok' => true, 'state' => $st));

    case 'wait':
        cv_need($v);
        $st = cv_wait_unlock($vaults, $v, 20);
        if ($st['state'] === 'locked' && $st['error'] !== '') cv_result(false, '', $st['error']);
        cv_reply(array('ok' => true, 'state' => $st));

    case 'lock':
        cv_need($v);
        $ok = cv_lock($vaults, $v, !empty($in['force']), $error);
        cv_result($ok, '"' . $v['name'] . '" is locked.', $error, array('busy' => !$ok));

    case 'test':
        cv_need($v);
        $info = array();
        $ok = cv_test_open($vaults, $v, $info, $error);
        cv_result($ok, 'The vault opens.', $error, array('info' => $info));

    case 'save':
        cv_need($v);
        $st = cv_vault_state($vaults, $v);
        $old = $v;
        if (isset($in['name'])) {
            $name = trim((string)$in['name']);
            if (!cv_valid_name($name)) cv_result(false, '', 'Invalid vault name.');
            $v['name'] = $name;
        }
        $locked = $st['state'] === 'locked';
        if (!$locked && (isset($in['mount']) || isset($in['user']) || isset($in['read_only']) || $v['name'] !== $old['name'])) {
            cv_result(false, '', 'Lock the vault before changing its name, mount point, user or read-only setting.');
        }
        if (!cv_apply_settings($vaults, $v, $in, $error)) cv_result(false, '', $error);
        $vaults[$v['id']] = $v;
        if (!cv_vaults_save($vaults, $error)) cv_result(false, '', $error);
        $msg = 'Settings saved.';
        if (!$locked && isset($in['share'])) {
            // apply the share right away
            $hadShare = cv_smb_has_share($v['id']);
            if ($hadShare) cv_smb_remove($v['id'], $error);
            if ($v['share']['enabled']) {
                if (!cv_smb_add($vaults, $v, $error)) cv_result(false, '', 'Saved, but the share could not be added: ' . $error);
                $msg = 'Settings saved, the share is available as \\\\' . cv_hostname() . '\\' . $v['share']['name'] . '.';
            } elseif ($hadShare) {
                $msg = 'Settings saved, the share was removed.';
            }
            cv_smb_reload(($hadShare && (!$v['share']['enabled'] || strcasecmp($old['share']['name'], $v['share']['name']) !== 0)) ? $old['share']['name'] : '');
        }
        cv_result(true, $msg, '');

    case 'share_apply':
        cv_need($v);
        $st = cv_vault_state($vaults, $v);
        if ($st['state'] !== 'unlocked' || !$v['share']['enabled']) cv_result(false, '', 'The vault must be unlocked and its share switched on.');
        $ok = cv_smb_add($vaults, $v, $error);
        if ($ok) cv_smb_reload();
        cv_result($ok, 'Share added again.', $error);

    case 'change_password':
        cv_need($v);
        $ok = cv_change_password($v, $pw('old'), $pw('new'), $error);
        cv_result($ok, 'Password changed. The old masterkey file is kept as a backup in the vault folder (masterkey.cryptomator.*.bkup) - '
            . 'it still opens with the OLD password; delete it if that password was compromised.', $error);

    case 'recovery_key':
        cv_need($v);
        $key = '';
        $ok = cv_show_recovery_key($v, $pw('password'), $key, $error);
        cv_result($ok, '', $error, array('recovery_key' => $key));

    case 'recover':
        cv_need($v);
        $st = cv_vault_state($vaults, $v);
        if ($st['state'] !== 'locked') cv_result(false, '', 'Lock the vault first.');
        $ok = cv_recover($v, $pw('recovery_key'), $pw('new'), $error);
        cv_result($ok, 'A new password is set. The old masterkey file is kept as a backup in the vault folder.', $error);

    case 'log':
        cv_need($v);
        cv_reply(array('ok' => true, 'log' => cv_log_tail($v['id'], 60)));

    default:
        cv_reply(array('ok' => false, 'error' => 'Unknown action.'), 400);
}
