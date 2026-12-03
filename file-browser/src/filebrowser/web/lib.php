<?php
// File Browser (package "filebrowser") - functions shared by the page (index.php), its API (api.php), downloads
// (dl.php) and background jobs (job.php). Compatible with PHP 7.0+ (OS 5 firmware ships PHP 7.4).
//
// Who sees what:
//  - administrators (the dashboard's admin, or a NAS user in the "administrators" group) see every data volume
//    (/mnt/HD/HD_*) and every share;
//  - other NAS users sign in with their NAS user name and password and see only the shares Samba would let them
//    open, read only or read/write exactly as Samba decides from smb.conf (valid users, invalid users,
//    read list, write list, read only / writable, guest ok). Folders Samba hides ("veto files") stay hidden.
// The web server runs PHP as root, so every path is checked here: it must stay inside the location after
// resolving links. New files and folders are given to the signed-in user, as Samba does.

define('FB_VERSION', '1.00');
define('FB_NAME', 'File Browser');
define('FB_PKG', 'filebrowser');
define('FB_ADMIN_GROUP', 'administrators');
define('FB_COOKIE', 'fb_auth');
define('FB_SESSION_IDLE', 12 * 3600);
define('FB_TEXT_VIEW_MAX', 2 * 1048576);
define('FB_TEXT_EDIT_MAX', 1048576);
define('FB_LIST_MAX', 20000);

function fb_test_env($name)
{
    if (PHP_SAPI !== 'cli') return false;    // test hooks: command line (tests) only
    $v = getenv($name);
    return ($v === false || $v === '') ? false : $v;
}

function fb_paths()
{
    static $p = null;
    if ($p !== null) return $p;
    $t = fb_test_env('FB_NAS_PROG');
    $np = $t !== false ? rtrim($t, '/') : dirname(dirname(__DIR__));   // filebrowser/web/lib.php -> Nas_Prog
    $root = fb_test_env('FB_ROOT');
    $root = $root !== false ? rtrim($root, '/') : '';
    $data = $np . '/custom/filebrowser';
    $p = array(
        'nas_prog' => $np,
        'app'      => $np . '/' . FB_PKG,
        'data'     => $data,
        'users'    => $data . '/users',
        'sessions' => $data . '/sessions',
        'jobs'     => $data . '/jobs',
        'uploads'  => $data . '/uploads',
        'hd'       => $root . '/mnt/HD',
        'smbconf'  => $root . '/etc/samba/smb.conf',
        'passwd'   => $root . '/etc/passwd',
        'group'    => $root . '/etc/group',
        'shadow'   => $root . '/etc/shadow',
    );
    return $p;
}

function fb_lines($file)
{
    $l = @file($file, FILE_IGNORE_NEW_LINES);
    return $l === false ? array() : $l;
}

function fb_mkdir_private($dir)
{
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    @chmod($dir, 0700);
    return is_dir($dir);
}

// writes a file in one step (temporary file + rename)
function fb_write_file($path, $text, $mode = 0600)
{
    $tmp = dirname($path) . '/.' . basename($path) . '.tmp' . getmypid() . mt_rand();
    if (@file_put_contents($tmp, $text) !== strlen($text)) { @unlink($tmp); return false; }
    @chmod($tmp, $mode);
    if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    return true;
}

function fb_read_json($file)
{
    $s = @file_get_contents($file);
    $j = $s === false ? null : json_decode($s, true);
    return is_array($j) ? $j : null;
}

// ---------------------------------------------------------------------------------------------
// Users and groups

function fb_valid_user_name($u)
{
    return is_string($u) && preg_match('/^[A-Za-z0-9._][A-Za-z0-9._-]{0,63}$/', $u);
}

// name => array(uid, gid, home)
function fb_passwd()
{
    static $c = null;
    if ($c !== null) return $c;
    $c = array();
    foreach (fb_lines(fb_paths()['passwd']) as $line) {
        $f = explode(':', $line);
        if (count($f) >= 4 && $f[0] !== '') $c[$f[0]] = array((int)$f[2], (int)$f[3]);
    }
    return $c;
}

// group name => array(gid, members[])
function fb_groups()
{
    static $c = null;
    if ($c !== null) return $c;
    $c = array();
    foreach (fb_lines(fb_paths()['group']) as $line) {
        $f = explode(':', $line);
        if (count($f) >= 3 && $f[0] !== '') {
            $c[$f[0]] = array((int)$f[2], isset($f[3]) && $f[3] !== '' ? explode(',', $f[3]) : array());
        }
    }
    return $c;
}

function fb_in_group($user, $group)
{
    $g = fb_groups();
    if (!isset($g[$group])) return false;
    if (in_array($user, $g[$group][1], true)) return true;
    $pw = fb_passwd();
    return isset($pw[$user]) && $pw[$user][1] === $g[$group][0];
}

function fb_user_is_admin($user)
{
    $pw = fb_passwd();
    if (!fb_valid_user_name($user) || !isset($pw[$user])) return false;
    return $pw[$user][0] === 0 || fb_in_group($user, FB_ADMIN_GROUP);
}

function fb_user_ids($user)
{
    $pw = fb_passwd();
    return isset($pw[$user]) ? $pw[$user] : null;
}

