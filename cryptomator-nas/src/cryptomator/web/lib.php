<?php
// Cryptomator Vaults (package "cryptomator") - functions shared by the page (index.php) and its API (api.php).
// Compatible with PHP 7.0+ (OS 5 firmware ships PHP 7.4).

define('CV_VERSION', '1.09');
define('CV_NAME', 'Cryptomator Vaults');
define('CV_PKG', 'cryptomator');
define('CV_ADMIN_GROUP', 'administrators');
define('CV_MIN_PASSWORD', 8);           // same as the desktop app
define('CV_CLI_TIMEOUT', 180);          // seconds; key derivation alone takes ~4 s per step on the NAS
define('CV_UNLOCK_TIMEOUT', 120);
define('CV_HEAP', '128m');              // Java heap for each CLI run / unlocked vault

// ---------------------------------------------------------------------------------------------
// Paths

// Test hooks: only honoured on the command line (the test scripts), never in the web server.
function cv_test_env($name)
{
    if (PHP_SAPI !== 'cli') {
        return false;
    }
    $v = getenv($name);
    return ($v === false || $v === '') ? false : $v;
}

function cv_paths()
{
    static $p = null;
    if ($p !== null) return $p;
    $t = cv_test_env('CV_NAS_PROG');
    $np = $t !== false ? rtrim($t, '/') : dirname(dirname(__DIR__));   // cryptomator/web/lib.php -> Nas_Prog
    $root = cv_test_env('CV_ROOT');                                      // prefix for system paths in tests
    $root = $root !== false ? rtrim($root, '/') : '';
    $app = $np . '/' . CV_PKG;
    $data = $np . '/custom/cryptomator';
    $p = array(
        'nas_prog'  => $np,
        'app'       => $app,
        'cli'       => cv_test_env('CV_CLI') !== false ? cv_test_env('CV_CLI') : $app . '/cryptomator-cli/cryptomator-cli',
        'cmrun'     => cv_test_env('CV_CMRUN') !== false ? cv_test_env('CV_CMRUN') : $app . '/bin/cm-run',
        'cmyk'      => cv_test_env('CV_CMYK') !== false ? cv_test_env('CV_CMYK') : $app . '/bin/cm-yk',
        'data'      => $data,
        'conf'      => $data . '/vaults.json',
        'cache'     => $data . '/cache',
        'run'       => $root . '/tmp/cryptomator',
        'automount' => $root . '/mnt/cryptomator',
        'volumes'   => $root . '/mnt/HD',
        'smbconf'   => $root . '/etc/samba/smb.conf',
        'passwd'    => $root . '/etc/passwd',
        'group'     => $root . '/etc/group',
        'mounts'    => cv_test_env('CV_MOUNTS') !== false ? cv_test_env('CV_MOUNTS') : '/proc/mounts',
        'proc'      => '/proc',
        'fuse'      => cv_test_env('CV_FUSE_DEV') !== false ? cv_test_env('CV_FUSE_DEV') : '/dev/fuse',
    );
    return $p;
}

function cv_lines($file)
{
    $l = @file($file, FILE_IGNORE_NEW_LINES);
    return $l === false ? array() : $l;
}

function cv_write_file($path, $text, $mode)
{
    if (!is_dir(dirname($path))) @mkdir(dirname($path), 0755, true);
    $tmp = $path . '.tmp' . getmypid();
    if (@file_put_contents($tmp, $text) === false) return false;
    @chmod($tmp, $mode);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function cv_starts_with($s, $prefix)
{
    return substr($s, 0, strlen($prefix)) === $prefix;
}

// ---------------------------------------------------------------------------------------------
// Access control (the same rules as My Cloud Upgrade)

// Empty string when the logged-in dashboard user is an administrator, otherwise the reason.
function cv_check_admin(&$user)
{
    $user = '';
    $t = cv_test_env('CV_TEST_USER');
    if ($t !== false) {
        $user = $t;
    } else {
        $name = session_name();
        if (!isset($_COOKIE[$name]) || !preg_match('/^[A-Za-z0-9,-]{1,128}$/', $_COOKIE[$name])) {
            return 'Please log in to the NAS dashboard first, then open this page again.';
        }
        session_start(array('read_and_close' => true));
        cv_dashboard_touch();          // working here keeps the dashboard login alive
        if (isset($_SESSION['username']) && is_string($_SESSION['username'])) {
            $user = $_SESSION['username'];
        }
        if ($user === '') {
            return 'Your dashboard login has expired. Please log in again, then reload this page.';
        }
    }
    if (!cv_user_is_admin($user)) {
        return 'You are logged in as "' . $user . '", who is not in the "' . CV_ADMIN_GROUP
            . '" group. Only administrators can use ' . CV_NAME . '.';
    }
    return '';
}

function cv_user_is_admin($user)
{
    $p = cv_paths();
    if (!preg_match('/^[A-Za-z0-9._-]{1,64}$/', $user)) {
        return false;
    }
    $admin_gid = null;
    foreach (cv_lines($p['group']) as $line) {
        $f = explode(':', $line);
        if (count($f) >= 4 && $f[0] === CV_ADMIN_GROUP) {
            $admin_gid = $f[2];
            if (in_array($user, explode(',', $f[3]), true)) {
                return true;
            }
        }
    }
    foreach (cv_lines($p['passwd']) as $line) {
        $f = explode(':', $line);
        if (count($f) >= 4 && $f[0] === $user) {
            return $f[2] === '0' || ($admin_gid !== null && $f[3] === $admin_gid);
        }
    }
    return false;
}

// Blocks requests sent from other web sites while you are logged in (cross-site request forgery).
function cv_same_origin()
{
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin') {
        return false;
    }
    if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== '') {
        $o = parse_url($_SERVER['HTTP_ORIGIN']);
        if (!$o || !isset($o['host'])) return false;
        $origin = strtolower($o['host'] . (isset($o['port']) ? ':' . $o['port'] : ''));
        $host = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : '';
        if ($origin !== $host) return false;
    }
    return true;
}

// ---------------------------------------------------------------------------------------------
// NAS users - the vault's files are written as one of them, like files copied over SMB

// Users that can own vault files: normal accounts (uid 1000..59999). Each with its groups.
function cv_users()
{
    $p = cv_paths();
    $members = array();
    $gnames = array();
    foreach (cv_lines($p['group']) as $line) {
        $f = explode(':', $line);
        if (count($f) < 4 || !ctype_digit($f[2])) continue;
        $gnames[$f[2]] = $f[0];
        foreach (explode(',', $f[3]) as $m) {
            if ($m !== '') $members[$m][] = (int)$f[2];
        }
    }
    $users = array();
    foreach (cv_lines($p['passwd']) as $line) {
        $f = explode(':', $line);
        if (count($f) < 4 || !ctype_digit($f[2]) || !ctype_digit($f[3])) continue;
        $uid = (int)$f[2];
        if ($uid < 1000 || $uid >= 60000 || !preg_match('/^[A-Za-z0-9._-]{1,64}$/', $f[0])) continue;
        $gid = (int)$f[3];
        $groups = isset($members[$f[0]]) ? $members[$f[0]] : array();
        if (!in_array($gid, $groups, true)) array_unshift($groups, $gid);
        $users[$f[0]] = array(
            'name' => $f[0], 'uid' => $uid, 'gid' => $gid, 'groups' => array_values(array_unique($groups)),
            'group' => isset($gnames[(string)$gid]) ? $gnames[(string)$gid] : (string)$gid,
        );
    }
    ksort($users);
    return $users;
}

// ---------------------------------------------------------------------------------------------
// Shares and folders