// uid => name, for the Owner column
function fb_uid_names()
{
    static $c = null;
    if ($c !== null) return $c;
    $c = array();
    foreach (fb_passwd() as $n => $ids) if (!isset($c[$ids[0]])) $c[$ids[0]] = $n;
    return $c;
}

// Accounts that may sign in to the app: NAS users (not root or system accounts) with a password.
function fb_user_may_sign_in($user)
{
    $ids = fb_user_ids($user);
    if ($ids === null || $ids[0] < 500 || $ids[0] === 65534) return false;
    return !in_array($user, array('nobody', 'restsdk', 'sshd'), true);
}

// ---------------------------------------------------------------------------------------------
// Who is signed in: the dashboard's session (administrators) or the app's own sign-in

function fb_dashboard_user()
{
    $name = session_name();
    if (!isset($_COOKIE[$name]) || !preg_match('/^[A-Za-z0-9,-]{1,128}$/', $_COOKIE[$name])) return '';
    if (session_status() !== PHP_SESSION_ACTIVE) @session_start(array('read_and_close' => true));
    $u = isset($_SESSION['username']) && is_string($_SESSION['username']) ? $_SESSION['username'] : '';
    return fb_valid_user_name($u) ? $u : '';
}

function fb_session_file($token)
{
    return fb_paths()['sessions'] . '/' . hash('sha256', $token);
}

function fb_app_user()
{
    if (!isset($_COOKIE[FB_COOKIE]) || !preg_match('/^[a-f0-9]{64}$/', $_COOKIE[FB_COOKIE])) return '';
    $f = fb_session_file($_COOKIE[FB_COOKIE]);
    $s = fb_read_json($f);
    if (!$s || !isset($s['user']) || !fb_valid_user_name($s['user'])) return '';
    if (time() - (int)@filemtime($f) > FB_SESSION_IDLE) { @unlink($f); return ''; }
    if (time() - (int)@filemtime($f) > 60) @touch($f);
    return fb_user_ids($s['user']) !== null ? $s['user'] : '';
}

// The signed-in user, and how ('dashboard' | 'app' | 'test'); '' when nobody is.
function fb_current_user(&$how)
{
    $how = '';
    $t = fb_test_env('FB_TEST_USER');
    if ($t !== false) { $how = 'test'; return $t; }
    $u = fb_dashboard_user();
    if ($u !== '' && fb_user_is_admin($u)) { $how = 'dashboard'; return $u; }
    $u = fb_app_user();
    if ($u !== '') { $how = 'app'; return $u; }
    return '';
}

function fb_client_ip()
{
    return isset($_SERVER['REMOTE_ADDR']) ? preg_replace('/[^0-9a-fA-F:.]/', '', $_SERVER['REMOTE_ADDR']) : 'cli';
}

// Checks a NAS user's password against /etc/shadow (the NAS keeps SHA-512 crypt hashes there).
function fb_check_password($user, $pass)
{
    if (!fb_valid_user_name($user) || !is_string($pass) || $pass === '' || strlen($pass) > 512) return false;
    foreach (fb_lines(fb_paths()['shadow']) as $line) {
        $f = explode(':', $line);
        if (count($f) < 2 || $f[0] !== $user) continue;
        $h = $f[1];
        if ($h === '' || $h[0] !== '$') return false;          // no password, or locked
        $c = crypt($pass, $h);
        return is_string($c) && strlen($c) > 13 && hash_equals($h, $c);
    }
    return false;
}

// Sign-in with a NAS user name and password. Slows down repeated failures from one address.
function fb_sign_in($user, $pass, &$error)
{
    $p = fb_paths();
    fb_mkdir_private($p['data']);
    fb_mkdir_private($p['sessions']);
    $lockf = $p['data'] . '/signin-failures.json';
    $fails = fb_read_json($lockf) ?: array();
    $ip = fb_client_ip();
    $now = time();
    foreach ($fails as $k => $v) if ($now - $v['t'] > 3600) unset($fails[$k]);
    if (isset($fails[$ip]) && $fails[$ip]['n'] >= 5) {
        $wait = min(900, 30 * (1 << min(5, $fails[$ip]['n'] - 5))) - ($now - $fails[$ip]['t']);
        if ($wait > 0) { $error = 'Too many failed sign-ins. Try again in ' . $wait . ' seconds.'; return ''; }
    }
    $user = trim((string)$user);
    if (fb_user_may_sign_in($user) && fb_check_password($user, $pass)) {
        unset($fails[$ip]);
        fb_write_file($lockf, json_encode($fails));
        $token = bin2hex(random_bytes(32));
        fb_write_file(fb_session_file($token), json_encode(array('user' => $user, 'since' => $now, 'ip' => $ip)));
        foreach (glob($p['sessions'] . '/*') ?: array() as $f) if ($now - (int)@filemtime($f) > FB_SESSION_IDLE) @unlink($f);
        return $token;
    }
    $fails[$ip] = array('n' => (isset($fails[$ip]) ? $fails[$ip]['n'] : 0) + 1, 't' => $now);
    fb_write_file($lockf, json_encode($fails));
    if (PHP_SAPI !== 'cli') sleep(1);
    $error = 'Wrong user name or password.';
    return '';
}

function fb_sign_out()
{
    if (isset($_COOKIE[FB_COOKIE]) && preg_match('/^[a-f0-9]{64}$/', $_COOKIE[FB_COOKIE])) @unlink(fb_session_file($_COOKIE[FB_COOKIE]));
}

function fb_same_origin()
{
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && !in_array($_SERVER['HTTP_SEC_FETCH_SITE'], array('same-origin', 'none'), true)) return false;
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
// Shares (smb.conf) and who may open them - the same decisions Samba makes

// section name => array of lower-case keys => values
function fb_smb_sections()
{
    static $c = null;
    if ($c !== null) return $c;
    $c = array();
    $cur = null;
    foreach (fb_lines(fb_paths()['smbconf']) as $line) {
        $t = trim($line);
        if ($t === '' || $t[0] === '#' || $t[0] === ';') continue;
        if (preg_match('/^\[(.+)\]$/', $t, $m)) { $cur = $m[1]; if (!isset($c[$cur])) $c[$cur] = array(); continue; }
        if ($cur === null || strpos($t, '=') === false) continue;
        list($k, $v) = explode('=', $t, 2);
        $k = strtolower(preg_replace('/\s+/', ' ', trim($k)));
        $c[$cur][$k] = trim($v);
    }
    return $c;
}

function fb_smb_bool($v, $default)
{
    if ($v === null) return $default;
    $v = strtolower(trim($v));
    if (in_array($v, array('yes', 'true', '1', 'on'), true)) return true;
    if (in_array($v, array('no', 'false', '0', 'off'), true)) return false;
    return $default;
}

function fb_smb_get($sec, $keys)
{
    foreach ((array)$keys as $k) if (isset($sec[$k])) return $sec[$k];
    return null;
}

// "@users","fbtest", +group, &group -> array of entries
function fb_smb_list($v)
{
    if ($v === null) return array();
    $out = array();
    preg_match_all('/"([^"]*)"|([^\s,"]+)/', $v, $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        $e = isset($x[2]) && $x[2] !== '' ? $x[2] : $x[1];
        if ($e !== '') $out[] = $e;
    }
    return $out;
}

function fb_smb_list_has($list, $user)
{
    foreach ($list as $e) {
        if ($e[0] === '@' || $e[0] === '+' || $e[0] === '&') {
            $g = ltrim($e, '@+&');
            if (fb_in_group($user, $g)) return true;
        } elseif (strcasecmp($e, $user) === 0) {
            return true;
        }
    }
    return false;
}

// Shares: name => array(path (real), section). Disabled shares and printers left out.
function fb_shares()
{
    static $c = null;
    if ($c !== null) return $c;
    $c = array();
    foreach (fb_smb_sections() as $name => $sec) {
        $ln = strtolower($name);
        if (in_array($ln, array('global', 'homes', 'printers', 'print$'), true)) continue;
        if (!isset($sec['path']) || fb_smb_bool(fb_smb_get($sec, 'printable'), false)) continue;
        if (!fb_smb_bool(fb_smb_get($sec, 'available'), true)) continue;
        $path = $sec['path'];
        if (fb_test_env('FB_ROOT') !== false && strpos($path, '/') === 0) $path = rtrim(fb_test_env('FB_ROOT'), '/') . $path;
        $real = realpath($path);
        if ($real === false || !is_dir($real)) continue;
        $c[$name] = array('path' => $real, 'sec' => $sec);
    }
    uksort($c, 'strcasecmp');
    return $c;
}

// 'rw', 'ro' or '' (no access) for $user on share $name, as Samba decides.
function fb_share_access($user, $name)
{
    $shares = fb_shares();
    if (!isset($shares[$name])) return '';
    if (fb_user_is_admin($user)) return 'rw';
    $sec = $shares[$name]['sec'];
    if (fb_smb_list_has(fb_smb_list(fb_smb_get($sec, 'invalid users')), $user)) return '';
    $valid = fb_smb_list(fb_smb_get($sec, 'valid users'));
    if ($valid && !fb_smb_list_has($valid, $user)) return '';
    $ro = fb_smb_bool(fb_smb_get($sec, 'read only'), null);
    if ($ro === null) {
        $w = fb_smb_get($sec, array('writable', 'writeable', 'write ok'));
        $ro = $w === null ? true : !fb_smb_bool($w, false);
    }
    if (fb_smb_list_has(fb_smb_list(fb_smb_get($sec, 'read list')), $user)) $ro = true;
    if (fb_smb_list_has(fb_smb_list(fb_smb_get($sec, 'write list')), $user)) $ro = false;
    return $ro ? 'ro' : 'rw';
}

// "veto files" of [global] as patterns (WD writes a dot as :2e)
function fb_veto_patterns()
{
    static $c = null;
    if ($c !== null) return $c;
    $g = fb_smb_sections();
    $v = isset($g['global']['veto files']) ? $g['global']['veto files'] : '';
    $c = array();
    foreach (explode('/', $v) as $pat) {
        $pat = str_ireplace(':2e', '.', trim($pat));
        if ($pat !== '') $c[] = $pat;
    }
    return $c;
}