// Shares of the NAS (from smb.conf), without the ones this app adds: name => path
function cv_shares()
{
    $p = cv_paths();
    $shares = array();
    $section = '';
    $ours = false;
    foreach (cv_lines($p['smbconf']) as $line) {
        if (preg_match('/^# --- cryptomator-vaults begin /', $line)) { $ours = true; continue; }
        if (preg_match('/^# --- cryptomator-vaults end /', $line)) { $ours = false; continue; }
        if ($ours) continue;
        if (preg_match('/^\s*\[([^\]]+)\]\s*$/', $line, $m)) {
            $section = $m[1];
            continue;
        }
        if ($section !== '' && strcasecmp($section, 'global') !== 0
            && preg_match('/^\s*path\s*=\s*(.+?)\s*$/i', $line, $m)) {
            $shares[$section] = $m[1];
        }
    }
    ksort($shares, SORT_FLAG_CASE | SORT_STRING);
    return $shares;
}

// Data volumes: /mnt/HD/HD_a2, HD_b2, ... (HD_a4 etc. are system partitions, mounted noexec)
function cv_volumes()
{
    $p = cv_paths();
    $v = array();
    foreach ((array)@glob($p['volumes'] . '/HD_[a-z]2', GLOB_ONLYDIR) as $d) {
        if ($d) $v[] = $d;
    }
    return $v;
}

// Names never offered when browsing (system folders on the data volume)
function cv_hidden_name($name)
{
    return $name === '' || $name[0] === '.' || in_array($name, array('Nas_Prog', 'lost+found', 'mirrored', 'uploaded', 'Network Trash Folder'), true);
}

// The real path when it is a folder inside a data volume and not inside a hidden system folder; '' otherwise.
function cv_allowed_folder($path)
{
    if (!is_string($path) || $path === '' || $path[0] !== '/' || strpos($path, "\0") !== false) return '';
    $real = realpath($path);
    if ($real === false || !is_dir($real)) return '';
    foreach (cv_volumes() as $vol) {
        $vr = realpath($vol);
        if ($vr === false) continue;
        if ($real === $vr) return $real;
        if (cv_starts_with($real, $vr . '/')) {
            foreach (explode('/', substr($real, strlen($vr) + 1)) as $part) {
                if (cv_hidden_name($part)) return '';
            }
            return $real;
        }
    }
    return '';
}

// Valid name for a vault, a folder or a share-like label: no path characters, not "." / ".."
function cv_valid_name($name, $max = 64)
{
    return is_string($name) && $name !== '.' && $name !== '..' && strlen($name) <= $max
        && preg_match('/^[^\/\\\\:*?"<>|\x00-\x1f]+$/u', $name) && trim($name) === $name;
}

function cv_valid_share_name($name)
{
    return is_string($name) && preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.-]{0,31}$/', $name) && rtrim($name) === $name
        && !in_array(strtolower($name), array('global', 'homes', 'printers', 'ipc$'), true);
}