function fb_is_vetoed($name)
{
    foreach (fb_veto_patterns() as $pat) {
        if (fnmatch($pat, $name, FNM_CASEFOLD) || strcasecmp($pat, $name) === 0) return true;
    }
    return false;
}

// ---------------------------------------------------------------------------------------------
// Locations: what the user can open, and paths inside them

// Data volumes (/mnt/HD/HD_a2 -> Volume_1, HD_b2 -> Volume_2 ...)
function fb_volumes()
{
    $out = array();
    $n = 0;
    $dirs = glob(fb_paths()['hd'] . '/HD_*', GLOB_ONLYDIR) ?: array();
    sort($dirs);
    foreach ($dirs as $d) {
        $real = realpath($d);
        if ($real === false) continue;
        $n++;
        $out['v:' . basename($d)] = array('label' => 'Volume_' . $n, 'path' => $real, 'kind' => 'volume', 'access' => 'rw');
    }
    return $out;
}

// id => array(label, path, kind, access) for $user
function fb_locations($user)
{
    $admin = fb_user_is_admin($user);
    $locs = $admin ? fb_volumes() : array();
    foreach (fb_shares() as $name => $s) {
        $a = fb_share_access($user, $name);
        if ($a === '') continue;
        if (!$admin && fb_is_vetoed($name)) continue;
        $locs['s:' . $name] = array('label' => $name, 'path' => $s['path'], 'kind' => 'share', 'access' => $a);
    }
    return $locs;
}

function fb_location($user, $id, &$error)
{
    $locs = fb_locations($user);
    if (!is_string($id) || !isset($locs[$id])) { $error = 'This location is not available to you.'; return null; }
    return $locs[$id];
}

function fb_valid_name($n)
{
    return is_string($n) && $n !== '' && $n !== '.' && $n !== '..' && strlen($n) <= 255
        && strpos($n, '/') === false && !preg_match('/[\x00-\x1f]/', $n);
}

// "a/b/c" -> array('a','b','c'); null when a part is not allowed
function fb_split_rel($rel, $user)
{
    if (!is_string($rel)) return null;
    $parts = array();
    foreach (explode('/', $rel) as $seg) {
        if ($seg === '') continue;
        if (!fb_valid_name($seg)) return null;
        if (!fb_user_is_admin($user) && fb_is_vetoed($seg)) return null;
        $parts[] = $seg;
    }
    return $parts;
}

function fb_inside($real, $root)
{
    return $real === $root || strpos($real, rtrim($root, '/') . '/') === 0;
}

// Real path of an existing file or folder in a location; null with $error otherwise.
function fb_resolve($user, $locId, $rel, &$error, &$loc = null)
{
    $loc = fb_location($user, $locId, $error);
    if (!$loc) return null;
    $parts = fb_split_rel($rel, $user);
    if ($parts === null) { $error = 'This path is not allowed.'; return null; }
    $real = realpath($loc['path'] . ($parts ? '/' . implode('/', $parts) : ''));
    if ($real === false) { $error = 'Not found: ' . ($parts ? implode('/', $parts) : $loc['label']); return null; }
    if (!fb_inside($real, $loc['path'])) { $error = 'This path leads outside ' . $loc['label'] . '.'; return null; }
    return $real;
}

// A folder the user may write to (a share with read/write access, or any volume folder for administrators)
function fb_resolve_writable($user, $locId, $rel, &$error, &$loc = null)
{
    $real = fb_resolve($user, $locId, $rel, $error, $loc);
    if ($real === null) return null;
    if ($loc['access'] !== 'rw') { $error = 'You can only read "' . $loc['label'] . '".'; return null; }
    return $real;
}

// A child of a resolved folder; checks the name and that it stays inside the location
function fb_child($user, $dir, $name, $loc, &$error)
{
    if (!fb_valid_name($name)) { $error = 'Not a valid name: "' . $name . '"'; return null; }
    if (!fb_user_is_admin($user) && fb_is_vetoed($name)) { $error = 'This name is not allowed here.'; return null; }
    $p = $dir . '/' . $name;
    if (is_link($p)) {
        $t = realpath($p);
        if ($t !== false && !fb_inside($t, $loc['path'])) { $error = '"' . $name . '" leads outside ' . $loc['label'] . '.'; return null; }
    }
    return $p;
}

// gives a new file or folder to the user (and their main group), as Samba does
function fb_give($path, $user, $recursive = false)
{
    $ids = fb_user_ids($user);
    if ($ids === null || (function_exists('posix_geteuid') && posix_geteuid() !== 0)) return;
    if ($recursive && is_dir($path) && !is_link($path)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $f) { @lchown($f->getPathname(), $ids[0]); @lchgrp($f->getPathname(), $ids[1]); }
    }
    @lchown($path, $ids[0]);
    @lchgrp($path, $ids[1]);
}

function fb_perms($mode)
{
    $t = ($mode & 0xA000) === 0xA000 ? 'l' : (($mode & 0x4000) ? 'd' : '-');
    $c = array(0400 => 'r', 0200 => 'w', 0100 => 'x', 040 => 'r', 020 => 'w', 010 => 'x', 04 => 'r', 02 => 'w', 01 => 'x');
    foreach ($c as $bit => $ch) $t .= ($mode & $bit) ? $ch : '-';
    return $t;
}

// ---------------------------------------------------------------------------------------------
// Listing

function fb_list($user, $locId, $rel, &$error)
{
    $loc = null;
    $dir = fb_resolve($user, $locId, $rel, $error, $loc);
    if ($dir === null) return null;
    if (!is_dir($dir)) { $error = 'Not a folder.'; return null; }
    $dh = @opendir($dir);
    if (!$dh) { $error = 'This folder cannot be read.'; return null; }
    $admin = fb_user_is_admin($user);
    $names = fb_uid_names();
    $items = array();
    while (($n = readdir($dh)) !== false) {
        if ($n === '.' || $n === '..') continue;
        if (!$admin && fb_is_vetoed($n)) continue;
        $p = $dir . '/' . $n;
        $l = @lstat($p);
        if ($l === false) continue;
        $isLink = ($l['mode'] & 0170000) === 0120000;
        $s = $isLink ? @stat($p) : $l;
        $broken = $s === false;
        if ($isLink && !$broken) {
            $t = realpath($p);
            if ($t === false || !fb_inside($t, $loc['path'])) { if (!$admin) continue; $broken = true; }
        }
        if ($broken) $s = $l;
        $isDir = !$broken && ($s['mode'] & 0170000) === 0040000;
        $items[] = array('n' => $n, 'd' => $isDir, 's' => $isDir ? 0 : $s['size'], 'm' => $s['mtime'],
            'o' => isset($names[$s['uid']]) ? $names[$s['uid']] : (string)$s['uid'], 'p' => fb_perms($l['mode']), 'l' => $isLink, 'b' => $broken);
        if (count($items) >= FB_LIST_MAX) break;
    }
    closedir($dh);
    $parts = fb_split_rel($rel, $user);
    return array('loc' => $locId, 'path' => implode('/', $parts), 'label' => $loc['label'], 'access' => $loc['access'],
        'real' => $admin ? $dir : '', 'items' => $items, 'truncated' => count($items) >= FB_LIST_MAX,
        'free' => @disk_free_space($dir), 'total' => @disk_total_space($dir));
}

// Sub-folders for the destination picker
function fb_tree($user, $locId, $rel, &$error)
{
    $l = fb_list($user, $locId, $rel, $error);
    if ($l === null) return null;
    $dirs = array();
    foreach ($l['items'] as $i) if ($i['d']) $dirs[] = $i['n'];
    natcasesort($dirs);
    return array('dirs' => array_values($dirs), 'access' => $l['access']);
}

// ---------------------------------------------------------------------------------------------
// Small changes: new folder, rename, text files

function fb_mkdir($user, $locId, $rel, $name, &$error)
{
    $loc = null;
    $dir = fb_resolve_writable($user, $locId, $rel, $error, $loc);
    if ($dir === null) return false;
    $p = fb_child($user, $dir, $name, $loc, $error);
    if ($p === null) return false;
    if (file_exists($p) || is_link($p)) { $error = '"' . $name . '" already exists.'; return false; }
    if (!@mkdir($p, 0777)) { $error = 'The folder could not be created.'; return false; }
    @chmod($p, 0777);
    fb_give($p, $user);
    return true;
}

function fb_rename($user, $locId, $rel, $from, $to, &$error)
{
    $loc = null;
    $dir = fb_resolve_writable($user, $locId, $rel, $error, $loc);
    if ($dir === null) return false;
    $a = fb_child($user, $dir, $from, $loc, $error);
    if ($a === null) return false;
    $b = fb_child($user, $dir, $to, $loc, $error);
    if ($b === null) return false;
    if (!file_exists($a) && !is_link($a)) { $error = '"' . $from . '" is not there any more.'; return false; }
    if ($from === $to) return true;
    if ((file_exists($b) || is_link($b)) && strcasecmp($from, $to) !== 0) { $error = '"' . $to . '" already exists.'; return false; }
    if (!@rename($a, $b)) { $error = 'It could not be renamed.'; return false; }
    return true;
}

function fb_is_binary($s)
{
    return strpos($s, "\0") !== false || (!preg_match('//u', $s) && preg_match('/[\x00-\x08\x0e-\x1f]/', $s));
}

function fb_read_text($user, $locId, $rel, $name, $max, &$error)
{
    $loc = null;
    $dir = fb_resolve($user, $locId, $rel, $error, $loc);
    if ($dir === null) return null;
    $p = fb_child($user, $dir, $name, $loc, $error);
    if ($p === null) return null;
    if (!is_file($p)) { $error = 'Not a file.'; return null; }
    $size = filesize($p);
    if ($size > $max) { $error = 'The file is larger than ' . round($max / 1048576) . ' MB.'; return null; }
    $s = @file_get_contents($p);
    if ($s === false) { $error = 'The file cannot be read.'; return null; }
    if (fb_is_binary($s)) { $error = 'This is not a text file.'; return null; }
    if (!preg_match('//u', $s)) $s = utf8_encode_fallback($s);
    clearstatcache(true, $p);
    return array('text' => $s, 'mtime' => filemtime($p), 'size' => $size, 'writable' => $loc['access'] === 'rw');
}