// Folders (and vaults) inside a folder, for the folder picker. '' = the list of shares.
function cv_browse($path, &$error)
{
    $error = '';
    if ($path === '') {
        $rows = array();
        foreach (cv_shares() as $name => $sp) {
            $real = cv_allowed_folder($sp);
            if ($real === '') continue;
            $rows[] = array('name' => $name, 'path' => $real, 'share' => true, 'vault' => cv_is_vault($real), 'empty' => cv_dir_empty($real));
        }
        return array('path' => '', 'parent' => null, 'rows' => $rows);
    }
    $real = cv_allowed_folder($path);
    if ($real === '') {
        $error = 'This folder cannot be used (it must be inside a share on the data volume).';
        return null;
    }
    $rows = array();
    $h = @opendir($real);
    if ($h === false) {
        $error = 'The folder cannot be read.';
        return null;
    }
    while (($e = readdir($h)) !== false) {
        if ($e === '.' || $e === '..' || cv_hidden_name($e)) continue;
        $full = $real . '/' . $e;
        if (!is_dir($full) || is_link($full)) continue;
        $rows[] = array('name' => $e, 'path' => $full, 'share' => false, 'vault' => cv_is_vault($full), 'empty' => cv_dir_empty($full));
    }
    closedir($h);
    usort($rows, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
    $parent = dirname($real);
    $inShare = false;
    foreach (cv_shares() as $sp) {
        $sr = realpath($sp);
        if ($sr !== false && $sr !== $real && cv_starts_with($real, $sr . '/')) $inShare = true;
    }
    return array('path' => $real, 'parent' => ($inShare && cv_allowed_folder($parent) !== '') ? $parent : '', 'rows' => $rows,
        'vault' => cv_is_vault($real), 'empty' => cv_dir_empty($real));
}

function cv_is_vault($dir)
{
    return is_file($dir . '/vault.cryptomator') || is_file($dir . '/masterkey.cryptomator');
}

function cv_dir_empty($dir)
{
    $h = @opendir($dir);
    if ($h === false) return false;
    while (($e = readdir($h)) !== false) {
        if ($e !== '.' && $e !== '..') {
            closedir($h);
            return false;
        }
    }
    closedir($h);
    return true;
}

// Creates a folder inside an allowed folder, owned by the given user, with SMB-like permissions.
function cv_make_folder($parent, $name, $owner, &$error)
{
    $error = '';
    $real = cv_allowed_folder($parent);
    if ($real === '') { $error = 'That folder cannot be used.'; return ''; }
    if (!cv_valid_name($name) || cv_hidden_name($name)) { $error = 'Invalid folder name.'; return ''; }
    $full = $real . '/' . $name;
    if (file_exists($full)) { $error = '"' . $name . '" already exists.'; return ''; }
    if (!@mkdir($full, 0777)) { $error = 'Could not create the folder.'; return ''; }
    @chmod($full, 0777);
    if ($owner) {
        @chown($full, $owner['uid']);
        @chgrp($full, $owner['gid']);
    }
    return $full;
}

// ---------------------------------------------------------------------------------------------
// The vault list (custom/cryptomator/vaults.json)

function cv_vaults()
{
    $p = cv_paths();
    $raw = @file_get_contents($p['conf']);
    $list = $raw === false ? array() : json_decode($raw, true);
    if (!is_array($list)) return array();
    $out = array();
    foreach ($list as $v) {
        if (is_array($v) && isset($v['id'], $v['name'], $v['path']) && preg_match('/^[a-f0-9]{8}$/', $v['id'])) {
            $out[$v['id']] = cv_vault_defaults($v);
        }
    }
    // every vault has a YubiKey challenge of its own, whether its password uses a key or not (the app does not
    // know which); vaults listed by older versions get one now
    $missing = false;
    foreach ($out as $id => $v) {
        if ($v['challenge'] === '') { $out[$id]['challenge'] = cv_yk_new_challenge(); $missing = true; }
        if (cv_key_change_settle($out[$id])) $missing = true;
    }
    $e = '';
    if ($missing) cv_vaults_save($out, $e);
    return $out;
}

function cv_vault_defaults($v)
{
    $d = array(
        'name' => '', 'path' => '', 'user' => '',
        'mount' => array('mode' => 'auto', 'path' => ''),
        'share' => array('enabled' => false, 'name' => '', 'users' => '', 'read_only' => false, 'browseable' => true),
        'read_only' => false,
        'challenge' => '',          // YubiKey HMAC-SHA1 challenge (hex), for every vault
    );
    if (isset($v['yubikey']['challenge']) && empty($v['challenge'])) $v['challenge'] = $v['yubikey']['challenge'];   // 1.01/1.02
    unset($v['yubikey']);
    if (isset($v['challenge']) && !preg_match('/^[0-9a-f]{2,126}$/', (string)$v['challenge'])) $v['challenge'] = '';
    if (isset($v['pending']) && !(is_array($v['pending']) && isset($v['pending']['challenge'], $v['pending']['before'], $v['pending']['at'])
        && preg_match('/^[0-9a-f]{2,126}$/', (string)$v['pending']['challenge']) && preg_match('/^[0-9a-f]{64}$/', (string)$v['pending']['before']))) unset($v['pending']);
    foreach ($d as $k => $def) {
        if (!isset($v[$k])) {
            $v[$k] = $def;
        } elseif (is_array($def)) {
            $v[$k] = array_merge($def, is_array($v[$k]) ? $v[$k] : array());
        }
    }
    return $v;
}

// A key change in two steps, so the vault and the list cannot get out of step: the new challenge is saved as
// "pending" - with a checksum of the masterkey file - before the vault's key changes, and becomes the vault's
// challenge after. When the app could not finish (the list could not be saved, the NAS lost power), the next
// read of the list does: masterkey file changed - the change happened and the new challenge is the one;
// unchanged for 10 minutes - it did not, and the pending challenge is dropped. Nothing about the key is stored.
function cv_masterkey_sum($v)
{
    $h = @hash_file('sha256', rtrim($v['path'], '/') . '/masterkey.cryptomator');
    return is_string($h) ? $h : '';
}

function cv_key_change_begin(&$vaults, &$v, $challenge, &$error)
{
    $sum = cv_masterkey_sum($v);
    if ($sum === '') { $error = 'The vault\'s masterkey file (masterkey.cryptomator) cannot be read.'; return false; }
    $v['pending'] = array('challenge' => $challenge, 'before' => $sum, 'at' => time());
    $vaults[$v['id']] = $v;
    $e = '';
    if (!cv_vaults_save($vaults, $e)) { $error = 'Nothing was changed: the vault list could not be saved (' . $e . ').'; return false; }
    return true;
}

function cv_key_change_end(&$vaults, &$v, $changed)
{
    if ($changed) $v['challenge'] = $v['pending']['challenge'];
    unset($v['pending']);
    $vaults[$v['id']] = $v;
    $e = '';
    return cv_vaults_save($vaults, $e);
}

function cv_key_change_settle(&$v)
{
    if (empty($v['pending'])) return false;
    $sum = cv_masterkey_sum($v);
    if ($sum === '') return false;                      // the vault cannot be read now (a disk missing): later
    if ($sum !== $v['pending']['before']) { $v['challenge'] = $v['pending']['challenge']; unset($v['pending']); return true; }
    if (time() - (int)$v['pending']['at'] > 600) { unset($v['pending']); return true; }
    return false;
}

function cv_vaults_save($vaults, &$error)
{
    $p = cv_paths();
    $error = '';
    if (!is_dir($p['data']) && !@mkdir($p['data'], 0755, true)) {
        $error = 'Cannot create ' . $p['data'];
        return false;
    }
    $json = json_encode(array_values($vaults), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!cv_write_file($p['conf'], $json . "\n", 0600)) {
        $error = 'Cannot write ' . $p['conf'];
        return false;
    }
    return true;
}

function cv_new_id($vaults)
{
    do {
        $id = bin2hex(random_bytes(4));
    } while (isset($vaults[$id]));
    return $id;
}

// Folder name of a vault's automatic mount point; vaults with the same name get -2, -3, ...
function cv_auto_mount_name($vaults, $v)
{
    $base = trim(preg_replace('/[^A-Za-z0-9._ -]+/', '_', $v['name']), ' .');
    if ($base === '') $base = $v['id'];
    // vaults earlier in the list keep the plain name
    $n = 1;
    foreach ($vaults as $o) {
        if ($o['id'] === $v['id']) break;
        $ob = trim(preg_replace('/[^A-Za-z0-9._ -]+/', '_', $o['name']), ' .');
        if ($o['mount']['mode'] === 'auto' && strcasecmp($ob === '' ? $o['id'] : $ob, $base) === 0) $n++;
    }
    return $n === 1 ? $base : $base . '-' . $n;
}

function cv_mount_path($vaults, $v)
{
    if ($v['mount']['mode'] === 'custom') return $v['mount']['path'];
    return cv_paths()['automount'] . '/' . cv_auto_mount_name($vaults, $v);
}

// Checks a custom mount point: an empty folder in a share, not inside or around the vault itself.
function cv_check_mount_point($path, $vaultPath, &$error)
{
    $error = '';
    $real = cv_allowed_folder($path);
    if ($real === '') {
        $error = 'The mount point must be a folder inside a share.';
        return '';
    }
    foreach (cv_volumes() as $vol) {
        if (realpath($vol) === $real) { $error = 'Choose a folder inside a share, not the whole volume.'; return ''; }
    }
    foreach (cv_shares() as $sp) {
        if (realpath($sp) === $real) { $error = 'Choose a folder inside the share, not the share itself.'; return ''; }
    }
    $vr = realpath($vaultPath);
    if ($vr === false) $vr = $vaultPath;   // a vault that is about to be created
    if ($real === $vr || cv_starts_with($real, $vr . '/') || cv_starts_with($vr, $real . '/')) {
        $error = 'The mount point cannot be inside the vault, nor the vault inside the mount point.';
        return '';
    }
    if (!cv_is_mounted($real) && !cv_dir_empty($real)) {
        $error = 'The mount point folder must be empty.';
        return '';
    }
    return $real;
}

// ---------------------------------------------------------------------------------------------
// Mounts and state

function cv_mount_unescape($s)
{
    return preg_replace_callback('/\\\\([0-7]{3})/', function ($m) { return chr(octdec($m[1])); }, $s);
}

// mount point => fstype, from /proc/mounts
function cv_mounts()
{
    $p = cv_paths();
    $m = array();
    foreach (cv_lines($p['mounts']) as $line) {
        $f = explode(' ', $line);
        if (count($f) >= 3) $m[cv_mount_unescape($f[1])] = $f[2];
    }
    return $m;
}

function cv_is_mounted($path)
{
    $m = cv_mounts();
    return isset($m[$path]);
}

function cv_run_file($id, $what)
{
    return cv_paths()['run'] . '/' . $id . '.' . $what;
}

// cm-run's state file: array('run', watcher, program) / array('exit', code) / null
function cv_state_file($id)
{
    $s = trim((string)@file_get_contents(cv_run_file($id, 'state')));
    if (preg_match('/^run (\d+) (\d+)$/', $s, $m)) return array('run', (int)$m[1], (int)$m[2]);
    if (preg_match('/^exit (\d+)$/', $s, $m)) return array('exit', (int)$m[1]);
    return null;
}

function cv_kill($pid, $signal)
{
    $pid = (int)$pid;
    if ($pid <= 1) return;
    if (function_exists('posix_kill')) {
        @posix_kill($pid, $signal);
    } else {
        exec('kill -' . (int)$signal . ' ' . $pid . ' 2>/dev/null');
    }
}

function cv_pid_alive($pid)
{
    if ($pid <= 1) return false;
    $cmd = @file_get_contents(cv_paths()['proc'] . '/' . $pid . '/cmdline');
    return $cmd !== false && strpos($cmd, 'nas-mount') !== false;
}

// The last lines of the vault's unlock log, without Java noise
function cv_log_tail($id, $lines = 12)
{
    $out = array();
    foreach (cv_lines(cv_run_file($id, 'log')) as $l) {
        if (preg_match('/^(Picked up|WARNING: )/', $l) || trim($l) === '') continue;
        $out[] = preg_replace('/\x1b\[[0-9;]*m/', '', $l);
    }
    return implode("\n", array_slice($out, -$lines));
}

// The reason why the last unlock failed, in words
function cv_unlock_error($id)
{
    $log = cv_log_tail($id, 40);
    if (preg_match('/Wrong passphrase/i', $log)) return 'Wrong password.';
    if (preg_match('/^Error: (.*?)( \(use -v for details\))?$/m', $log, $m)) return $m[1];
    if (preg_match('/cm-run: (.*)$/m', $log, $m) && strpos($m[1], 'program ended') === false) return $m[1];
    return 'Unlocking failed - see the log.';
}

// Current state of a vault: locked | unlocking | unlocked (+ details)
function cv_vault_state($vaults, $v)
{
    $mp = cv_mount_path($vaults, $v);
    $mounts = cv_mounts();
    $mounted = isset($mounts[$mp]) && cv_starts_with($mounts[$mp], 'fuse');
    $st = cv_state_file($v['id']);
    $running = $st !== null && $st[0] === 'run' && cv_pid_alive($st[2]);
    // the watcher (cm-run) still runs after the program ended: it is unmounting and about to write "exit <code>"
    $finishing = !$running && $st !== null && $st[0] === 'run' && cv_pid_alive($st[1]);
    $ready = strpos((string)@file_get_contents(cv_run_file($v['id'], 'log')), 'FUSE connection ready') !== false;
    $r = array('state' => 'locked', 'mount' => $mp, 'mounted' => $mounted, 'pid' => $running ? $st[2] : 0, 'error' => '',
        'share_active' => cv_smb_has_share($v['id']));
    if ($running && $mounted) {
        $r['state'] = $ready ? 'unlocked' : 'unlocking';
    } elseif ($running) {
        $r['state'] = 'unlocking';
    } elseif ($finishing) {
        $r['state'] = $ready ? 'locking' : 'unlocking';
    } elseif ($st !== null && $st[0] === 'exit' && $st[1] !== 0 && !$mounted) {
        if (file_exists(cv_run_file($v['id'], 'lockreq'))) {
            // locked on purpose (Lock, Force lock, app disabled) - not an error, whatever the exit code
        } elseif ($ready) {
            $r['error'] = 'The vault was locked unexpectedly (its program ended with code ' . $st[1] . ') - see the log.';
        } else {
            $r['error'] = cv_unlock_error($v['id']);
        }
    }
    if ($mounted && !$running && !$finishing) $r['state'] = 'stale';      // mount left behind without a program
    if (!cv_is_vault($v['path'])) $r['missing'] = true;
    return $r;
}

// ---------------------------------------------------------------------------------------------
// Running the CLI (as the vault's user, through cm-run)

function cv_user_args($user, &$error)
{
    $users = cv_users();
    if (!isset($users[$user])) {
        $error = 'The user "' . $user . '" does not exist on this NAS.';
        return null;
    }
    $u = $users[$user];
    return array('--uid', (string)$u['uid'], '--gid', (string)$u['gid'], '--groups', implode(',', $u['groups']));
}

function cv_cmd($args)
{
    return implode(' ', array_map('escapeshellarg', $args));
}

function cv_env()
{
    $p = cv_paths();
    if (!is_dir($p['cache'])) {
        @mkdir($p['cache'], 0777, true);
        @chmod($p['cache'], 0777);
    }
    return array(
        'PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
        'LANG' => 'C.UTF-8',
        'HOME' => $p['cache'],
        'CM_CLI_XMX' => CV_HEAP,
        'CM_CLI_CDS_DIR' => $p['cache'],
    ) + (cv_test_env('CV_EXTRA_ENV') !== false ? json_decode(cv_test_env('CV_EXTRA_ENV'), true) : array());
}

// Runs the CLI as $user; $input is written to its standard input (passwords, one per line).
// Returns the exit code; $out gets the output without Java's start-up noise.
function cv_cli($user, $cliArgs, $input, &$out, &$error)
{
    $p = cv_paths();
    $out = '';
    $error = '';
    $ua = cv_user_args($user, $error);
    if ($ua === null) return -1;
    if (!is_executable($p['cmrun']) || !is_file($p['cli'])) {
        $error = 'The app is incomplete (cm-run or cryptomator-cli missing) - please reinstall it.';
        return -1;
    }
    $cmd = cv_cmd(array_merge(array($p['cmrun']), $ua, array('--umask', '000', '--', $p['cli']), $cliArgs)) . ' 2>&1';
    $proc = proc_open($cmd, array(0 => array('pipe', 'r'), 1 => array('pipe', 'w')), $pipes, $p['cache'], cv_env());
    if (!is_resource($proc)) {
        $error = 'Could not start the Cryptomator CLI.';
        return -1;
    }
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    $start = time();
    while (!feof($pipes[1])) {
        $r = array($pipes[1]);
        $w = null;
        $x = null;
        if (@stream_select($r, $w, $x, 1) > 0) {
            $out .= (string)fread($pipes[1], 65536);
        }
        if (time() - $start > CV_CLI_TIMEOUT) {
            proc_terminate($proc);
            $error = 'The Cryptomator CLI did not finish in time.';
            break;
        }
    }
    fclose($pipes[1]);
    $rc = proc_close($proc);
    $lines = array();
    foreach (explode("\n", preg_replace('/\x1b\[[0-9;]*m/', '', $out)) as $l) {
        $l = preg_replace('/^Enter value for [^:]*: */', '', $l);
        if (preg_match('/^(Picked up|WARNING: )/', $l) || trim($l) === '') continue;
        $lines[] = rtrim($l);
    }
    $out = implode("\n", $lines);
    if ($rc !== 0 && $error === '') $error = cv_cli_error($out);
    return $rc;
}

function cv_cli_error($out)
{
    if (preg_match('/Wrong passphrase|current passphrase is wrong/i', $out)) return 'Wrong password.';
    if (preg_match('/ERROR\s+\S+\s+-\s+(.*)$/m', $out, $m)) return trim($m[1]);
    if (preg_match('/^Error: (.*?)( \(use -v for details\))?$/m', $out, $m)) return $m[1];
    if (preg_match('/^cm-run: (.*)$/m', $out, $m)) return $m[1];
    return 'The Cryptomator CLI failed: ' . substr($out, -300);
}

function cv_password_ok($pw, &$error)
{
    $error = '';
    if (!is_string($pw) || $pw === '') {
        $error = 'Please enter a password.';
    } elseif (strpos($pw, "\n") !== false || strpos($pw, "\r") !== false || strpos($pw, "\0") !== false) {
        $error = 'The password cannot contain line breaks.';
    } elseif (strlen($pw) > 1000) {
        $error = 'The password is too long.';
    }
    return $error === '';
}

// ---------------------------------------------------------------------------------------------
// YubiKey: HMAC-SHA1 challenge-response (bin/cm-yk talks to the key plugged into the NAS).
// Every vault has a random challenge of its own (in vaults.json, not secret). A password that uses a YubiKey is the
// key's 20-byte response in hex (40 characters), then the typed part, if any - so the vault opens anywhere: with
// the key (ykman otp calculate SLOT CHALLENGE) or with the seed. Which vaults use a key, and which slot, only the
// user knows.

// Runs cm-yk; returns its JSON answer (null with $error when it failed).
function cv_yk_run($args, $input, &$error, $timeout = 45)
{
    $p = cv_paths();
    $error = '';
    if (!is_executable($p['cmyk'])) { $error = 'The app is incomplete (cm-yk missing) - please reinstall it.'; return null; }
    $proc = proc_open(cv_cmd(array_merge(array($p['cmyk']), $args)), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
        $pipes, '/', array('PATH' => '/usr/sbin:/usr/bin:/sbin:/bin'));
    if (!is_resource($proc)) { $error = 'Could not start cm-yk.'; return null; }
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $out = '';
    $start = time();
    while (!feof($pipes[1])) {
        $r = array($pipes[1]);
        $w = null;
        $x = null;
        if (@stream_select($r, $w, $x, 1) > 0) $out .= (string)fread($pipes[1], 8192);
        if (time() - $start > $timeout) { proc_terminate($proc); break; }
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $j = json_decode(trim($out), true);
    if (!is_array($j) || !isset($j['ok'])) { $error = 'YubiKey: no answer from cm-yk.'; return null; }
    if (!$j['ok']) { $error = 'YubiKey: ' . (isset($j['error']) ? $j['error'] : 'failed') . '.'; return null; }
    return $j;
}

// Is a YubiKey plugged in? (only looks at the USB devices, does not talk to the key)
// How many YubiKeys are plugged in (only looks at the USB devices, does not talk to the keys)
function cv_yk_present()
{
    $e = '';
    $j = cv_yk_run(array('find'), '', $e, 10);
    return $j !== null && isset($j['count']) ? (int)$j['count'] : 0;
}

// Every key plugged in, each with its status: id (USB port), product, version, serial, slot1, slot2 - or error
function cv_yk_list(&$error)
{
    $j = cv_yk_run(array('list'), '', $error);
    return $j !== null && isset($j['keys']) && is_array($j['keys']) ? $j['keys'] : null;
}

// --key ID for cm-yk: the key the user chose (needed when more than one is plugged in)
function cv_yk_key_args($key)
{
    return is_string($key) && preg_match('/^[A-Za-z0-9.:-]{1,32}$/', $key) ? array('--key', $key) : array();
}

function cv_yk_slot($slot)
{
    $slot = is_numeric($slot) ? (int)$slot : 0;
    return ($slot === 1 || $slot === 2) ? $slot : 0;
}

// The key's response (hex) to a challenge (hex); '' with $error
function cv_yk_response($slot, $challenge, $key, &$error)
{
    $j = cv_yk_run(array_merge(array('chal', (string)$slot), cv_yk_key_args($key)), $challenge . "\n", $error, 60);
    return $j !== null && isset($j['response']) && preg_match('/^[0-9a-f]{40}$/', $j['response']) ? $j['response'] : '';
}

// 32 random bytes, the last one not 0 (so ykchalresp's zero padding and ykman's agree)
function cv_yk_new_challenge()
{
    return bin2hex(random_bytes(31) . chr(random_int(1, 255)));
}

// Writes an HMAC-SHA1 challenge-response configuration with $seed (40 hex digits) to a slot, then checks that
// the key answers as the secret says.
function cv_yk_program($slot, $seed, $touch, $overwrite, $key, &$error)
{
    $slot = cv_yk_slot($slot);
    if (!$slot) { $error = 'Choose slot 1 or 2.'; return false; }
    $seed = strtolower(preg_replace('/\s+/', '', (string)$seed));
    if (!preg_match('/^[0-9a-f]{40}$/', $seed)) { $error = 'The secret must be 40 hex digits (20 bytes: 0-9, a-f).'; return false; }
    $args = array_merge(array('program', (string)$slot), cv_yk_key_args($key));
    if ($touch) $args[] = '--touch';
    if ($overwrite) $args[] = '--overwrite';
    if (cv_yk_run($args, $seed . "\n", $error) === null) return false;
    $ch = cv_yk_new_challenge();
    $r = cv_yk_response($slot, $ch, $key, $error);
    if ($r === '') { $error = 'The slot was written, but the test failed: ' . $error; return false; }
    if (function_exists('hash_hmac') && !hash_equals(hash_hmac('sha1', hex2bin($ch), hex2bin($seed)), $r)) {
        $error = 'The slot was written, but the key does not answer as the secret says.';
        return false;
    }
    return true;
}

// The app does not know whether a vault's password uses a YubiKey: the user says it each time by ticking a slot.
// With a slot, the password is the key's response to the vault's challenge followed by the typed text (which may
// be empty); without, it is the typed text.

// The key the page chose: $in[<prefix>yubikey_key] for $in[<prefix>yubikey_slot]
function cv_yk_key_of($in, $slotKey)
{
    $k = substr($slotKey, 0, -4) . 'key';
    return isset($in[$k]) && is_string($in[$k]) ? $in[$k] : '';
}

// The current password from the page: $in[$pwKey] typed, $in[$slotKey] 0, 1 or 2 (and the key, see above).
// null with $error.
function cv_secret_now($v, $in, $pwKey, $slotKey, &$error)
{
    $error = '';
    $typed = isset($in[$pwKey]) && is_string($in[$pwKey]) ? $in[$pwKey] : '';
    $slot = cv_yk_slot(isset($in[$slotKey]) ? $in[$slotKey] : 0);
    if (!$slot) return cv_password_ok($typed, $error) ? $typed : null;
    if ($typed !== '' && !cv_password_ok($typed, $error)) return null;
    $r = cv_yk_response($slot, $v['challenge'], cv_yk_key_of($in, $slotKey), $error);
    return $r === '' ? null : $r . $typed;
}

// A new password from the page, for the challenge $challenge: $in[$slotKey] 0 (typed password only, at least
// CV_MIN_PASSWORD characters) or 1/2 (the key's response, then the typed text, which may be empty). null with $error.
function cv_secret_new($in, $pwKey, $slotKey, $challenge, &$error)
{
    $error = '';
    $typed = isset($in[$pwKey]) && is_string($in[$pwKey]) ? $in[$pwKey] : '';
    $slot = cv_yk_slot(isset($in[$slotKey]) ? $in[$slotKey] : 0);
    if (!$slot) {
        if (!cv_password_ok($typed, $error)) return null;
        if (strlen($typed) < CV_MIN_PASSWORD) { $error = 'The password must have at least ' . CV_MIN_PASSWORD . ' characters.'; return null; }
        return $typed;
    }
    if ($typed !== '' && !cv_password_ok($typed, $error)) return null;
    $r = cv_yk_response($slot, $challenge, cv_yk_key_of($in, $slotKey), $error);
    return $r === '' ? null : $r . $typed;
}

// Copies of older masterkey files (masterkey.cryptomator.<hash>.bkup, left by a password change or a reset):
// each still opens the vault with the key it was made with. A copy identical to the current masterkey file
// opens with the current key only - that one is a harmless backup and stays.
function cv_old_key_backups($v)
{
    $dir = $v['path'];
    $cur = @file_get_contents($dir . '/masterkey.cryptomator');
    $out = array();
    foreach ((array)@scandir($dir) as $n) {
        if (!is_string($n) || !preg_match('/^masterkey\.cryptomator\.[0-9A-Za-z]{1,64}\.bkup$/', $n)) continue;
        $f = $dir . '/' . $n;
        if (is_link($f) || !is_file($f)) continue;
        if ($cur !== false && @file_get_contents($f) === $cur) continue;
        $out[] = $n;
    }
    sort($out);
    return $out;
}

function cv_delete_old_key_backups($v, &$deleted, &$error)
{
    $deleted = 0;
    $error = '';
    foreach (cv_old_key_backups($v) as $n) {
        if (!@unlink($v['path'] . '/' . $n)) { $error = 'Could not delete ' . $n . '.'; return false; }
        $deleted++;
    }
    return true;
}

// ---------------------------------------------------------------------------------------------
// Vault actions

function cv_create($vaults, $in, &$result, &$error)
{
    $result = array();
    $users = cv_users();
    $name = isset($in['name']) ? trim((string)$in['name']) : '';
    $parent = isset($in['parent']) ? (string)$in['parent'] : '';
    $user = isset($in['user']) ? (string)$in['user'] : '';
    if (!cv_valid_name($name) || cv_hidden_name($name)) { $error = 'Please choose another vault name (no / \\ : * ? " < > |).'; return false; }
    if (!isset($users[$user])) { $error = 'Choose the user the vault\'s files belong to.'; return false; }
    $real = cv_allowed_folder($parent);
    if ($real === '') { $error = 'Choose where to store the vault (a folder in a share).'; return false; }
    $path = $real . '/' . $name;
    if (file_exists($path)) { $error = '"' . $path . '" already exists - choose another name or location.'; return false; }

    $v = cv_vault_defaults(array('id' => cv_new_id($vaults), 'name' => $name, 'path' => $path, 'user' => $user));
    if (!cv_apply_settings($vaults, $v, $in, $error)) return false;
    $v['challenge'] = cv_yk_new_challenge();
    $pw = cv_secret_new($in, 'password', 'yubikey_slot', $v['challenge'], $error);
    if ($pw === null) return false;

    // the vault is listed (with its challenge) before it is made: a vault whose password uses a YubiKey must
    // never exist without its challenge on disk
    $vaults[$v['id']] = $v;
    $saveError = '';
    if (!cv_vaults_save($vaults, $saveError)) { $error = 'Nothing was created: the vault list could not be saved (' . $saveError . ').'; return false; }
    $args = array('create', '--password:stdin');
    if (!empty($in['recovery_key'])) $args[] = '--print-recovery-key';
    $args[] = $path;
    $out = '';
    $rc = cv_cli($user, $args, $pw . "\n", $out, $error);
    if ($rc !== 0) {
        if ($error === '') $error = 'Creating the vault failed.';
        unset($vaults[$v['id']]);
        cv_vaults_save($vaults, $saveError);
        return false;
    }
    if (!empty($in['recovery_key'])) {
        if (!preg_match('/^Recovery key: ((?:[a-z]+ ){43}[a-z]+)$/m', $out, $m)) {
            $error = 'The vault was created, but its recovery key could not be read.';
        } else {
            $result['recovery_key'] = $m[1];
        }
    }
    $result['id'] = $v['id'];
    return true;
}

// Mount point, share, user and read-only settings from the page, checked. Changes $v.
function cv_apply_settings($vaults, &$v, $in, &$error)
{
    $error = '';
    $users = cv_users();
    if (isset($in['user'])) {
        if (!isset($users[$in['user']])) { $error = 'Unknown user.'; return false; }
        $v['user'] = (string)$in['user'];
    }
    if (isset($in['read_only'])) $v['read_only'] = !empty($in['read_only']);
    if (isset($in['mount']) && is_array($in['mount'])) {
        $mode = isset($in['mount']['mode']) && $in['mount']['mode'] === 'custom' ? 'custom' : 'auto';
        $mp = '';
        if ($mode === 'custom') {
            $mp = cv_check_mount_point(isset($in['mount']['path']) ? (string)$in['mount']['path'] : '', $v['path'], $error);
            if ($mp === '') return false;
            foreach ($vaults as $o) {
                if ($o['id'] !== $v['id'] && $o['mount']['mode'] === 'custom' && $o['mount']['path'] === $mp) {
                    $error = 'The vault "' . $o['name'] . '" already uses this mount point.';
                    return false;
                }
            }
        }
        $v['mount'] = array('mode' => $mode, 'path' => $mp);
    }
    if (isset($in['share']) && is_array($in['share'])) {
        $s = $in['share'];
        $share = array(
            'enabled' => !empty($s['enabled']),
            'name' => isset($s['name']) ? trim((string)$s['name']) : '',
            'users' => isset($s['users']) ? trim((string)$s['users']) : '',
            'read_only' => !empty($s['read_only']),
            'browseable' => !isset($s['browseable']) || !empty($s['browseable']),
        );
        if ($share['enabled']) {
            if (!cv_valid_share_name($share['name'])) {
                $error = 'Share name: 1 to 32 letters, digits, spaces, "_", "." or "-", starting with a letter or digit.';
                return false;
            }
            foreach (cv_shares() as $sn => $sp) {
                if (strcasecmp($sn, $share['name']) === 0) { $error = 'There is already a share called "' . $sn . '".'; return false; }
            }
            foreach ($vaults as $o) {
                if ($o['id'] !== $v['id'] && $o['share']['enabled'] && strcasecmp($o['share']['name'], $share['name']) === 0) {
                    $error = 'The vault "' . $o['name'] . '" already uses the share name "' . $share['name'] . '".';
                    return false;
                }
            }
            $list = array();
            foreach (preg_split('/[\s,]+/', $share['users'], -1, PREG_SPLIT_NO_EMPTY) as $u) {
                if (!isset($users[$u])) { $error = 'Share users: "' . $u . '" is not a user of this NAS.'; return false; }
                $list[] = $u;
            }
            if (!$list) { $error = 'Name at least one user who may open the share.'; return false; }
            $share['users'] = implode(', ', array_unique($list));
        }
        $v['share'] = $share;
    }
    return true;
}

function cv_add_existing($vaults, $in, &$id, &$error)
{
    $users = cv_users();
    $path = cv_allowed_folder(isset($in['path']) ? (string)$in['path'] : '');
    if ($path === '' || !cv_is_vault($path)) { $error = 'Choose a vault folder (one that holds vault.cryptomator).'; return false; }
    foreach ($vaults as $o) {
        if (realpath($o['path']) === $path) { $error = 'This vault is already in the list as "' . $o['name'] . '".'; return false; }
    }
    $user = isset($in['user']) ? (string)$in['user'] : '';
    if (!isset($users[$user])) { $error = 'Choose the user the vault\'s files belong to.'; return false; }
    $v = cv_vault_defaults(array('id' => cv_new_id($vaults), 'name' => basename($path), 'path' => $path, 'user' => $user, 'challenge' => cv_yk_new_challenge()));
    if (!cv_apply_settings($vaults, $v, $in, $error)) return false;
    $vaults[$v['id']] = $v;
    if (!cv_vaults_save($vaults, $error)) return false;
    $id = $v['id'];
    return true;
}

function cv_unlock($vaults, $v, $pw, &$error)
{
    $p = cv_paths();
    $error = '';
    if (!cv_password_ok($pw, $error)) return false;
    $st = cv_vault_state($vaults, $v);
    if (in_array($st['state'], array('unlocked', 'unlocking', 'locking'), true)) { $error = 'The vault is already unlocked.'; return false; }
    if (!empty($st['missing'])) { $error = 'The vault folder ' . $v['path'] . ' is missing.'; return false; }
    if (!file_exists($p['fuse'])) { $error = 'FUSE is not available on this NAS (' . $p['fuse'] . ' is missing).'; return false; }
    $mp = $st['mount'];
    if (cv_is_mounted($mp)) {
        if ($st['state'] === 'stale') {
            exec('umount -l ' . escapeshellarg($mp) . ' 2>&1');
        } else {
            $error = 'Something else is mounted on ' . $mp . '.';
            return false;
        }
    }
    if ($v['mount']['mode'] === 'auto') {
        if (!is_dir($mp) && !@mkdir($mp, 0755, true)) { $error = 'Cannot create the mount point ' . $mp . '.'; return false; }
    } else {
        $chk = cv_check_mount_point($mp, $v['path'], $error);
        if ($chk === '') return false;
    }
    $ua = cv_user_args($v['user'], $error);
    if ($ua === null) return false;
    if (!is_dir($p['run'])) @mkdir($p['run'], 0700, true);
    @unlink(cv_run_file($v['id'], 'state'));
    @unlink(cv_run_file($v['id'], 'lockreq'));
    @file_put_contents(cv_run_file($v['id'], 'mount'), $mp);   // for lockall.sh (app disabled / removed)
    $log = cv_run_file($v['id'], 'log');
    @file_put_contents($log, date('Y-m-d H:i:s') . " unlocking {$v['path']} on $mp\n");
    $args = array_merge(array($p['cmrun']), $ua, array('--umask', '000', '--mount', $mp,
        '--fsname', 'cryptomator:' . preg_replace('/[^A-Za-z0-9._-]/', '_', $v['name']),
        '--state', cv_run_file($v['id'], 'state')));
    if ($v['read_only']) $args[] = '--read-only';
    $args = array_merge($args, array('--', $p['cli'], 'nas-mount', '--password:file=/proc/self/fd/3'));
    if ($v['read_only']) $args[] = '--read-only';
    $args[] = $v['path'];
    $proc = proc_open(cv_cmd($args), array(0 => array('pipe', 'r'), 1 => array('file', $log, 'a'), 2 => array('file', $log, 'a')),
        $pipes, $p['cache'], cv_env());
    if (!is_resource($proc)) { $error = 'Could not start the unlock.'; return false; }
    fwrite($pipes[0], $pw);
    fclose($pipes[0]);
    $rc = proc_close($proc);
    if ($rc !== 0) {
        $error = cv_unlock_error($v['id']);
        return false;
    }
    return true;
}

// Waits until the vault is unlocked or the unlock failed (for the page, which asks again while "unlocking").
// Once unlocked, the vault's share is added when it is switched on.
function cv_wait_unlock($vaults, $v, $seconds)
{
    $end = time() + $seconds;
    do {
        $st = cv_vault_state($vaults, $v);
        if ($st['state'] !== 'unlocking' && $st['state'] !== 'locking') break;
        usleep(500000);
    } while (time() < $end);
    if ($st['state'] === 'unlocked' && $v['share']['enabled'] && !$st['share_active']) {
        $err = '';
        if (cv_smb_add($vaults, $v, $err)) {
            cv_smb_reload();
            $st['share_active'] = true;
        } else {
            $st['error'] = 'Unlocked, but the share could not be added: ' . $err;
        }
    }
    return $st;
}

// Locks the vault: removes its share, unmounts. Refuses while files are open unless $force.
function cv_lock($vaults, $v, $force, &$error)
{
    $error = '';
    $st = cv_vault_state($vaults, $v);
    @file_put_contents(cv_run_file($v['id'], 'lockreq'), date('Y-m-d H:i:s') . "\n");   // the program's exit is no error
    $hadShare = cv_smb_has_share($v['id']);
    if ($hadShare) {
        cv_smb_remove($v['id'], $error);
        if ($error !== '') return false;
        cv_smb_reload($v['share']['name']);
    }
    $mp = $st['mount'];
    if ($st['mounted']) {
        // Samba lets go of the folder a moment after its share was closed - try for a few seconds
        for ($try = 0; $try < 8; $try++) {
            $out = array();
            $rc = 1;
            exec('umount ' . escapeshellarg($mp) . ' 2>&1', $out, $rc);
            if ($rc === 0 || !cv_is_mounted($mp)) break;
            usleep(500000);
        }
        if ($rc !== 0 && cv_is_mounted($mp)) {
            if (!$force) {
                @unlink(cv_run_file($v['id'], 'lockreq'));
                // still unlocked: give the share back
                $e2 = '';
                if ($hadShare && cv_smb_add($vaults, $v, $e2)) cv_smb_reload();
                $error = 'The vault is still in use (open files or folders, e.g. over the network or an SSH session in '
                    . $mp . '). Close them, or use "Force lock".';
                return false;
            }
            exec('umount -l ' . escapeshellarg($mp) . ' 2>&1');
            if ($st['pid']) {
                usleep(500000);
                cv_kill($st['pid'], 15);
            }
        }
    } elseif ($st['pid']) {
        // still starting (or hanging): stop it
        cv_kill($st['pid'], 15);
    }
    // wait for the program to finish writing
    for ($i = 0; $i < 40; $i++) {
        $s = cv_state_file($v['id']);
        if ($s === null || $s[0] !== 'run' || !cv_pid_alive($s[2])) break;
        usleep(250000);
    }
    if ($v['mount']['mode'] === 'auto' && is_dir($mp) && !cv_is_mounted($mp)) {
        @rmdir($mp);
        @rmdir(dirname($mp));   // /mnt/cryptomator, if empty
    }
    return true;
}

function cv_change_password($v, $old, $new, &$error)
{
    if (!cv_password_ok($old, $error) || !cv_password_ok($new, $error)) return false;
    $out = '';
    return cv_cli($v['user'], array('change-password', '--password:stdin', '--new-password:stdin', $v['path']),
        $old . "\n" . $new . "\n", $out, $error) === 0;
}

function cv_show_recovery_key($v, $pw, &$key, &$error)
{
    $key = '';
    if (!cv_password_ok($pw, $error)) return false;
    $out = '';
    if (cv_cli($v['user'], array('show-recovery-key', '--password:stdin', $v['path']), $pw . "\n", $out, $error) !== 0) return false;
    if (!preg_match('/^Recovery key: ((?:[a-z]+ ){43}[a-z]+)$/m', $out, $m)) { $error = 'The recovery key could not be read.'; return false; }
    $key = $m[1];
    return true;
}

function cv_recover($v, $recoveryKey, $new, &$error)
{
    $words = preg_split('/\s+/', strtolower(trim((string)$recoveryKey)), -1, PREG_SPLIT_NO_EMPTY);
    if (count($words) !== 44 || preg_grep('/[^a-z]/', $words)) { $error = 'A recovery key has 44 words (letters only).'; return false; }
    if (!cv_password_ok($new, $error)) return false;
    $out = '';
    return cv_cli($v['user'], array('recover', '--recovery-key:stdin', '--new-password:stdin', $v['path']),
        implode(' ', $words) . "\n" . $new . "\n", $out, $error) === 0;
}

// A quick look into the unlocked vault: number of entries at its top level
function cv_test_open($vaults, $v, &$info, &$error)
{
    $st = cv_vault_state($vaults, $v);
    if ($st['state'] !== 'unlocked') { $error = 'The vault is not unlocked.'; return false; }
    $h = @opendir($st['mount']);
    if ($h === false) { $error = 'The unlocked vault cannot be read.'; return false; }
    $n = 0;
    while (($e = readdir($h)) !== false) {
        if ($e !== '.' && $e !== '..') $n++;
    }
    closedir($h);
    $free = @disk_free_space($st['mount']);
    $info = array('entries' => $n, 'free' => $free === false ? null : $free, 'mount' => $st['mount']);
    return true;
}

// ---------------------------------------------------------------------------------------------
// Samba shares of unlocked vaults: a marked block at the end of smb.conf while the vault is unlocked.
// The firmware rewrites smb.conf when shares are changed in the dashboard - the page then offers to add it again.

function cv_smb_block($vaults, $v)
{
    $s = $v['share'];
    $users = cv_users();
    $valid = array();
    foreach (preg_split('/[\s,]+/', $s['users'], -1, PREG_SPLIT_NO_EMPTY) as $u) {
        if (isset($users[$u])) $valid[] = $u;
    }
    $lines = array(
        '# --- cryptomator-vaults begin ' . $v['id'] . ' ---',
        '[' . $s['name'] . ']',
        "\tcomment = Cryptomator vault " . preg_replace('/[\r\n]/', ' ', $v['name']) . ' (unlocked)',
        "\tpath = " . cv_mount_path($vaults, $v),
        "\tvalid users = " . implode(' ', $valid),
        "\tread only = " . (($s['read_only'] || $v['read_only']) ? 'Yes' : 'No'),
        "\tbrowseable = " . ($s['browseable'] ? 'Yes' : 'No'),
        "\tguest ok = No",
        // the vault keeps no extended attributes - store nothing in them
        "\tvfs objects =",
        "\tea support = No",
        "\tstore dos attributes = No",
        "\tmap archive = No",
        "\tstrict allocate = No",
        '# --- cryptomator-vaults end ' . $v['id'] . ' ---',
    );
    return implode("\n", $lines) . "\n";
}

function cv_smb_has_share($id)
{
    foreach (cv_lines(cv_paths()['smbconf']) as $l) {
        if ($l === '# --- cryptomator-vaults begin ' . $id . ' ---') return true;
    }
    return false;
}

function cv_smb_strip($text, $id)
{
    $out = array();
    $skip = false;
    foreach (explode("\n", $text) as $l) {
        if ($l === '# --- cryptomator-vaults begin ' . $id . ' ---') { $skip = true; continue; }
        if ($skip && $l === '# --- cryptomator-vaults end ' . $id . ' ---') { $skip = false; continue; }
        if (!$skip) $out[] = $l;
    }
    return implode("\n", $out);
}

function cv_smb_add($vaults, $v, &$error)
{
    $error = '';
    $f = cv_paths()['smbconf'];
    $text = @file_get_contents($f);
    if ($text === false) { $error = 'Cannot read ' . $f . '.'; return false; }
    $text = rtrim(cv_smb_strip($text, $v['id']), "\n") . "\n\n" . cv_smb_block($vaults, $v);
    $st = @stat($f);
    if (!cv_write_file($f, $text, $st ? ($st['mode'] & 0777) : 0644)) { $error = 'Cannot write ' . $f . '.'; return false; }
    return true;
}

function cv_smb_remove($id, &$error)
{
    $error = '';
    $f = cv_paths()['smbconf'];
    $text = @file_get_contents($f);
    if ($text === false) return true;
    $new = cv_smb_strip($text, $id);
    if ($new === $text) return true;
    $st = @stat($f);
    if (!cv_write_file($f, rtrim($new, "\n") . "\n", $st ? ($st['mode'] & 0777) : 0644)) { $error = 'Cannot write ' . $f . '.'; return false; }
    return true;
}

// Tells Samba to read smb.conf again; $closeShare also disconnects everyone from that share.
function cv_smb_reload($closeShare = '')
{
    if (cv_test_env('CV_NO_SMB_RELOAD') !== false) return;
    $smbcontrol = '';
    foreach (array('/usr/local/samba/bin/smbcontrol', '/usr/sbin/smbcontrol', '/usr/bin/smbcontrol', '/usr/local/bin/smbcontrol') as $c) {
        if (is_executable($c)) { $smbcontrol = $c; break; }
    }
    if ($smbcontrol !== '') {
        exec(escapeshellarg($smbcontrol) . ' smbd reload-config 2>&1');
        if ($closeShare !== '') exec(escapeshellarg($smbcontrol) . ' smbd close-share ' . escapeshellarg($closeShare) . ' 2>&1');
        return;
    }
    // no smbcontrol: SIGHUP makes smbd re-read its configuration
    foreach ((array)@glob('/proc/[0-9]*/comm') as $c) {
        if (trim((string)@file_get_contents($c)) === 'smbd') {
            $pid = (int)basename(dirname($c));
            cv_kill($pid, 1);
        }
    }
}

// IPv4 addresses of the NAS on its networks (no loopback / link-local / container bridges), for \\<ip>\<share>.
// From "ip", else "ifconfig", else the kernel's routing table, else the address the browser connected to.
function cv_ips()
{
    $ips = array();
    $skip = function ($ifname, $ip) {
        return $ifname === 'lo' || preg_match('/^(docker|veth|br-|virbr)/', $ifname) || preg_match('/^(127\.|169\.254\.)/', $ip);
    };
    $out = array();
    if (function_exists('exec')) @exec('ip -o -4 addr show 2>/dev/null', $out);
    foreach ($out as $l) {
        // "2: egiga0    inet 192.168.182.105/24 brd 192.168.182.255 scope global egiga0"
        if (preg_match('/^\d+:\s+(\S+)\s+inet\s+(\d+\.\d+\.\d+\.\d+)\//', $l, $m) && !$skip($m[1], $m[2])) $ips[] = $m[2];
    }
    if (!$ips && function_exists('exec')) {
        $out = array();
        @exec('ifconfig 2>/dev/null', $out);
        $if = '';
        foreach ($out as $l) {
            if (preg_match('/^(\S+?):?\s/', $l, $m)) $if = $m[1];
            // busybox: "inet addr:192.168.182.105", net-tools: "inet 192.168.182.105"
            if (preg_match('/inet (?:addr:)?(\d+\.\d+\.\d+\.\d+)/', $l, $m) && !$skip($if, $m[1])) $ips[] = $m[1];
        }
    }
    if (!$ips) {
        // /proc/net/fib_trie lists every local address as "|-- <ip>" followed by "/32 host LOCAL"
        $last = '';
        foreach (cv_lines('/proc/net/fib_trie') as $l) {
            if (preg_match('/\|-- (\d+\.\d+\.\d+\.\d+)/', $l, $m)) $last = $m[1];
            elseif (strpos($l, '/32 host LOCAL') !== false && $last !== '' && !$skip('', $last)
                && !preg_match('/^172\.(1[7-9]|2\d|3[01])\./', $last)) $ips[] = $last;
        }
    }
    if (!$ips && isset($_SERVER['SERVER_ADDR']) && filter_var($_SERVER['SERVER_ADDR'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        && !$skip('', $_SERVER['SERVER_ADDR'])) {
        $ips[] = $_SERVER['SERVER_ADDR'];
    }
    return array_values(array_unique($ips));
}

function cv_hostname()
{
    $h = gethostname();
    return $h ? $h : 'NAS';
}

// Everything the page shows
function cv_status($user)
{
    $p = cv_paths();
    $vaults = cv_vaults();
    $list = array();
    foreach ($vaults as $v) {
        $st = cv_vault_state($vaults, $v);
        $list[] = array_merge($v, array('status' => $st, 'auto_mount' => cv_paths()['automount'] . '/' . cv_auto_mount_name($vaults, $v)));
    }
    $users = array();
    foreach (cv_users() as $u) $users[] = array('name' => $u['name'], 'group' => $u['group']);
    $cliOk = is_file($p['cli']) && is_executable($p['cmrun']);
    return array(
        'vaults' => $list,
        'users' => $users,
        'me' => $user,
        'host' => cv_hostname(),
        'ips' => cv_ips(),
        'automount' => $p['automount'],
        'fuse' => file_exists($p['fuse']),
        'app_ok' => $cliOk,
        'root' => function_exists('posix_geteuid') ? posix_geteuid() === 0 : true,
        'min_password' => CV_MIN_PASSWORD,
        'yubikey' => is_executable($p['cmyk']) ? cv_yk_present() : 0,    // how many keys are plugged in
    );
}

// The dashboard's login is a PHP session; its file only gets a new time when the dashboard itself asks the NAS
// something, so while only this app is used it could look idle. Opening and closing it (no change) gives it
// the time of now again, at most once a minute.
function cv_dashboard_touch()
{
    $name = session_name();
    if (!isset($_COOKIE[$name]) || !preg_match('/^[A-Za-z0-9,-]{1,128}$/', $_COOKIE[$name])) return;
    if (ini_get('session.save_handler') === 'files') {
        $dir = (string)session_save_path();
        if (strpos($dir, ';') !== false) $dir = substr($dir, strrpos($dir, ';') + 1);
        if ($dir === '') $dir = sys_get_temp_dir();
        $f = rtrim($dir, '/') . '/sess_' . $_COOKIE[$name];
        if (!is_file($f) || time() - (int)@filemtime($f) < 60) return;
    }
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (@session_start()) @session_write_close();
}