// Latin-1 text shown as UTF-8
function utf8_encode_fallback($s)
{
    $o = '';
    for ($i = 0, $n = strlen($s); $i < $n; $i++) {
        $c = ord($s[$i]);
        $o .= $c < 0x80 ? $s[$i] : chr(0xC0 | ($c >> 6)) . chr(0x80 | ($c & 0x3F));
    }
    return $o;
}

function fb_save_text($user, $locId, $rel, $name, $text, $mtime, &$error)
{
    $loc = null;
    $dir = fb_resolve_writable($user, $locId, $rel, $error, $loc);
    if ($dir === null) return false;
    $p = fb_child($user, $dir, $name, $loc, $error);
    if ($p === null) return false;
    if (!is_string($text) || strlen($text) > FB_TEXT_EDIT_MAX) { $error = 'The text is larger than 1 MB.'; return false; }
    $exists = is_file($p);
    if ($exists) {
        clearstatcache(true, $p);
        if ($mtime !== null && (int)$mtime !== filemtime($p)) { $error = 'The file was changed by someone else since you opened it. Close it and open it again.'; return false; }
        $target = is_link($p) ? realpath($p) : $p;
        $st = stat($target);
    } else {
        $target = $p;
        $st = null;
    }
    $tmp = dirname($target) . '/.fb-save-' . bin2hex(random_bytes(6));
    if (@file_put_contents($tmp, $text) !== strlen($text)) { @unlink($tmp); $error = 'The file could not be saved (disk full?).'; return false; }
    if ($st) { @chmod($tmp, $st['mode'] & 07777); @chown($tmp, $st['uid']); @chgrp($tmp, $st['gid']); }
    else { @chmod($tmp, 0777); }
    if (!@rename($tmp, $target)) { @unlink($tmp); $error = 'The file could not be saved.'; return false; }
    if (!$st) fb_give($target, $user);
    clearstatcache(true, $target);
    return filemtime($target);
}

// "name.ext" -> "name (2).ext", the first that is free in $dir
function fb_free_name($dir, $name)
{
    $dot = strrpos($name, '.');
    $base = ($dot > 0) ? substr($name, 0, $dot) : $name;
    $ext = ($dot > 0) ? substr($name, $dot) : '';
    for ($i = 2; $i < 10000; $i++) {
        $n = $base . ' (' . $i . ')' . $ext;
        if (!file_exists($dir . '/' . $n) && !is_link($dir . '/' . $n)) return $n;
    }
    return $base . ' (' . bin2hex(random_bytes(3)) . ')' . $ext;
}

// ---------------------------------------------------------------------------------------------
// Settings, per user

function fb_default_settings()
{
    return array(
        'columns' => array('ext' => true, 'size' => true, 'date' => true, 'owner' => true, 'perms' => true),
        'widths' => array(),
        'hidden' => false,
        'foldersFirst' => true,
        'sizes' => 'short',
        'dates' => 'iso',
        'rows' => 'normal',
        'start' => 'last',
        'dblclick' => 'view',
        'window' => 'docked',
        'float' => array('x' => 80, 'y' => 60, 'w' => 1000, 'h' => 640),
        'last' => array('loc' => '', 'path' => ''),
    );
}

function fb_settings_file($user)
{
    return fb_paths()['users'] . '/' . $user . '.json';
}

function fb_settings($user)
{
    $d = fb_default_settings();
    $s = fb_read_json(fb_settings_file($user));
    return $s ? fb_clean_settings(array_replace_recursive($d, $s)) : $d;
}

function fb_clean_settings($in)
{
    $d = fb_default_settings();
    $o = $d;
    if (!is_array($in)) return $d;
    foreach ($d['columns'] as $k => $v) $o['columns'][$k] = isset($in['columns'][$k]) ? (bool)$in['columns'][$k] : $v;
    if (isset($in['widths']) && is_array($in['widths'])) {
        foreach ($in['widths'] as $k => $v) if (in_array($k, array('name', 'ext', 'size', 'date', 'owner', 'perms'), true)) $o['widths'][$k] = max(40, min(900, (int)$v));
    }
    foreach (array('hidden', 'foldersFirst') as $k) if (isset($in[$k])) $o[$k] = (bool)$in[$k];
    $enums = array('sizes' => array('short', 'exact'), 'dates' => array('iso', 'dmy', 'mdy', 'long'), 'rows' => array('compact', 'normal', 'large'),
        'dblclick' => array('view', 'download', 'tick'), 'window' => array('docked', 'floating', 'full'));
    foreach ($enums as $k => $vals) if (isset($in[$k]) && in_array($in[$k], $vals, true)) $o[$k] = $in[$k];
    if (isset($in['start']) && is_string($in['start']) && ($in['start'] === 'last' || preg_match('/^[vs]:.{1,128}$/', $in['start']))) $o['start'] = $in['start'];
    if (isset($in['float']) && is_array($in['float'])) {
        foreach (array('x' => array(0, 4000), 'y' => array(0, 3000), 'w' => array(480, 6000), 'h' => array(320, 4000)) as $k => $r) {
            if (isset($in['float'][$k])) $o['float'][$k] = max($r[0], min($r[1], (int)$in['float'][$k]));
        }
    }
    if (isset($in['last']) && is_array($in['last'])) {
        $o['last'] = array('loc' => isset($in['last']['loc']) ? substr((string)$in['last']['loc'], 0, 300) : '',
            'path' => isset($in['last']['path']) ? substr((string)$in['last']['path'], 0, 4000) : '');
    }
    return $o;
}

function fb_save_settings($user, $in)
{
    $p = fb_paths();
    fb_mkdir_private($p['data']);
    fb_mkdir_private($p['users']);
    $s = fb_clean_settings($in);
    return fb_write_file(fb_settings_file($user), json_encode($s)) ? $s : null;
}

// ---------------------------------------------------------------------------------------------
// Uploads: the page sends a file in pieces, written straight into a hidden part file next to the target

function fb_upload_file($id)
{
    return fb_paths()['uploads'] . '/' . $id . '.json';
}

function fb_upload_start($user, $locId, $rel, $name, $size, $policy, &$error)
{
    $loc = null;
    $dir = fb_resolve_writable($user, $locId, $rel, $error, $loc);
    if ($dir === null) return null;
    $target = fb_child($user, $dir, $name, $loc, $error);
    if ($target === null) return null;
    if (!is_int($size) || $size < 0) { $error = 'Bad file size.'; return null; }
    if (file_exists($target) || is_link($target)) {
        if ($policy === 'skip') return array('skipped' => true, 'name' => $name);
        if ($policy === 'rename') { $name = fb_free_name($dir, $name); $target = $dir . '/' . $name; }
        elseif ($policy !== 'overwrite') { $error = 'exists'; return null; }
        elseif (is_dir($target)) { $error = 'A folder called "' . $name . '" is already there.'; return null; }
    }
    $free = @disk_free_space($dir);
    if ($free !== false && $size > $free) { $error = 'Not enough free space for "' . $name . '".'; return null; }
    $p = fb_paths();
    fb_mkdir_private($p['data']);
    fb_mkdir_private($p['uploads']);
    foreach (glob($p['uploads'] . '/*.json') ?: array() as $f) {         // forget uploads left unfinished for a day
        if (time() - (int)@filemtime($f) > 86400) { $u = fb_read_json($f); if ($u && isset($u['part'])) @unlink($u['part']); @unlink($f); }
    }
    $id = bin2hex(random_bytes(16));
    $part = $dir . '/.fb-upload-' . $id . '.part';
    if (@file_put_contents($part, '') !== 0) { $error = 'Cannot write in this folder.'; return null; }
    @chmod($part, 0666);
    fb_write_file(fb_upload_file($id), json_encode(array('user' => $user, 'part' => $part, 'target' => $dir . '/' . $name,
        'name' => $name, 'size' => $size, 'done' => 0, 'loc' => $loc['path'])));
    return array('id' => $id, 'name' => $name);
}

function fb_upload_get($user, $id, &$error)
{
    if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/', $id)) { $error = 'Bad upload.'; return null; }
    $u = fb_read_json(fb_upload_file($id));
    if (!$u || $u['user'] !== $user) { $error = 'This upload is not known (it may have been stopped).'; return null; }
    return $u;
}

// appends one piece (from $in, a stream) at $offset
function fb_upload_chunk($user, $id, $offset, $in, &$error)
{
    $u = fb_upload_get($user, $id, $error);
    if (!$u) return false;
    if (!is_file($u['part'])) { $error = 'The partial file is gone.'; return false; }
    clearstatcache(true, $u['part']);
    $have = filesize($u['part']);
    if ($offset !== $have) { $error = 'out of step'; return array('have' => $have); }
    $out = @fopen($u['part'], 'ab');
    if (!$out) { $error = 'Cannot write the file.'; return false; }
    $n = stream_copy_to_stream($in, $out, max(0, $u['size'] - $have) + 1);
    fclose($out);
    if ($n === false || $have + $n > $u['size']) { $error = 'More data than the file size.'; return false; }
    @touch(fb_upload_file($id));
    return array('have' => $have + $n);
}

function fb_upload_finish($user, $id, &$error)
{
    $u = fb_upload_get($user, $id, $error);
    if (!$u) return false;
    clearstatcache(true, $u['part']);
    if (!is_file($u['part']) || filesize($u['part']) !== $u['size']) { $error = 'The upload is not complete.'; return false; }
    if (is_dir($u['target'])) { $error = 'A folder with this name appeared meanwhile.'; return false; }
    if (!@rename($u['part'], $u['target'])) { $error = 'The file could not be put in place.'; return false; }
    @chmod($u['target'], 0777);
    fb_give($u['target'], $user);
    @unlink(fb_upload_file($id));
    return array('name' => $u['name']);
}

function fb_upload_abort($user, $id)
{
    $e = '';
    $u = fb_upload_get($user, $id, $e);
    if (!$u) return;
    @unlink($u['part']);
    @unlink(fb_upload_file($id));
}

// ---------------------------------------------------------------------------------------------
// Copy, move and delete run as background jobs (job.php), so large ones go on when the page is closed

function fb_job_file($id)
{
    return fb_paths()['jobs'] . '/' . $id . '.json';
}

// Names that already exist in the destination
function fb_conflicts($user, $destLoc, $destRel, $names, &$error)
{
    $dest = fb_resolve_writable($user, $destLoc, $destRel, $error);
    if ($dest === null) return null;
    $out = array();
    foreach ((array)$names as $n) if (fb_valid_name($n) && (file_exists($dest . '/' . $n) || is_link($dest . '/' . $n))) $out[] = $n;
    return $out;
}

function fb_job_start($user, $in, &$error)
{
    $op = isset($in['op']) ? $in['op'] : '';
    if (!in_array($op, array('copy', 'move', 'delete'), true)) { $error = 'Unknown action.'; return null; }
    $names = isset($in['names']) && is_array($in['names']) ? array_values(array_unique($in['names'])) : array();
    if (!$names || count($names) > 10000) { $error = 'Nothing is ticked.'; return null; }
    $loc = null;
    $srcDir = $op === 'copy' ? fb_resolve($user, isset($in['loc']) ? $in['loc'] : '', isset($in['path']) ? $in['path'] : '', $error, $loc)
        : fb_resolve_writable($user, isset($in['loc']) ? $in['loc'] : '', isset($in['path']) ? $in['path'] : '', $error, $loc);
    if ($srcDir === null) return null;
    $items = array();
    foreach ($names as $n) {
        $p = fb_child($user, $srcDir, $n, $loc, $error);
        if ($p === null) return null;
        if (!file_exists($p) && !is_link($p)) { $error = '"' . $n . '" is not there any more.'; return null; }
        $items[] = $p;
    }
    $dest = '';
    if ($op !== 'delete') {
        $dloc = null;
        $dest = fb_resolve_writable($user, isset($in['dest_loc']) ? $in['dest_loc'] : '', isset($in['dest_path']) ? $in['dest_path'] : '', $error, $dloc);
        if ($dest === null) return null;
        if (!is_dir($dest)) { $error = 'The destination is not a folder.'; return null; }
        foreach ($items as $p) {
            $r = is_link($p) ? $p : realpath($p);
            if ($r === $dest || ($op === 'move' && dirname($p) === $dest)) { $error = 'The destination is the folder the items are already in.'; return null; }
            if (is_dir($p) && !is_link($p) && fb_inside($dest, $r)) { $error = 'A folder cannot be ' . ($op === 'copy' ? 'copied' : 'moved') . ' into itself.'; return null; }
        }
    }
    $policy = isset($in['policy']) && in_array($in['policy'], array('overwrite', 'skip', 'rename'), true) ? $in['policy'] : 'skip';
    $p = fb_paths();
    fb_mkdir_private($p['data']);
    fb_mkdir_private($p['jobs']);
    foreach (glob($p['jobs'] . '/*.json') ?: array() as $f) if (time() - (int)@filemtime($f) > 7 * 86400) @unlink($f);
    $id = bin2hex(random_bytes(8));
    $job = array('id' => $id, 'user' => $user, 'op' => $op, 'items' => $items, 'dest' => $dest, 'policy' => $policy,
        'state' => 'queued', 'started' => time(), 'files' => 0, 'filesDone' => 0, 'bytes' => 0, 'bytesDone' => 0,
        'current' => '', 'errors' => array(), 'skipped' => 0,
        'label' => ucfirst($op) . ' ' . (count($names) === 1 ? '"' . $names[0] . '"' : count($names) . ' items'));
    if (!fb_write_file(fb_job_file($id), json_encode($job))) { $error = 'The job could not be saved.'; return null; }
    fb_job_spawn($id);
    return $job;
}

function fb_job_spawn($id)
{
    $php = 'php';
    foreach (array('/usr/bin/php', '/usr/local/bin/php') as $c) if (is_executable($c)) { $php = $c; break; }
    $cmd = escapeshellarg($php) . ' -f ' . escapeshellarg(__DIR__ . '/job.php') . ' ' . escapeshellarg($id);
    if (fb_test_env('FB_JOB_SYNC') !== false) { exec($cmd); return; }
    exec('nohup ' . $cmd . ' > /dev/null 2>&1 &');
}

// The user's jobs, newest first (running ones and those of the last hour)
function fb_jobs($user)
{
    $out = array();
    foreach (glob(fb_paths()['jobs'] . '/*.json') ?: array() as $f) {
        $j = fb_read_json($f);
        if (!$j || $j['user'] !== $user) continue;
        $running = in_array($j['state'], array('queued', 'running'), true);
        if (!$running && time() - (int)@filemtime($f) > 3600) continue;
        if ($j['state'] === 'running' && time() - (int)@filemtime($f) > 120) $j['state'] = 'stalled';
        unset($j['items']);
        $j['dest'] = '';
        $out[] = $j;
    }
    usort($out, function ($a, $b) { return $b['started'] - $a['started']; });
    return $out;
}

function fb_job_cancel($user, $id)
{
    if (!is_string($id) || !preg_match('/^[a-f0-9]{16}$/', $id)) return false;
    $f = fb_job_file($id);
    $j = fb_read_json($f);
    if (!$j || $j['user'] !== $user) return false;
    @touch(fb_paths()['jobs'] . '/' . $id . '.cancel');
    return true;
}
