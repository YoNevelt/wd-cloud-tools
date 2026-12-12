<?php
// File Browser (package "filebrowser") - functions shared by the page (index.php), its API (api.php), downloads
// (dl.php) and background jobs (job.php). Compatible with PHP 7.0+ (OS 5 firmware ships PHP 7.4).
//
// Who sees what:
//  - administrators (the dashboard's admin, or a NAS user in the "administrators" group) see the whole system
//    (Root, "/"), every data volume (/mnt/HD/HD_*) and every share. They can also work as another user, with
//    exactly that user's rights ("as"), e.g. to check what someone can see;
//  - other NAS users sign in with their NAS user name and password and see only the shares Samba would let them
//    open, read only or read/write exactly as Samba decides from smb.conf (valid users, invalid users,
//    read list, write list, read only / writable, guest ok). Folders Samba hides ("veto files") stay hidden.
// The web server runs PHP as root, so every path is checked here: it must stay inside the location after
// resolving links. New files and folders are given to the signed-in user, as Samba does.

define('FB_VERSION', '1.28');
define('FB_BUILD', 28);                 // the same number in api.php, dl.php and index.php: all files from one package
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
    if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-server') return false;    // test hooks: the tests only (never php-fpm on the NAS)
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
        'root'     => $root,
        'mounts'   => $root . '/proc/mounts',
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

// The dashboard's login is a PHP session; its file only gets a new time when the dashboard itself asks the NAS
// something, so while only this app is used it could look idle. Opening and closing it (no change) gives it
// the time of now again, at most once a minute.
function fb_dashboard_touch()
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
    if (time() - (int)@filemtime($f) > 60 && !defined('FB_PASSIVE')) @touch($f);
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

// Administrators may work as another NAS user, with that user's rights. Returns the user to work as.
function fb_act_as($real, $as, &$error)
{
    if (!is_string($as) || $as === '' || $as === $real) return $real;
    if (!fb_user_is_admin($real)) { $error = 'Only administrators can work as another user.'; return ''; }
    if (!in_array($as, fb_sign_in_users(), true)) { $error = 'No such user: ' . $as; return ''; }
    return $as;
}

// names with an entry in /etc/shadow: NAS users have one; system accounts such as messagebus do not
function fb_shadow_names()
{
    static $c = null;
    if ($c !== null) return $c;
    $c = array();
    foreach (fb_lines(fb_paths()['shadow']) as $line) {
        $f = explode(':', $line, 2);
        if ($f[0] !== '') $c[$f[0]] = true;
    }
    return $c;
}

// NAS users that can use the app (sorted), for the administrators' user list
function fb_sign_in_users()
{
    static $c = null;
    if ($c !== null) return $c;
    $c = array();
    $sh = fb_shadow_names();
    foreach (fb_passwd() as $n => $ids) if (fb_user_may_sign_in($n) && isset($sh[$n])) $c[] = $n;
    natcasesort($c);
    return $c = array_values($c);
}

// what a user can reach: administrator, or how many shares read/write and read only
function fb_user_level($user)
{
    if (fb_user_is_admin($user)) return array('admin' => true, 'rw' => 0, 'ro' => 0, 'fs' => 0);
    $rw = 0; $ro = 0; $fs = 0;
    foreach (fb_locations($user) as $l) { if ($l['kind'] !== 'share') $fs++; elseif ($l['access'] === 'rw') $rw++; else $ro++; }
    return array('admin' => false, 'rw' => $rw, 'ro' => $ro, 'fs' => $fs);
}

// who an administrator may give a new file to
function fb_owner_choices()
{
    $o = array('root');
    foreach (fb_sign_in_users() as $u) $o[] = $u;
    return $o;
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

// shell-style wildcards (* ? [abc] [!abc]), case-insensitive, as Samba matches "veto files".
// Not fnmatch(): the NAS's PHP is built without it.
function fb_wildcard($pat, $name)
{
    $re = '';
    for ($i = 0, $n = strlen($pat); $i < $n; $i++) {
        $c = $pat[$i];
        if ($c === '*') $re .= '.*';
        elseif ($c === '?') $re .= '.';
        elseif ($c === '[' && $i + 2 < $n && ($j = strpos($pat, ']', $i + 2)) !== false) {
            $set = substr($pat, $i + 1, $j - $i - 1);
            $neg = $set !== '' && ($set[0] === '!' || $set[0] === '^');
            if ($neg) $set = substr($set, 1);
            $re .= '[' . ($neg ? '^' : '') . str_replace(array('\\', ']', '/'), array('\\\\', '\\]', '\\/'), $set) . ']';
            $i = $j;
        } else $re .= preg_quote($c, '/');
    }
    return (bool)@preg_match('/^' . $re . '$/is', $name);
}

function fb_is_vetoed($name)
{
    foreach (fb_veto_patterns() as $pat) {
        if (strcasecmp($pat, $name) === 0 || fb_wildcard($pat, $name)) return true;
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

// Unlocked Cryptomator vaults (Cryptomator Vaults app): mounted as fuse.cryptomator, usually on
// /mnt/cryptomator/<vault> - outside the volumes, so they get locations of their own. Those mounted into a folder
// of a volume (a custom mount point) are reached there.
function fb_vault_mounts()
{
    $p = fb_paths();
    $out = array();
    $vols = fb_volumes();
    foreach (fb_lines($p['mounts']) as $line) {
        $f = explode(' ', $line);
        if (count($f) < 3) continue;
        if ($f[2] !== 'fuse.cryptomator' && strpos($f[0], 'cryptomator:') !== 0) continue;
        $mp = preg_replace_callback('/\\\\([0-7]{3})/', function ($m) { return chr(octdec($m[1])); }, $f[1]);
        $real = realpath($p['root'] . $mp);
        if ($real === false || !is_dir($real)) continue;
        foreach ($vols as $v) if (fb_inside($real, $v['path'])) continue 2;
        $name = basename($real);
        if (!fb_valid_name($name) || isset($out['c:' . $name])) continue;
        $out['c:' . $name] = array('label' => $name, 'path' => $real, 'kind' => 'vault', 'access' => 'rw');
    }
    uksort($out, 'strcasecmp');
    return $out;
}

// ---------------------------------------------------------------------------------------------
// Linux rights. The app runs as root, so for everyone but administrators it checks what Linux would let that
// user do - as Samba does inside a share, and as the user's own login would outside one: traverse (x) every
// folder on the way, read (r) / write (w) the thing itself, and the sticky bit of /tmp-like folders.

// uid and every gid of a user (main group and the groups listing them)
function fb_unix_ids($user)
{
    static $c = array();
    if (isset($c[$user])) return $c[$user];
    $ids = fb_user_ids($user);
    if ($ids === null) return $c[$user] = null;
    $g = array($ids[1] => true);
    foreach (fb_groups() as $name => $grp) if (in_array($user, $grp[1], true)) $g[$grp[0]] = true;
    return $c[$user] = array($ids[0], $g);
}

// may the user do $bits ("r", "w", "x", any mix) to $st (a stat array)?
function fb_unix_bits($st, $ids, $bits)
{
    if ($ids[0] === 0) return true;
    $m = $st['mode'];
    $shift = $st['uid'] === $ids[0] ? 6 : (isset($ids[1][$st['gid']]) ? 3 : 0);
    foreach (str_split($bits) as $b) {
        $need = $b === 'r' ? 4 : ($b === 'w' ? 2 : 1);
        if (!(($m >> $shift) & $need)) return false;
    }
    return true;
}

// Inside a share's folder Samba's rules for that share hold too, however it is reached (the WD makes share
// folders drwxrwxrwx, so Linux alone would open every share to everyone): no access, or read only.
function fb_share_rule($user, $path, $bits, &$why = null)
{
    static $c = array();
    if (!isset($c[$user])) {
        $list = array();
        foreach (fb_shares() as $n => $s) if ($s['path'] !== '/') $list[$s['path']] = array($n, fb_share_access($user, $n));
        uksort($list, function ($a, $b) { return strlen($b) - strlen($a); });   // the innermost share decides
        $c[$user] = $list;
    }
    foreach ($c[$user] as $p => $na) {
        if (!fb_inside($path, $p)) continue;
        if ($na[1] === '') { $why = 'the share "' . $na[0] . '" is not open to ' . $user; return false; }
        if ($na[1] === 'ro' && strpos($bits, 'w') !== false) { $why = 'the share "' . $na[0] . '" is read only for ' . $user; return false; }
        return true;
    }
    return true;
}

// $user may reach $path (x on every folder above it) and do $bits to it; administrators always may.
// $why: what stopped it, for the message.
function fb_unix_can($user, $path, $bits, &$why = null)
{
    if (fb_user_is_admin($user)) return true;
    if (!fb_share_rule($user, $path, $bits, $why)) return false;
    $ids = fb_unix_ids($user);
    if ($ids === null) { $why = 'no such Linux user'; return false; }
    static $dirOk = array();
    $parts = explode('/', trim($path, '/'));
    $name = array_pop($parts);
    $d = '';
    foreach ($parts as $seg) {
        $d .= '/' . $seg;
        $k = $user . "\0" . $d;
        if (!isset($dirOk[$k])) { $st = @stat($d); $dirOk[$k] = $st && fb_unix_bits($st, $ids, 'x'); }
        if (!$dirOk[$k]) { $why = 'the folder "' . basename($d) . '" (' . fb_unix_desc($d) . ') may not be passed'; return false; }
    }
    if ($bits === '') return true;
    $st = @stat($path);
    if (!$st) { $why = 'it is not there'; return false; }
    if (!fb_unix_bits($st, $ids, $bits)) {
        $what = array('r' => 'read', 'w' => 'changed', 'x' => (is_dir($path) ? 'opened' : 'run'));
        $why = '"' . ($name === '' ? '/' : $name) . '" (' . fb_unix_desc($path) . ') may not be ' . $what[substr($bits, -1)] . ' by ' . $user;
        if ($bits === 'rx' || $bits === 'xr') $why = '"' . $name . '" (' . fb_unix_desc($path) . ') may not be opened by ' . $user;
        if ($bits === 'wx') $why = 'nothing may be added to or removed from "' . $name . '" (' . fb_unix_desc($path) . ') by ' . $user;
        return false;
    }
    return true;
}

// "drwx------ root" - the rights and owner, for messages
function fb_unix_desc($p)
{
    $st = @stat($p);
    if (!$st) return '?';
    $names = fb_uid_names();
    return fb_perms($st['mode']) . ' ' . (isset($names[$st['uid']]) ? $names[$st['uid']] : $st['uid']);
}

// may the user remove or rename $entry inside $dir? (w+x on the folder; in a sticky folder only their own things)
function fb_unix_may_remove($user, $dir, $entry, &$why = null)
{
    if (!fb_unix_can($user, $dir, 'wx', $why)) return false;
    if (fb_user_is_admin($user)) return true;
    $ds = @stat($dir);
    $es = @lstat($entry);
    $ids = fb_unix_ids($user);
    if ($ds && ($ds['mode'] & 01000) && $es && $es['uid'] !== $ids[0] && $ds['uid'] !== $ids[0]) {
        $why = '"' . basename($dir) . '" lets everyone remove only their own things (sticky), and "' . basename($entry) . '" is not ' . $user . '\'s';
        return false;
    }
    return true;
}

// the same for one thing found while walking a tree (the folders above it were checked already)
function fb_unix_here($user, $path, $bits, &$why = null)
{
    if (fb_user_is_admin($user)) return true;
    $why = null;
    if (!fb_share_rule($user, $path, $bits, $why)) return false;
    $ids = fb_unix_ids($user);
    $st = @stat($path);
    return $ids !== null && $st && fb_unix_bits($st, $ids, $bits);
}

function fb_unix_msg($user, $why)
{
    if (strpos($why, 'the share "') === 0) return 'Not allowed: ' . $why . '.';
    return 'Linux does not let ' . $user . ' do this: ' . $why . '.';
}

// What users who are not administrators may browse besides their shares (an administrator sets it):
// 'shares' (only their shares), 'volumes' (also the volumes, as far as Linux lets them) or 'system' (also Root).
function fb_app_config()
{
    $c = fb_read_json(fb_paths()['data'] . '/config.json');
    $c = is_array($c) ? $c : array();
    if (!isset($c['others']) || !in_array($c['others'], array('shares', 'volumes', 'system'), true)) $c['others'] = 'volumes';
    return $c;
}

function fb_save_app_config($in)
{
    $c = fb_app_config();
    if (isset($in['others']) && in_array($in['others'], array('shares', 'volumes', 'system'), true)) $c['others'] = $in['others'];
    $p = fb_paths();
    fb_mkdir_private($p['data']);
    fb_write_file($p['data'] . '/config.json', json_encode($c));
    return $c;
}

// id => array(label, path, kind, access) for $user
function fb_locations($user)
{
    $admin = fb_user_is_admin($user);
    $locs = array();
    $others = $admin ? 'system' : fb_app_config()['others'];
    if ($others === 'system') {
        $r = fb_test_env('FB_ROOT');
        $real = realpath($r !== false ? $r : '/');
        if ($real !== false) $locs['r:'] = array('label' => 'Root', 'path' => $real, 'kind' => 'root', 'access' => 'rw');
    }
    // for users the volumes they can reach; inside, Linux's rights decide (as for their own login)
    if ($others !== 'shares') {
        foreach (fb_volumes() as $id => $v) if ($admin || fb_unix_can($user, $v['path'], 'x')) $locs[$id] = $v;
        foreach (fb_vault_mounts() as $id => $v) if ($admin || fb_unix_can($user, $v['path'], 'x')) $locs[$id] = $v;
    }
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
    return $real === $root || $root === '/' || strpos($real, rtrim($root, '/') . '/') === 0;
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
    $why = '';
    if (!fb_unix_can($user, $real, is_dir($real) ? 'x' : '', $why)) { $error = fb_unix_msg($user, $why); return null; }
    return $real;
}

// A folder the user may write to (a share with read/write access, or any volume folder for administrators)
function fb_resolve_writable($user, $locId, $rel, &$error, &$loc = null)
{
    $real = fb_resolve($user, $locId, $rel, $error, $loc);
    if ($real === null) return null;
    if ($loc['access'] !== 'rw') { $error = 'You can only read "' . $loc['label'] . '".'; return null; }
    $why = '';
    if (!fb_unix_can($user, $real, 'wx', $why)) { $error = fb_unix_msg($user, $why); return null; }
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

// The top of the system (Root, "/" itself) is protected even for administrators: only viewing, new folders
// and info there - nothing in it is renamed, deleted, moved, overwritten or has its rights changed.
define('FB_ROOT_TOP', 'The top of the system (/) is protected: here you can only view, make new folders and see info.');
function fb_root_top($loc, $dir)
{
    return $loc && $loc['kind'] === 'root' && $dir === $loc['path'];
}

// permissions for something new: as Samba makes them on the data volume, the usual ones in the system (Root)
function fb_new_mode($loc, $isDir)
{
    if ($loc['kind'] === 'root') return $isDir ? 0755 : 0644;
    return 0777;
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
    $why = '';
    if (!fb_unix_can($user, $dir, 'r', $why)) { $error = fb_unix_msg($user, $why); return null; }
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
        $items[] = array('n' => $n, 'd' => $isDir, 's' => $isDir ? 0 : fb_stat_size($s, $p), 'm' => $s['mtime'],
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
    $mode = fb_new_mode($loc, true);
    if (!@mkdir($p, $mode)) { $error = 'The folder could not be created.'; return false; }
    @chmod($p, $mode);
    fb_give($p, $user);
    return true;
}

function fb_rename($user, $locId, $rel, $from, $to, &$error)
{
    $loc = null;
    $dir = fb_resolve_writable($user, $locId, $rel, $error, $loc);
    if ($dir === null) return false;
    if (fb_root_top($loc, $dir)) { $error = FB_ROOT_TOP; return false; }
    $a = fb_child($user, $dir, $from, $loc, $error);
    if ($a === null) return false;
    $b = fb_child($user, $dir, $to, $loc, $error);
    if ($b === null) return false;
    if (!file_exists($a) && !is_link($a)) { $error = '"' . $from . '" is not there any more.'; return false; }
    if ($from === $to) return true;
    $why = '';
    if (!fb_unix_may_remove($user, $dir, $a, $why)) { $error = fb_unix_msg($user, $why); return false; }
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
    $why = '';
    if (!fb_unix_can($user, $p, 'r', $why)) { $error = fb_unix_msg($user, $why); return null; }
    $size = fb_fsize($p);
    if ($size > $max) { $error = 'The file is larger than ' . round($max / 1048576) . ' MB.'; return null; }
    $s = @file_get_contents($p, false, null, 0, $max + 1);
    if ($s === false) { $error = 'The file cannot be read.'; return null; }
    if (strlen($s) > $max) { $error = 'The file is larger than ' . round($max / 1048576) . ' MB.'; return null; }
    if (fb_is_binary($s)) { $error = 'This is not a text file.'; return null; }
    if (!preg_match('//u', $s)) $s = utf8_encode_fallback($s);
    clearstatcache(true, $p);
    return array('text' => $s, 'mtime' => filemtime($p), 'size' => $size, 'writable' => $loc['access'] === 'rw' && fb_unix_can($user, $p, 'w') && fb_unix_can($user, $dir, 'wx'));
}

// ---------------------------------------------------------------------------------------------
// Downloads as tar: the size, as dl.php will send it (to warn before a very large one)

function fb_tar_long_size($s)
{
    return strlen($s) > 100 ? 512 + (int)ceil((strlen($s) + 1) / 512) * 512 : 0;
}

function fb_tar_size($user, $locId, $rel, $names, &$error)
{
    $loc = null;
    $dir = fb_resolve($user, $locId, $rel, $error, $loc);
    if ($dir === null) return null;
    $r = array('size' => 1024, 'files' => 0, 'partial' => false);
    $end = microtime(true) + 15;
    foreach ((array)$names as $n) {
        $p = fb_child($user, $dir, (string)$n, $loc, $error);
        if ($p === null) return null;
        if (!fb_tar_size_walk($p, (string)$n, $user, $r, $end)) { $r['partial'] = true; break; }
    }
    return $r;
}

function fb_tar_size_walk($p, $name, $user, &$r, $end)
{
    if (microtime(true) > $end) return false;
    $admin = fb_user_is_admin($user);
    if (!$admin && fb_is_vetoed(basename($p))) return true;
    $l = @lstat($p);
    if ($l === false) return true;
    if (!$admin && ($l['mode'] & 0170000) !== 0120000 && !fb_unix_here($user, $p, ($l['mode'] & 0170000) === 0040000 ? 'rx' : 'r')) return true;
    $t = $l['mode'] & 0170000;
    if ($t === 0120000) { $r['size'] += fb_tar_long_size($name) + fb_tar_long_size((string)@readlink($p)) + 512; return true; }
    if ($t === 0040000) {
        $r['size'] += fb_tar_long_size($name . '/') + 512;
        $d = @scandir($p);
        if ($d) foreach ($d as $e) if ($e !== '.' && $e !== '..' && !fb_tar_size_walk($p . '/' . $e, $name . '/' . $e, $user, $r, $end)) return false;
        return true;
    }
    if ($t !== 0100000) return true;
    $r['files']++;
    $r['size'] += fb_tar_long_size($name) + 512 + ceil(fb_stat_size($l, $p) / 512) * 512;
    return true;
}

// a piece of any file, for the hex and "text only" views (at most 256 KB at a time)
function fb_read_bytes($user, $locId, $rel, $name, $offset, $length, &$error)
{
    $loc = null;
    $dir = fb_resolve($user, $locId, $rel, $error, $loc);
    if ($dir === null) return null;
    $p = fb_child($user, $dir, $name, $loc, $error);
    if ($p === null) return null;
    if (!is_file($p)) { $error = 'Not a file.'; return null; }
    $why = '';
    if (!fb_unix_can($user, $p, 'r', $why)) { $error = fb_unix_msg($user, $why); return null; }
    $size = fb_fsize($p);
    $offset = max(0.0, fb_bytes_arg($offset));
    $length = max(0, min(262144, (int)$length));
    $fh = @fopen($p, 'rb');
    if (!$fh) { $error = 'The file cannot be read.'; return null; }
    $data = '';
    if ($offset > 0 && !fb_seek($fh, $offset)) { fclose($fh); $error = 'The file cannot be read there.'; return null; }
    while (strlen($data) < $length && !feof($fh)) {
        $b = fread($fh, $length - strlen($data));
        if ($b === false || $b === '') break;
        $data .= $b;
    }
    fclose($fh);
    return array('size' => $size, 'offset' => $offset, 'data' => base64_encode($data), 'binary' => fb_is_binary(substr($data, 0, 65536)));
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
    if (fb_root_top($loc, $dir)) { $error = FB_ROOT_TOP; return false; }
    if (!is_string($text) || strlen($text) > FB_TEXT_EDIT_MAX) { $error = 'The text is larger than 1 MB.'; return false; }
    $exists = is_file($p);
    $why = '';
    if ($exists && !fb_unix_can($user, $p, 'w', $why)) { $error = fb_unix_msg($user, $why); return false; }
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
    else { @chmod($tmp, fb_new_mode($loc, false)); }
    if (!@rename($tmp, $target)) { @unlink($tmp); $error = 'The file could not be saved.'; return false; }
    if (!$st) fb_give($target, $user);
    clearstatcache(true, $target);
    return filemtime($target);
}

// ---------------------------------------------------------------------------------------------
// File info (F9): everything about one item; administrators can change its rights and owner

function fb_kind($mode)
{
    $t = $mode & 0170000;
    $k = array(0100000 => 'file', 0040000 => 'folder', 0120000 => 'link', 0010000 => 'pipe', 0140000 => 'socket',
        0020000 => 'character device', 0060000 => 'block device');
    return isset($k[$t]) ? $k[$t] : 'unknown';
}

function fb_item($user, $locId, $rel, $name, &$error, &$loc = null, &$dir = null)
{
    $dir = fb_resolve($user, $locId, $rel, $error, $loc);
    if ($dir === null) return null;
    $p = fb_child($user, $dir, $name, $loc, $error);
    if ($p === null) return null;
    if (!file_exists($p) && !is_link($p)) { $error = '"' . $name . '" is not there any more.'; return null; }
    return $p;
}

function fb_info($user, $locId, $rel, $name, &$error)
{
    $loc = null;
    $dir = null;
    $p = fb_item($user, $locId, $rel, $name, $error, $loc, $dir);
    if ($p === null) return null;
    clearstatcache();
    $l = lstat($p);
    $isLink = fb_kind($l['mode']) === 'link';
    $s = $isLink ? @stat($p) : $l;
    $admin = fb_user_is_admin($user);
    $uids = fb_uid_names();
    $gids = array();
    foreach (fb_groups() as $g => $info) if (!isset($gids[$info[0]])) $gids[$info[0]] = $g;
    $out = array(
        'name' => $name, 'path' => trim($rel . '/' . $name, '/'), 'real' => $admin ? $p : '',
        'kind' => fb_kind($l['mode']), 'target' => $isLink ? (string)@readlink($p) : '',
        'targetKind' => $isLink ? ($s ? fb_kind($s['mode']) : 'missing') : '',
        'size' => ($l['mode'] & 0170000) === 0100000 ? fb_stat_size($l, $p) : (float)$l['size'], 'disk' => isset($l['blocks']) && $l['blocks'] >= 0 ? (float)$l['blocks'] * 512 : null,
        'mtime' => $l['mtime'], 'ctime' => $l['ctime'], 'atime' => $l['atime'],
        'uid' => $l['uid'], 'gid' => $l['gid'],
        'owner' => isset($uids[$l['uid']]) ? $uids[$l['uid']] : (string)$l['uid'],
        'group' => isset($gids[$l['gid']]) ? $gids[$l['gid']] : (string)$l['gid'],
        'mode' => $l['mode'] & 07777, 'perms' => fb_perms($l['mode']),
        'canChange' => $admin && !fb_root_top($loc, $dir), 'protected' => fb_root_top($loc, $dir), 'inside' => null,
    );
    if (!$isLink && $out['kind'] === 'folder') $out['inside'] = fb_count_inside($p, $admin, 4.0);
    if ($admin) {
        $out['owners'] = array_values(array_unique(array_merge(array('root'), array_values($uids))));
        $out['groups'] = array_keys(fb_groups());
    }
    return $out;
}

// files, folders, bytes and space on disk inside a folder - for a few seconds at most (huge folders: "at least")
function fb_count_inside($dir, $admin, $seconds)
{
    $r = array('files' => 0, 'folders' => 0, 'size' => 0, 'disk' => 0, 'partial' => false);
    $end = microtime(true) + $seconds;
    $stack = array($dir);
    while ($stack) {
        $d = array_pop($stack);
        $h = @opendir($d);
        if (!$h) continue;
        while (($n = readdir($h)) !== false) {
            if ($n === '.' || $n === '..') continue;
            if (!$admin && fb_is_vetoed($n)) continue;
            $p = $d . '/' . $n;
            $l = @lstat($p);
            if ($l === false) continue;
            $r['disk'] += isset($l['blocks']) && $l['blocks'] > 0 ? (float)$l['blocks'] * 512 : 0;
            if (($l['mode'] & 0170000) === 0040000) { $r['folders']++; $stack[] = $p; }
            else { $r['files']++; $r['size'] += ($l['mode'] & 0170000) === 0100000 ? fb_st_size($l) : (float)$l['size']; }
            if (microtime(true) > $end) { $r['partial'] = true; closedir($h); return $r; }
        }
        closedir($h);
    }
    return $r;
}

// administrators only: rights ("0755" or null to keep), owner and group (names, '' to keep), optionally inside too
function fb_chattr($user, $locId, $rel, $name, $mode, $owner, $group, $recursive, &$error)
{
    if (!fb_user_is_admin($user)) { $error = 'Only administrators can change rights and owners.'; return false; }
    $loc = null;
    $dir = null;
    $p = fb_item($user, $locId, $rel, $name, $error, $loc, $dir);
    if ($p === null) return false;
    if (fb_root_top($loc, $dir)) { $error = FB_ROOT_TOP; return false; }
    $m = null;
    if ($mode !== null && $mode !== '') {
        if (!preg_match('/^[0-7]{3,4}$/', $mode)) { $error = 'Rights are 3 or 4 digits from 0 to 7, like 0755.'; return false; }
        $m = octdec($mode);
    }
    $uid = null;
    $gid = null;
    if ($owner !== '') {
        $ids = fb_user_ids($owner);
        if ($ids === null) { $error = 'No such user: ' . $owner; return false; }
        $uid = $ids[0];
    }
    if ($group !== '') {
        $g = fb_groups();
        if (!isset($g[$group])) { $error = 'No such group: ' . $group; return false; }
        $gid = $g[$group][0];
    }
    $fails = 0;
    $one = function ($f) use ($m, $uid, $gid, &$fails) {
        $isLink = is_link($f);
        if ($m !== null && !$isLink && !@chmod($f, $m)) $fails++;
        if ($uid !== null && !@lchown($f, $uid)) $fails++;
        if ($gid !== null && !@lchgrp($f, $gid)) $fails++;
    };
    @set_time_limit(0);
    if ($recursive && is_dir($p) && !is_link($p)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $f) $one($f->getPathname());
    }
    $one($p);
    clearstatcache();
    if ($fails) { $error = $fails . ' change(s) could not be made.'; return false; }
    return true;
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
        'font' => array('family' => '', 'style' => 'regular', 'size' => 13),
        'colors' => true,
        'theme' => array(),
        'warn' => array(),                 // a warning switched off: its name => false (readonly, top, bigtar)
        'warnAll' => true,                 // all warnings on / off
        'oneClick' => false,
        'dual' => false,
        'panels' => array(),
        'favs' => array(),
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
    foreach (array('hidden', 'foldersFirst', 'colors', 'oneClick', 'dual', 'warnAll') as $k) if (isset($in[$k])) $o[$k] = (bool)$in[$k];
    if (isset($in['warn']) && is_array($in['warn'])) {
        $o['warn'] = array();
        foreach (array('readonly', 'top', 'bigtar') as $k) if (isset($in['warn'][$k])) $o['warn'][$k] = (bool)$in['warn'][$k];
    }
    // the panels' colours (Style): #rrggbb colours, switches, and the brightness of the inactive panel
    if (isset($in['theme']) && is_array($in['theme'])) {
        $o['theme'] = array();
        foreach (array('text', 'bg', 'bg2', 'mark', 'markBg', 'cursor', 'cursorText', 'border', 'inCursor', 'inMark', 'pText', 'pBg', 'pInText', 'pInBg', 'kExe', 'kScript', 'kMedia', 'kDoc') as $k) {
            if (isset($in['theme'][$k]) && is_string($in['theme'][$k]) && preg_match('/^#[0-9a-fA-F]{6}$/', $in['theme'][$k])) $o['theme'][$k] = strtolower($in['theme'][$k]);
        }
        foreach (array('frame', 'useBorder', 'inverted', 'inactiveSel') as $k) if (isset($in['theme'][$k])) $o['theme'][$k] = (bool)$in['theme'][$k];
        if (isset($in['theme']['dim'])) $o['theme']['dim'] = max(40, min(100, (int)$in['theme']['dim']));
    }
    $place = function ($t) {
        if (!is_array($t) || !isset($t['loc']) || !is_string($t['loc']) || !preg_match('/^(r:|[vs]:.{1,128})$/', $t['loc'])) return null;
        $path = isset($t['path']) && is_string($t['path']) ? substr($t['path'], 0, 4000) : '';
        return array('loc' => $t['loc'], 'path' => $path);
    };
    if (isset($in['panels']) && is_array($in['panels'])) {
        $o['panels'] = array();
        foreach (array_slice(array_values($in['panels']), 0, 2) as $pn) {
            $tabs = array();
            if (is_array($pn) && isset($pn['tabs']) && is_array($pn['tabs'])) {
                foreach (array_slice(array_values($pn['tabs']), 0, 30) as $t) {
                    $pl = $place($t);
                    if ($pl === null) continue;
                    $pl['name'] = isset($t['name']) && is_string($t['name']) ? substr($t['name'], 0, 60) : '';
                    $pl['lock'] = isset($t['lock']) && in_array($t['lock'], array('', 'locked', 'dirs', 'newtab'), true) ? $t['lock'] : '';
                    $tabs[] = $pl;
                }
            }
            $o['panels'][] = array('tabs' => $tabs, 'tab' => is_array($pn) && isset($pn['tab']) ? max(0, min(count($tabs) - 1, (int)$pn['tab'])) : 0);
        }
    }
    if (isset($in['favs']) && is_array($in['favs'])) {
        $o['favs'] = array();
        foreach (array_slice(array_values($in['favs']), 0, 50) as $f) { $pl = $place($f); if ($pl !== null) $o['favs'][] = $pl; }
    }
    if (isset($in['font']) && is_array($in['font'])) {
        $f = $in['font'];
        if (isset($f['family']) && is_string($f['family']) && preg_match('/^[A-Za-z0-9 ._-]{0,60}$/', $f['family'])) $o['font']['family'] = trim($f['family']);
        if (isset($f['style']) && in_array($f['style'], array('regular', 'bold', 'italic', 'bolditalic'), true)) $o['font']['style'] = $f['style'];
        if (isset($f['size'])) $o['font']['size'] = max(9, min(24, (int)$f['size']));
    }
    $enums = array('sizes' => array('short', 'exact'), 'dates' => array('iso', 'dmy', 'mdy', 'long'), 'rows' => array('compact', 'normal', 'large'),
        'dblclick' => array('view', 'download', 'tick'), 'window' => array('docked', 'floating', 'full'));
    foreach ($enums as $k => $vals) if (isset($in[$k]) && in_array($in[$k], $vals, true)) $o[$k] = $in[$k];
    if (isset($in['start']) && is_string($in['start']) && ($in['start'] === 'last' || preg_match('/^(r:|[vs]:.{1,128})$/', $in['start']))) $o['start'] = $in['start'];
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

// the largest upload piece PHP accepts here (upload_max_filesize, post_max_size; 0 = no limit)
function fb_ini_bytes($v)
{
    $v = trim((string)$v);
    if ($v === '') return 0;
    $n = (float)$v;
    $u = strtolower(substr($v, -1));
    if ($u === 'g') $n *= 1073741824; elseif ($u === 'm') $n *= 1048576; elseif ($u === 'k') $n *= 1024;
    return (int)$n;
}

function fb_max_piece()
{
    $max = 4 * 1048576;
    $u = fb_ini_bytes(ini_get('upload_max_filesize'));
    $p = fb_ini_bytes(ini_get('post_max_size'));
    if ($u > 0) $max = min($max, $u);
    if ($p > 0) $max = min($max, $p - 65536);
    return max(65536, $max);
}

// ---------------------------------------------------------------------------------------------
// Uploads: the page sends a file in pieces, written straight into a hidden part file next to the target

function fb_upload_file($id)
{
    return fb_paths()['uploads'] . '/' . $id . '.json';
}

function fb_upload_start($user, $locId, $rel, $name, $size, $policy, &$error, $owner = '')
{
    if ($owner !== '' && $owner !== $user) {
        if (!fb_user_is_admin($user)) { $error = 'Only administrators can choose the owner.'; return null; }
        if (!in_array($owner, fb_owner_choices(), true)) { $error = 'No such user: ' . $owner; return null; }
    } else {
        $owner = $user;
    }
    $loc = null;
    $dir = fb_resolve_writable($user, $locId, $rel, $error, $loc);
    if ($dir === null) return null;
    if (fb_root_top($loc, $dir)) { $error = FB_ROOT_TOP; return null; }
    $target = fb_child($user, $dir, $name, $loc, $error);
    if ($target === null) return null;
    $size = fb_bytes_arg($size);
    if ($size < 0) { $error = 'Bad file size.'; return null; }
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
    fb_write_file(fb_upload_file($id), json_encode(array('user' => $user, 'owner' => $owner, 'part' => $part, 'target' => $dir . '/' . $name,
        'name' => $name, 'size' => $size, 'done' => 0, 'loc' => $loc['path'], 'mode' => fb_new_mode($loc, false))));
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
    $have = fb_fsize($u['part']);
    if ((float)$offset !== $have) { $error = 'out of step'; return array('have' => $have); }
    $out = @fopen($u['part'], 'ab');
    if (!$out) { $error = 'Cannot write the file.'; return false; }
    $n = stream_copy_to_stream($in, $out, (int)min(1073741824, max(0, $u['size'] - $have) + 1));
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
    if (!is_file($u['part']) || fb_fsize($u['part']) !== (float)$u['size']) { $error = 'The upload is not complete.'; return false; }
    if (is_dir($u['target'])) { $error = 'A folder with this name appeared meanwhile.'; return false; }
    if (!@rename($u['part'], $u['target'])) { $error = 'The file could not be put in place.'; return false; }
    @chmod($u['target'], isset($u['mode']) ? (int)$u['mode'] : 0777);
    fb_give($u['target'], isset($u['owner']) ? $u['owner'] : $user);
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
    if ($op !== 'copy' && fb_root_top($loc, $srcDir)) { $error = FB_ROOT_TOP; return null; }
    $items = array();
    foreach ($names as $n) {
        $p = fb_child($user, $srcDir, $n, $loc, $error);
        if ($p === null) return null;
        if (!file_exists($p) && !is_link($p)) { $error = '"' . $n . '" is not there any more.'; return null; }
        $why = '';
        if ($op === 'copy' && !is_link($p) && !fb_unix_can($user, $p, is_dir($p) ? 'rx' : 'r', $why)) { $error = fb_unix_msg($user, $why); return null; }
        if ($op !== 'copy' && !fb_unix_may_remove($user, $srcDir, $p, $why)) { $error = fb_unix_msg($user, $why); return null; }
        $items[] = $p;
    }
    $dest = '';
    $keep = false;
    if ($op !== 'delete') {
        $dloc = null;
        $dest = fb_resolve_writable($user, isset($in['dest_loc']) ? $in['dest_loc'] : '', isset($in['dest_path']) ? $in['dest_path'] : '', $error, $dloc);
        if ($dest === null) return null;
        if (!is_dir($dest)) { $error = 'The destination is not a folder.'; return null; }
        if (fb_root_top($dloc, $dest)) { $error = FB_ROOT_TOP; return null; }
        $keep = $dloc['kind'] === 'root';
        foreach ($items as $p) {
            $r = is_link($p) ? $p : realpath($p);
            if ($r === $dest || ($op === 'move' && dirname($p) === $dest)) { $error = 'The destination is the folder the items are already in.'; return null; }
            if (is_dir($p) && !is_link($p) && fb_inside($dest, $r)) { $error = 'A folder cannot be ' . ($op === 'copy' ? 'copied' : 'moved') . ' into itself.'; return null; }
        }
    }
    $policy = isset($in['policy']) && in_array($in['policy'], array('overwrite', 'skip', 'rename'), true) ? $in['policy'] : 'skip';
    // an administrator may choose who the copied / moved items belong to: a user, or the destination folder's owner
    $own = null;
    $owner = isset($in['owner']) && is_string($in['owner']) ? $in['owner'] : '';
    if ($owner !== '' && $op !== 'delete') {
        if (!fb_user_is_admin($user)) { $error = 'Only administrators can choose the owner.'; return null; }
        if ($owner === ':target') {
            $ds = @stat($dest);
            if ($ds) $own = array($ds['uid'], $ds['gid']);
        } else {
            if (!in_array($owner, fb_owner_choices(), true)) { $error = 'No such user: ' . $owner; return null; }
            $ids = fb_user_ids($owner);
            $own = array($ids[0], $ids[1]);
        }
    }
    if (!fb_can_exec()) { $error = 'This NAS\'s PHP is not allowed to start programs (exec), so copy, move and delete cannot run.'; return null; }
    $p = fb_paths();
    fb_mkdir_private($p['data']);
    fb_mkdir_private($p['jobs']);
    foreach (glob($p['jobs'] . '/*.json') ?: array() as $f) if (time() - (int)@filemtime($f) > 7 * 86400) @unlink($f);
    $id = bin2hex(random_bytes(8));
    $job = array('id' => $id, 'user' => $user, 'op' => $op, 'items' => $items, 'dest' => $dest, 'policy' => $policy, 'keep' => $keep, 'own' => $own,
        'state' => 'queued', 'started' => time(), 'files' => 0, 'filesDone' => 0, 'bytes' => 0, 'bytesDone' => 0,
        'current' => '', 'errors' => array(), 'skipped' => 0,
        'label' => ucfirst($op) . ' ' . (count($names) === 1 ? '"' . $names[0] . '"' : count($names) . ' items'));
    if (!fb_write_file(fb_job_file($id), json_encode($job))) { $error = 'The job could not be saved.'; return null; }
    fb_job_spawn($id);
    return $job;
}

// PHP functions the app calls (test/functions.php lists them; test.sh checks this list is complete).
// The NAS's PHP is built without some (fnmatch), so the page warns administrators about any that are missing.
function fb_needed_functions()
{
    return preg_split('/\s+/', trim('array_filter array_keys array_map array_merge array_pop array_replace_recursive array_slice array_unique '
        . 'array_unshift array_values base64_encode basename bin2hex ceil chgrp chmod chown chr clearstatcache closedir '
        . 'connection_aborted count crypt decoct define defined dirname disk_free_space disk_total_space end '
        . 'error_get_last escapeshellarg exec explode fclose feof fflush file file_exists file_get_contents '
        . 'file_put_contents filemtime filesize flock floor flush fmod fopen fread fseek ftruncate func_num_args fwrite '
        . 'getenv gethostname getmypid glob gmdate gmmktime hash hash_equals hash_final hash_init hash_update header '
        . 'headers_sent hex2bin html_entity_decode htmlspecialchars http_response_code ignore_user_abort implode in_array '
        . 'ini_get ini_set is_array is_dir is_executable is_file is_float is_int is_link is_resource is_scalar is_string '
        . 'is_uploaded_file json_decode json_encode ksort lchgrp lchown lstat ltrim max microtime min mkdir mt_rand '
        . 'natcasesort ob_end_flush ob_get_level octdec opendir ord parse_url pathinfo pow preg_match preg_match_all '
        . 'preg_quote preg_replace preg_replace_callback preg_split proc_close proc_get_status proc_open proc_terminate '
        . 'random_bytes range rawurldecode rawurlencode readdir readlink realpath register_shutdown_function rename '
        . 'rewind rmdir round rsort rtrim scandir session_name session_save_path session_start session_status '
        . 'session_write_close set_time_limit setcookie sleep sort sprintf stat str_ireplace str_pad str_repeat '
        . 'str_replace str_split strcasecmp stream_copy_to_stream stream_select stream_set_blocking strip_tags stripos '
        . 'strlen strpbrk strpos strrpos strtolower strtoupper substr substr_replace symlink sys_get_temp_dir time touch '
        . 'trim ucfirst uksort unlink usleep usort'));
}

function fb_missing_functions()
{
    $off = array_map('trim', explode(',', strtolower((string)ini_get('disable_functions'))));
    $m = array();
    foreach (fb_needed_functions() as $f) if (!function_exists($f) || in_array($f, $off, true)) $m[] = $f;
    return $m;
}

// ---------------------------------------------------------------------------------------------
// Big files on a 32-bit PHP (the NAS is armv7). PHP's integers are 32-bit there: stat() and filesize() give a file
// over 2 GB a wrapped size (3 GB reads as -1 GB, 5 GB as 1 GB) and fseek() cannot go past 2 GB; reading and writing
// straight through work. Sizes are kept as floats, mended here.

// the size in a stat() result, mended with its block count (exact enough for lists; fb_fsize() is exact)
function fb_st_size($st)
{
    $s = (float)$st['size'];
    if (PHP_INT_SIZE >= 8) return $s;
    if ($s < 0) $s += 4294967296.0;
    $disk = isset($st['blocks']) && $st['blocks'] > 0 ? (float)$st['blocks'] * 512 : 0.0;
    if ($disk > $s + 2147483648.0) $s += round(($disk - $s) / 4294967296.0) * 4294967296.0;
    return $s;
}

// a file's exact size (0 when it is not there); on a 32-bit PHP a file that may be over 2 GB is asked of stat / ls
function fb_fsize($p)
{
    clearstatcache(true, $p);
    return fb_stat_size(@stat($p), $p);
}

// the exact size from a stat() result of $p (asked of stat / ls only when it cannot be told from it)
function fb_stat_size($st, $p)
{
    if (PHP_INT_SIZE >= 8) return $st ? (float)$st['size'] : 0.0;
    // trusted when the space it takes on the disk matches a size under 2 GB (not sparse, not wrapped)
    if ($st && $st['blocks'] >= 0) {
        $disk = (float)$st['blocks'] * 512;
        if ($st['size'] >= 0 && $disk >= $st['size'] && $disk < 2146435072.0) return (float)$st['size'];
        $s = fb_st_size($st);                           // a big file mended by its blocks: exact when they match it
        if ($disk >= $s && $disk - $s < 1073741824.0) return $s;
    }
    if ($st === false && !file_exists($p)) return 0.0;
    $s = fb_fsize_cmd($p);
    if ($s !== null) return $s;
    return $st ? fb_st_size($st) : 0.0;
}

function fb_fsize_cmd($p)
{
    static $how = null;
    if (!fb_can_exec()) return null;
    foreach ($how === null ? array('stat', 'ls') : array($how) as $h) {
        $out = array();
        $rc = 1;
        if ($h === 'stat') @exec('stat -L -c %s ' . escapeshellarg($p) . ' 2>/dev/null', $out, $rc);
        else {
            @exec('ls -lnLd ' . escapeshellarg($p) . ' 2>/dev/null', $out, $rc);
            if ($rc === 0 && $out) { $f = preg_split('/\s+/', trim($out[0])); $out = array(isset($f[4]) ? $f[4] : ''); }
        }
        $v = $out ? trim($out[0]) : '';
        if ($rc === 0 && preg_match('/^[0-9]{1,18}$/', $v)) { $how = $h; return (float)$v; }
    }
    return null;
}

// to a position in an open file, also past 2 GB on a 32-bit PHP (as far as fseek() goes, then read through)
function fb_seek($fh, $pos)
{
    if ($pos <= PHP_INT_MAX) return fseek($fh, (int)$pos) === 0;
    if (fseek($fh, PHP_INT_MAX) !== 0) return false;
    $left = $pos - PHP_INT_MAX;
    while ($left > 0) {
        $b = fread($fh, (int)min(8388608, $left));
        if ($b === false || $b === '') return false;
        $left -= strlen($b);
    }
    return true;
}

// a whole number of bytes from the page or a URL ("123"), as a float; -1 when it is not one
function fb_bytes_arg($v)
{
    if (is_int($v)) return $v >= 0 ? (float)$v : -1.0;
    if (is_float($v)) return $v >= 0 && floor($v) == $v && $v < 1e18 ? $v : -1.0;
    if (is_string($v) && preg_match('/^[0-9]{1,18}$/', $v)) return (float)$v;
    return -1.0;
}

// the remainder of a byte count divided by $n, for floats too
function fb_bmod($v, $n)
{
    return (int)fmod((float)$v, (float)$n);
}

// ---------------------------------------------------------------------------------------------
// A download list's log: lists/<id>.log, written by the runner and by the list's downloads; about 1 MB is kept
// (then the older half goes). Addresses lose their query strings and logins, tokens are hidden.

function fb_dl_log_file($id)
{
    return fb_paths()['data'] . '/lists/' . $id . '.log';
}

function fb_log_clean($s)
{
    $s = preg_replace('#\b([a-z][a-z0-9+.-]*://)[^/\s:@]+:[^/\s@]+@#i', '$1***@', (string)$s);
    $s = preg_replace('#\b((?:https?|ftps?)://[^\s?\'"]+)\?[^\s\'"]+#i', '$1?...', $s);
    $s = preg_replace('/\b(hf_)[A-Za-z0-9]{6,}/', '$1***', $s);
    $s = preg_replace('/\b(Bearer|Basic)\s+\S+/i', '$1 ***', $s);
    return preg_replace('/(password|passwd|token|secret)=\S+/i', '$1=***', $s);
}

// a time as the list shows it (its time zone)
function fb_dl_log_time($tz)
{
    $t = fb_test_env('FB_NOW');
    $d = new DateTime('@' . ($t !== false ? (int)$t : time()));
    try { if ($tz !== '') $d->setTimezone(new DateTimeZone($tz)); } catch (Exception $e) { }
    return $d->format('Y-m-d H:i:s');
}

function fb_dl_log($id, $msg, $tz = '')
{
    if (!is_string($id) || !preg_match('/^[a-f0-9]{16}$/', $id) || !is_dir(fb_paths()['data'] . '/lists')) return;
    $f = fb_dl_log_file($id);
    $out = '';
    $pad = str_repeat(' ', 21);
    foreach (preg_split('/\r?\n/', rtrim(fb_log_clean($msg))) as $i => $ln) $out .= ($i ? $pad : fb_dl_log_time($tz) . '  ') . $ln . "\n";
    $fp = @fopen($f, 'a');
    if (!$fp) return;
    flock($fp, LOCK_EX);
    fwrite($fp, $out);
    fflush($fp);
    clearstatcache(true, $f);
    if (fb_fsize($f) > 1048576) {
        $t = (string)@file_get_contents($f, false, null, max(0, (int)(fb_fsize($f) - 524288)));
        $t = substr($t, strpos($t, "\n") + 1);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, '(older lines were removed: the log keeps about 1 MB)' . "\n" . $t);
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    @chmod($f, 0600);
}

// "4.2 GB in 25 min (2.9 MB/s)"
function fb_dl_rate($bytes, $sec)
{
    $sec = max(0, (int)round($sec));
    $t = $sec < 60 ? $sec . ' s' : ($sec < 3600 ? floor($sec / 60) . ' min ' . ($sec % 60) . ' s' : floor($sec / 3600) . ' h ' . floor($sec % 3600 / 60) . ' min');
    return fb_human_bytes($bytes) . ' in ' . $t . ($sec > 0 && $bytes > 0 ? ' (' . fb_human_bytes($bytes / $sec) . '/s)' : '');
}

function fb_human_bytes($b)
{
    $u = array('bytes', 'KB', 'MB', 'GB', 'TB');
    $i = 0;
    $b = (float)$b;
    while ($b >= 1024 && $i < 4) { $b /= 1024; $i++; }
    return ($i ? round($b, 1) : round($b)) . ' ' . $u[$i];
}

// the last lines wget wrote (no progress lines), for the log
function fb_wget_tail($text, $n = 8)
{
    $lines = array_values(array_filter(array_map('rtrim', preg_split('/[\r\n]+/', (string)$text)), function ($l) {
        return trim($l) !== '' && !preg_match('/^\s*(\d+K[ .,]|\d+%\s|\[\s*=*>?\s*\])/', $l);
    }));
    return array_slice($lines, -$n);
}

// can PHP start programs here (exec, not in disable_functions)?
function fb_can_exec()
{
    if (!function_exists('exec')) return false;
    $off = array_map('trim', explode(',', strtolower((string)ini_get('disable_functions'))));
    return !in_array('exec', $off, true);
}

function fb_job_spawn($id)
{
    $php = 'php';
    foreach (array(PHP_BINDIR . '/php', '/usr/bin/php', '/usr/local/bin/php', '/usr/sbin/php') as $c) {
        if (@is_executable($c)) { $php = $c; break; }
    }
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
        if (!$j || $j['user'] !== $user || $j['op'] === 'search') continue;
        $running = in_array($j['state'], array('queued', 'running'), true);
        if (!$running && time() - (int)@filemtime($f) > 3600) continue;
        if ($j['state'] === 'running' && time() - (int)@filemtime($f) > 120) $j['state'] = 'stalled';
        unset($j['items'], $j['args'], $j['url'], $j['hdrs'], $j['dl'], $j['wget'], $j['moves'], $j['rmdirs'], $j['part'], $j['final'], $j['flist'], $j['ca']);
        $j['dest'] = '';
        $out[] = $j;
    }
    usort($out, function ($a, $b) { return $b['started'] - $a['started']; });
    return $out;
}

// ---------------------------------------------------------------------------------------------
// wget: download from a URL into a folder, as a background job (wget.php via job.php)

// which wget the NAS has: GNU Wget (all options) or BusyBox's (fewer); null when there is none
function fb_wget_info()
{
    static $c = false;
    if ($c !== false) return $c;
    $c = null;
    $t = fb_test_env('FB_WGET');
    $list = $t !== false ? array($t) : array('/usr/bin/wget', '/bin/wget', '/usr/sbin/wget', '/usr/local/bin/wget', '/opt/bin/wget', '/sbin/wget');
    foreach ($list as $p) {
        if (!@is_executable($p)) continue;
        $o = array();
        if (fb_can_exec()) @exec(escapeshellarg($p) . ' --version 2>&1', $o);
        $first = trim((string)(isset($o[0]) ? $o[0] : ''));
        $gnu = stripos(implode("\n", $o), 'GNU Wget') !== false;
        $c = array('path' => $p, 'gnu' => $gnu, 'name' => $gnu ? preg_replace('/ built on.*$/', '', $first) : 'BusyBox wget');
        break;
    }
    return $c;
}

// The NAS's own list of certificate authorities is old: some sites (Hugging Face, behind Amazon's) cannot be
// checked with it. The app brings Mozilla's list (cacert.pem, from the certifi package) for GNU Wget;
// BusyBox's wget does not check certificates at all.
function fb_wget_ca($w)
{
    $f = dirname(__DIR__) . '/cacert.pem';
    return !empty($w['gnu']) && is_file($f) ? array('--ca-certificate=' . $f) : array();
}

function fb_can_proc()
{
    if (!function_exists('proc_open')) return false;
    $off = array_map('trim', explode(',', strtolower((string)ini_get('disable_functions'))));
    return !in_array('proc_open', $off, true);
}

// $opts: 'dry' - only check (an item added to a download list); 'list' / 'listName' / 'part' - run by a download
// list: the part file has a fixed name and stays when the download stops, so it is continued later
function fb_wget_start($user, $in, &$error, $opts = array())
{
    $g = function ($k, $d = '') use ($in) { return isset($in[$k]) && is_scalar($in[$k]) ? trim((string)$in[$k]) : $d; };
    $w = fb_wget_info();
    if ($w === null) { $error = 'This NAS has no wget.'; return null; }
    if (!fb_can_exec() || !fb_can_proc()) { $error = 'This NAS\'s PHP is not allowed to start programs, so wget cannot run.'; return null; }
    $loc = null;
    $dir = fb_resolve_writable($user, $g('loc'), $g('path'), $error, $loc);
    if ($dir === null) return null;
    if (fb_root_top($loc, $dir)) { $error = FB_ROOT_TOP; return null; }
    $url = $g('url');
    if (strlen($url) > 4000 || !preg_match('#^(https?|ftp)://[^\s/?\#@]+#i', $url) || preg_match('/[\x00-\x20\x7f]/', $url)) {
        $error = 'Give a web address that starts with http://, https:// or ftp://.'; return null;
    }
    $name = $g('name');
    if ($name === '') { $error = 'Give the file a name.'; return null; }
    $final = fb_child($user, $dir, $name, $loc, $error);
    if ($final === null) return null;
    $policy = in_array($g('policy'), array('overwrite', 'rename', 'skip'), true) ? $g('policy') : 'rename';
    $cont = !empty($in['cont']);
    if (file_exists($final) || is_link($final)) {
        if (is_dir($final)) { $error = '"' . $name . '" is a folder.'; return null; }
        if ($policy === 'skip' && !$cont && !empty($opts['list'])) return array('skipped' => true);
        if ($policy === 'skip' && !$cont && empty($opts['dry'])) { $error = '"' . $name . '" is already there.'; return null; }
    }
    // a login goes into the address (both wgets understand it)
    $login = $g('login');
    if ($login !== '') {
        $url = preg_replace('#^([a-z]+://)#i', '$1' . rawurlencode($login) . ':' . rawurlencode($g('password')) . '@', $url, 1);
    }
    $args = array($w['path']);
    if (!empty($in['nocert'])) $args[] = '--no-check-certificate';
    else $args = array_merge($args, fb_wget_ca($w));
    if (!empty($in['agent'])) { $args[] = '-U'; $args[] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0'; }
    $hdr = $g('header');
    if ($hdr !== '') {
        if (strlen($hdr) > 2000 || !preg_match('/^[A-Za-z0-9-]+:\s?[^\r\n]*$/', $hdr)) { $error = 'An extra header is one line: Name: value.'; return null; }
        $args[] = '--header'; $args[] = $hdr;
    }
    $to = (int)$g('timeout', '0');
    if ($to > 0) { $args[] = '-T'; $args[] = (string)min(3600, $to); }
    if ($w['gnu']) {
        $tries = (int)$g('tries', '0');
        if ($tries > 0) { $args[] = '-t'; $args[] = (string)min(100, $tries); }
        $rate = $g('rate');
        if ($rate !== '') {
            if (!preg_match('/^\d+(\.\d+)?[kKmM]?$/', $rate)) { $error = 'Speed limit: a number, with k or m (like 500k or 2m).'; return null; }
            $args[] = '--limit-rate=' . $rate;
        }
        $args[] = '--progress=dot:mega';
    }
    else $args[] = '-S';                                 // BusyBox: the server's headers, for the length
    if ($cont) $args[] = '-c';
    $own = null;
    $owner = $g('owner');
    if ($owner !== '' && $owner !== $user) {
        if (!fb_user_is_admin($user)) { $error = 'Only administrators can choose the owner.'; return null; }
        if ($owner === ':target') { $ds = @stat($dir); if ($ds) $own = array($ds['uid'], $ds['gid']); }
        else {
            if (!in_array($owner, fb_owner_choices(), true)) { $error = 'No such user: ' . $owner; return null; }
            $ids = fb_user_ids($owner);
            $own = array($ids[0], $ids[1]);
        }
    }
    if (!empty($opts['dry'])) return array('kind' => 'url', 'label' => $name, 'size' => 0);
    $p = fb_paths();
    fb_mkdir_private($p['data']);
    fb_mkdir_private($p['jobs']);
    $id = bin2hex(random_bytes(8));
    $job = array('id' => $id, 'user' => $user, 'op' => 'wget', 'label' => (!empty($opts['listName']) ? $opts['listName'] . ': ' : 'wget ') . $name, 'url' => $url, 'args' => $args, 'gnu' => $w['gnu'],
        'dir' => $dir, 'final' => $final, 'name' => $name, 'policy' => $policy, 'cont' => $cont, 'own' => $own, 'mode' => fb_new_mode($loc, false),
        'state' => 'queued', 'started' => time(), 'files' => 1, 'filesDone' => 0, 'bytes' => 0, 'bytesDone' => 0, 'speed' => 0,
        'current' => $name, 'errors' => array(), 'items' => array());
    if (!empty($opts['part'])) { $job['part'] = $dir . '/' . $opts['part']; $job['keepPart'] = true; }
    if (!empty($opts['list'])) { $job['list'] = $opts['list']; $job['listTz'] = isset($opts['tz']) ? $opts['tz'] : ''; }
    if (!fb_write_file(fb_job_file($id), json_encode($job))) { $error = 'The download could not be started.'; return null; }
    fb_job_spawn($id);
    return array('id' => $id);
}

// ---------------------------------------------------------------------------------------------
// Local AI models: Hugging Face (a model's files) and Ollama (a model in Ollama's own layout), looked up and
// downloaded by the NAS with its wget. Only these sites are asked, never an address from the page.

function fb_ai_base($k)
{
    $d = array('hf' => 'https://huggingface.co', 'ollama' => 'https://ollama.com', 'reg' => 'https://registry.ollama.ai');
    $t = fb_test_env('FB_AI_' . strtoupper($k));
    return $t !== false ? rtrim($t, '/') : $d[$k];
}

// a short request with wget, the answer in memory (at most $max bytes); null when it failed. $resp (when given)
// gets the server's response headers as wget shows them (-S), for a "Link: <...>; rel=\"next\"" of a paged list
function fb_fetch($url, $headers, $max, &$error, &$resp = null)
{
    $wantHead = func_num_args() >= 5;
    $w = fb_wget_info();
    if ($w === null) { $error = 'This NAS has no wget.'; return null; }
    if (!fb_can_proc()) { $error = 'This NAS\'s PHP is not allowed to start programs, so wget cannot run.'; return null; }
    $args = array_merge(array($w['path'], empty($w['gnu']) ? '-q' : '-nv', '-O', '-', '-T', '25'), fb_wget_ca($w));     // errors (like 401) still told
    if (!empty($w['gnu'])) { $args[] = '-t'; $args[] = '2'; }
    if ($wantHead) $args[] = '-S';
    foreach ($headers as $h) { $args[] = '--header'; $args[] = $h; }
    $args[] = '--';
    $args[] = $url;
    $p = @proc_open($args, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    if (!is_resource($p)) { $error = 'wget could not be started.'; return null; }
    $out = '';
    $end = time() + 40;
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $errText = '';
    while (!feof($pipes[1]) && time() < $end && strlen($out) <= $max) {
        $r = array($pipes[1]); $wr = null; $ex = null;
        if (@stream_select($r, $wr, $ex, 1) > 0) $out .= (string)fread($pipes[1], 65536);
        $errText .= (string)fread($pipes[2], 8192);
    }
    $errText .= (string)fread($pipes[2], 8192);
    fclose($pipes[1]); fclose($pipes[2]);
    $st = proc_get_status($p);
    if ($st['running']) @proc_terminate($p, 9);
    $code = proc_close($p);
    if ($st['running'] === false && isset($st['exitcode']) && $st['exitcode'] >= 0) $code = $st['exitcode'];
    if ($wantHead) $resp = $errText;
    if (strlen($out) > $max) { $error = 'The answer was too long.'; return null; }
    if ($code !== 0 && $out === '') {
        $e = trim(preg_replace('/\s+/', ' ', $errText));
        $error = fb_wget_why($e, 'The site did not answer');
        return null;
    }
    return $out;
}

// what went wrong, from wget's own words: a certificate, an HTTP status (GNU: "ERROR 404" / "... 404 Not Found",
// BusyBox: "server returned error: HTTP/1.1 404") - never digits that only happen to be in an address
function fb_wget_why($text, $lead)
{
    if (preg_match('/cannot verify ([^\s\']+)\'s certificate[^:]*: ?([^.]*)/', $text, $m)) return 'The certificate of ' . $m[1] . ' could not be checked (' . trim($m[2]) . ').';
    $code = 0;
    if (preg_match_all('/(?:ERROR |response\.\.\. |returned error: HTTP\/[\d.]+ )(\d{3})\b/', $text, $m)) $code = (int)end($m[1]);
    elseif (preg_match('/Authentication Failed/i', $text)) $code = 401;
    if ($code === 401 || $code === 403) return 'The site refused it (a gated or private model needs an access token, with its terms accepted on the site).';
    if ($code === 404) return 'Not found on the site.';
    $lines = array_slice(array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', $text)), function ($l) {
        return $l !== '' && !preg_match('/^(\d+K|\s*\d+%|Saving to|Length:|Resolving|Connecting|HTTP request sent|Proxy request sent|Location:|--\d{4}-)/', $l) && strpos($l, '...') === false;
    })), -2);
    $t = $lines ? implode(' / ', $lines) : trim($text);
    return $lead . ($t !== '' ? ': ' . substr($t, 0, 240) : '.');
}

function fb_ai_name_ok($s, $ns)
{
    return is_string($s) && strlen($s) <= 200 && ($ns ? preg_match('#^[A-Za-z0-9][A-Za-z0-9._-]*/[A-Za-z0-9][A-Za-z0-9._-]*$#', $s) : preg_match('#^([a-z0-9][a-z0-9._-]*/)?[a-z0-9][a-z0-9._-]*$#', $s));
}

// Ollama's web pages: the models of a search (name, description, pulls, sizes, capabilities)
function fb_ollama_parse_search($html)
{
    $out = array();
    $parts = preg_split('#<a [^>]*href="/(library/[a-z0-9._-]+|[a-z0-9_-]+/[a-z0-9._-]+)"#i', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    for ($i = 1; $i + 1 < count($parts); $i += 2) {
        $path = $parts[$i];
        if (!preg_match('#^library/#', $path) && preg_match('#^(library|search|blog|download|models|signin|signup|public|docs|cloud|pricing|api|settings)/#', $path)) continue;
        $name = preg_replace('#^library/#', '', $path);
        $b = substr($parts[$i + 1], 0, 6000);
        if (!preg_match('/x-test-(search-response-title|model-title)|<h2/i', $b)) continue;
        if (isset($out[$name])) continue;
        $desc = preg_match('#<p[^>]*>(.*?)</p>#s', $b, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8')) : '';
        // the page's own markers when it has them; otherwise by what the texts look like
        $pulls = preg_match('#x-test-pull-count[^>]*>([^<]+)<#', $b, $m) ? trim($m[1])
            : (preg_match('#title="[\d,]+ (?:downloads|pulls)".*?<span[^>]*>\s*([\d.]+[KMB]?)\s*</span>#s', $b, $m) ? $m[1] : '');
        $sizes = preg_match_all('#x-test-size[^>]*>([^<]+)<#', $b, $m) ? array_map('trim', $m[1])
            : (preg_match_all('#>\s*((?:e)?\d+(?:\.\d+)?[mb]|\d+x\d+(?:\.\d+)?b)\s*</span>#', $b, $m) ? array_values(array_unique($m[1])) : array());
        $caps = preg_match_all('#x-test-capability[^>]*>([^<]+)<#', $b, $m) ? array_map('trim', $m[1])
            : (preg_match_all('#>\s*(vision|tools|thinking|embedding|audio|cloud)\s*</span>#', $b, $m) ? array_values(array_unique($m[1])) : array());
        $out[$name] = array('id' => $name, 'desc' => substr($desc, 0, 300), 'pulls' => $pulls, 'sizes' => $sizes, 'caps' => $caps);
        if (count($out) >= 60) break;
    }
    return array_values($out);
}

// a model's tags from its tags page: name:tag (with the size when it is shown)
function fb_ollama_parse_tags($html, $name)
{
    $out = array();
    $q = preg_quote(preg_replace('#^library/#', '', $name), '#');
    if (preg_match_all('#href="/(?:library/)?' . $q . ':([A-Za-z0-9._-]+)"#', $html, $m, PREG_OFFSET_CAPTURE)) {
        foreach ($m[1] as $hit) {
            $tag = $hit[0];
            if (isset($out[$tag])) continue;
            $near = substr($html, $hit[1], 1500);
            $size = preg_match('#\b(\d+(?:\.\d+)?\s?[KMGT]B)\b#', strip_tags($near), $s) ? $s[1] : '';
            $out[$tag] = array('tag' => $tag, 'size' => $size);
            if (count($out) >= 300) break;
        }
    }
    return array_values($out);
}

function fb_ollama_ref($name)
{
    return strpos($name, '/') === false ? 'library/' . $name : $name;
}

// Hugging Face buckets (storage without version history, huggingface.co/buckets/<owner>/<name>): what was typed in
// the search box - a bucket's address (also with /tree/<folder>, or hf://buckets/...), owner/name, or an owner
function fb_hf_bucket_ref($q)
{
    $q = preg_replace('/[?#].*$/', '', trim((string)$q));
    $rest = preg_replace('#^(?:https?://(?:www\.)?(?:huggingface\.co|hf\.co)/buckets/|hf://buckets/|buckets/)#i', '', $q, 1, $isUrl);
    $parts = explode('/', trim($rest, '/'));
    $nm = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,95}$/';
    if (!preg_match($nm, $parts[0])) return null;
    $name = isset($parts[1]) ? $parts[1] : '';
    if ($name !== '' && !preg_match($nm, $name)) return null;
    $prefix = '';
    if (isset($parts[2])) {
        if (!in_array($parts[2], array('tree', 'resolve'), true)) return null;
        $prefix = rawurldecode(implode('/', array_slice($parts, 3)));
        if ($prefix !== '' && !fb_ai_path_ok($prefix)) return null;
    }
    return array('url' => $isUrl > 0, 'owner' => $parts[0], 'name' => $name, 'prefix' => $prefix);
}

function fb_hf_bucket_entry($j, $prefix)
{
    if (!is_array($j) || !isset($j['id']) || !fb_ai_name_ok($j['id'], true)) return null;
    return array('id' => $j['id'], 'kind' => 'bucket', 'size' => isset($j['size']) ? (float)$j['size'] : 0, 'files' => isset($j['totalFiles']) ? (int)$j['totalFiles'] : 0,
        'private' => !empty($j['private']), 'prefix' => $prefix, 'downloads' => 0, 'likes' => 0, 'task' => '');
}

// the buckets the search box names: one bucket, or an owner's (by a part of their name)
function fb_hf_buckets($ref, $auth, &$error)
{
    $base = fb_ai_base('hf') . '/api/buckets/';
    if ($ref['name'] !== '') {
        $e = '';
        $t = fb_fetch($base . $ref['owner'] . '/' . $ref['name'], $auth, 1 << 20, $e);
        $b = $t !== null ? fb_hf_bucket_entry(json_decode($t, true), $ref['prefix']) : null;
        if ($b) return array($b);
    }
    $t = fb_fetch($base . $ref['owner'] . ($ref['name'] !== '' ? '?search=' . rawurlencode($ref['name']) : ''), $auth, 4 << 20, $error);
    if ($t === null) return null;
    $j = json_decode($t, true);
    if (!is_array($j)) { $error = 'Hugging Face answered with something unexpected.'; return null; }
    $out = array();
    foreach ($j as $x) { $b = fb_hf_bucket_entry($x, ''); if ($b) $out[] = $b; if (count($out) >= 100) break; }
    return $out;
}

function fb_ai_query($user, $in, &$error)
{
    $g = function ($k, $d = '') use ($in) { return isset($in[$k]) && is_scalar($in[$k]) ? trim((string)$in[$k]) : $d; };
    $what = $g('what');
    $tok = $g('token');
    $auth = $tok !== '' && preg_match('/^[A-Za-z0-9_.-]{8,200}$/', $tok) ? array('Authorization: Bearer ' . $tok) : array();
    if ($what === 'hf_search') {
        $q = substr($g('q'), 0, 300);
        $wantModels = !isset($in['models']) || !empty($in['models']);
        $buckets = array();
        $note = '';
        $ref = !empty($in['buckets']) ? fb_hf_bucket_ref($q) : null;
        if (!empty($in['buckets'])) {
            if ($q === '') $note = 'Buckets: type an owner (their buckets are listed) or a bucket\'s address.';
            elseif (!$ref) $note = 'Buckets: that is not an owner or a bucket\'s address.';
            else {
                $be = '';
                $buckets = fb_hf_buckets($ref, $auth, $be);
                if ($buckets === null) { $buckets = array(); $note = 'Buckets: ' . ($ref['name'] !== '' ? 'that bucket is not there, or it is private (give an access token).' : 'none found for ' . $ref['owner'] . '.'); }
                elseif (!$buckets) $note = 'Buckets: none found' . ($ref['name'] !== '' ? ' (a private one needs an access token).' : ' for ' . $ref['owner'] . '.');
            }
            if ($ref && $ref['url']) $wantModels = false;       // a bucket's address is not a model's name
        }
        if (!$wantModels) return array('models' => $buckets, 'note' => $note);
        $q = substr($q, 0, 100);
        $sort = in_array($g('sort'), array('downloads', 'likes', 'lastModified', 'trendingScore'), true) ? $g('sort') : 'downloads';
        $url = fb_ai_base('hf') . '/api/models?limit=50&direction=-1&sort=' . $sort . ($q !== '' ? '&search=' . rawurlencode($q) : '');
        $f = $g('filter');
        if (in_array($f, array('gguf', 'safetensors', 'mlx', 'onnx', 'transformers'), true)) $url .= '&filter=' . $f;
        $t = fb_fetch($url, $auth, 4 << 20, $error);
        if ($t === null) { if ($buckets) return array('models' => $buckets, 'note' => $note); return null; }
        $j = json_decode($t, true);
        if (!is_array($j)) { $error = 'Hugging Face answered with something unexpected.'; return null; }
        $out = $buckets;
        foreach ($j as $m) {
            if (!isset($m['id']) || !fb_ai_name_ok($m['id'], true)) continue;
            $out[] = array('id' => $m['id'], 'downloads' => isset($m['downloads']) ? (int)$m['downloads'] : 0, 'likes' => isset($m['likes']) ? (int)$m['likes'] : 0,
                'task' => isset($m['pipeline_tag']) ? (string)$m['pipeline_tag'] : '');
        }
        return array('models' => $out, 'note' => $note);
    }
    if ($what === 'hf_bucket_files') {
        // a bucket's files (or those under one of its folders), 1000 a page, at most 20 pages
        $id = $g('id');
        $prefix = trim($g('prefix'), '/');
        if (!fb_ai_name_ok($id, true)) { $error = 'Not a bucket\'s name (owner/name).'; return null; }
        if ($prefix !== '' && !fb_ai_path_ok($prefix)) { $error = 'Not a folder of the bucket.'; return null; }
        $first = fb_ai_base('hf') . '/api/buckets/' . $id . '/tree' . ($prefix !== '' ? '/' . rawurlencode($prefix) : '') . '?recursive=true';
        $url = $first;
        $files = array();
        $more = false;
        for ($page = 0; $url !== ''; $page++) {
            if ($page >= 20) { $more = true; break; }
            $head = '';
            $t = fb_fetch($url, $auth, 16 << 20, $error, $head);
            if ($t === null) {
                if (preg_match('/refused it/', $error)) $error = 'The bucket is not there, or it is private (give an access token).';
                return null;
            }
            $j = json_decode($t, true);
            if (!is_array($j)) { $error = 'Hugging Face answered with something unexpected.'; return null; }
            foreach ($j as $f) {
                if (!isset($f['type'], $f['path']) || $f['type'] !== 'file') continue;
                if (isset($f['mode']) && ((int)$f['mode'] & 0170000) === 0120000) continue;      // a link, not a file
                $rel = (string)$f['path'];
                if ($prefix !== '') {
                    if (strpos($rel, $prefix . '/') !== 0) continue;
                    $rel = substr($rel, strlen($prefix) + 1);
                }
                if (!fb_ai_path_ok($rel)) continue;
                $files[] = array('path' => $rel, 'size' => isset($f['size']) ? (float)$f['size'] : 0);
            }
            $url = '';
            if (preg_match_all('/^\s*link:\s*<([^>]+)>\s*;\s*rel="?next"?/mi', $head, $m)) {
                $next = html_entity_decode(end($m[1]));
                if (strpos($next, fb_ai_base('hf') . '/api/buckets/' . $id . '/tree') === 0) $url = $next;     // only Hugging Face, only this bucket
            }
        }
        return array('files' => $files, 'more' => $more, 'gated' => false, 'sha' => '');
    }
    if ($what === 'hf_files') {
        $id = $g('id');
        if (!fb_ai_name_ok($id, true)) { $error = 'Not a Hugging Face model name (owner/model).'; return null; }
        $t = fb_fetch(fb_ai_base('hf') . '/api/models/' . $id . '?blobs=true', $auth, 8 << 20, $error);
        if ($t === null) return null;
        $j = json_decode($t, true);
        if (!is_array($j) || !isset($j['siblings']) || !is_array($j['siblings'])) { $error = 'Hugging Face answered with something unexpected.'; return null; }
        $files = array();
        foreach ($j['siblings'] as $s) {
            if (!isset($s['rfilename']) || !fb_ai_path_ok($s['rfilename'])) continue;
            $files[] = array('path' => $s['rfilename'], 'size' => isset($s['size']) ? (float)$s['size'] : (isset($s['lfs']['size']) ? (float)$s['lfs']['size'] : 0));
        }
        return array('files' => $files, 'gated' => !empty($j['gated']), 'sha' => isset($j['sha']) && preg_match('/^[0-9a-f]{40}$/', $j['sha']) ? $j['sha'] : '');
    }
    if ($what === 'ollama_search') {
        $q = substr($g('q'), 0, 100);
        $url = fb_ai_base('ollama') . '/search?q=' . rawurlencode($q);
        if (in_array($g('cap'), array('tools', 'vision', 'embedding', 'thinking'), true)) $url .= '&c=' . $g('cap');
        if ($g('sort') === 'newest') $url .= '&o=newest';
        $t = fb_fetch($url, array(), 4 << 20, $error);
        if ($t === null) return null;
        return array('models' => fb_ollama_parse_search($t));
    }
    if ($what === 'ollama_tags') {
        $name = strtolower($g('id'));
        if (!fb_ai_name_ok($name, false)) { $error = 'Not an Ollama model name.'; return null; }
        $t = fb_fetch(fb_ai_base('ollama') . '/' . fb_ollama_ref($name) . '/tags', array(), 4 << 20, $error);
        if ($t === null) return null;
        return array('tags' => fb_ollama_parse_tags($t, $name));
    }
    if ($what === 'ollama_manifest') {
        $name = strtolower($g('id'));
        $tag = $g('tag', 'latest');
        if (!fb_ai_name_ok($name, false) || !preg_match('/^[A-Za-z0-9._-]{1,128}$/', $tag)) { $error = 'Not an Ollama model name and tag.'; return null; }
        $m = fb_ollama_manifest($name, $tag, $error);
        if ($m === null) return null;
        $size = 0;
        foreach ($m['blobs'] as $b) $size += $b['size'];
        return array('parts' => count($m['blobs']), 'size' => $size);
    }
    $error = 'Unknown question.';
    return null;
}

// a file path inside a model: plain names, no "..", no leading "/"
function fb_ai_path_ok($p)
{
    if (!is_string($p) || $p === '' || strlen($p) > 1000 || $p[0] === '/' || preg_match('/[\x00-\x1f\\\\]/', $p)) return false;
    foreach (explode('/', $p) as $seg) if (!fb_valid_name($seg)) return false;
    return true;
}

// an Ollama model's manifest from the registry: the text (saved as it is) and its parts (config and layers)
function fb_ollama_manifest($name, $tag, &$error)
{
    $t = fb_fetch(fb_ai_base('reg') . '/v2/' . fb_ollama_ref($name) . '/manifests/' . $tag,
        array('Accept: application/vnd.docker.distribution.manifest.v2+json'), 1 << 20, $error);
    if ($t === null) return null;
    $j = json_decode($t, true);
    if (!is_array($j) || !isset($j['layers']) || !is_array($j['layers'])) { $error = 'Ollama\'s registry answered with something unexpected.'; return null; }
    $blobs = array();
    foreach (array_merge(isset($j['config']) ? array($j['config']) : array(), $j['layers']) as $l) {
        if (!isset($l['digest']) || !preg_match('/^sha256:([0-9a-f]{64})$/', $l['digest'], $m)) { $error = 'A part of the model has no valid digest.'; return null; }
        $blobs[$m[1]] = array('digest' => $l['digest'], 'hex' => $m[1], 'size' => isset($l['size']) ? (float)$l['size'] : 0);
    }
    return array('text' => $t, 'blobs' => array_values($blobs));
}

// the owner a download gets: '' (the user), ':target' (as the folder), or a NAS user (administrators only)
function fb_owner_param($user, $owner, $dir, &$error)
{
    if ($owner === '' || $owner === $user) return null;
    if (!fb_user_is_admin($user)) { $error = 'Only administrators can choose the owner.'; return false; }
    if ($owner === ':target') { $ds = @stat($dir); return $ds ? array($ds['uid'], $ds['gid']) : null; }
    if (!in_array($owner, fb_owner_choices(), true)) { $error = 'No such user: ' . $owner; return false; }
    $ids = fb_user_ids($owner);
    return array($ids[0], $ids[1]);
}

// $opts as for fb_wget_start ('dry': only check; 'listName': run by a download list)
function fb_ai_start($user, $in, &$error, $opts = array())
{
    $g = function ($k, $d = '') use ($in) { return isset($in[$k]) && is_scalar($in[$k]) ? trim((string)$in[$k]) : $d; };
    $w = fb_wget_info();
    if ($w === null) { $error = 'This NAS has no wget.'; return null; }
    if (!fb_can_exec() || !fb_can_proc()) { $error = 'This NAS\'s PHP is not allowed to start programs, so wget cannot run.'; return null; }
    $loc = null;
    $dir = fb_resolve_writable($user, $g('loc'), $g('path'), $error, $loc);
    if ($dir === null) return null;
    if (fb_root_top($loc, $dir)) { $error = FB_ROOT_TOP; return null; }
    $own = fb_owner_param($user, $g('owner'), $dir, $error);
    if ($own === false) return null;
    $admin = fb_user_is_admin($user);
    $tok = $g('token');
    if ($tok !== '' && !preg_match('/^[A-Za-z0-9_.-]{8,200}$/', $tok)) { $error = 'That is not a Hugging Face access token.'; return null; }
    $items = array();
    $svc = $g('service');
    if ($svc === 'hf') {
        $id = $g('id');
        if (!fb_ai_name_ok($id, true)) { $error = 'Not a Hugging Face model name (owner/model).'; return null; }
        $rev = preg_match('/^[0-9a-f]{40}$/', $g('rev')) ? $g('rev') : 'main';
        $bucket = !empty($in['bucket']);
        $prefix = trim($g('prefix'), '/');
        if ($bucket && $prefix !== '' && !fb_ai_path_ok($prefix)) { $error = 'Not a folder of the bucket.'; return null; }
        $files = isset($in['files']) && is_array($in['files']) ? $in['files'] : array();
        if (!$files) { $error = 'Tick the files to download.'; return null; }
        if (count($files) > 2000) { $error = 'Too many files.'; return null; }
        $base = !empty($in['sub']) ? substr($id, strpos($id, '/') + 1) . '/' : '';
        foreach ($files as $f) {
            $p = isset($f['path']) ? (string)$f['path'] : '';
            if (!fb_ai_path_ok($p)) { $error = 'Not a valid file name: ' . $p; return null; }
            $rel = $base . $p;
            if (!$admin) foreach (explode('/', $rel) as $seg) if (fb_is_vetoed($seg)) { $error = 'This name is not allowed here: ' . $seg; return null; }
            $enc = implode('/', array_map('rawurlencode', explode('/', ($bucket && $prefix !== '' ? $prefix . '/' : '') . $p)));
            $items[] = array('url' => fb_ai_base('hf') . ($bucket ? '/buckets/' . $id . '/resolve/' : '/' . $id . '/resolve/' . $rev . '/') . $enc,
                'rel' => $rel, 'size' => isset($f['size']) ? max(0, (float)$f['size']) : 0);
        }
        $label = 'Hugging Face ' . ($bucket ? 'bucket ' : '') . $id;
    } elseif ($svc === 'ollama') {
        $name = strtolower($g('id'));
        $tag = $g('tag', 'latest');
        if (!fb_ai_name_ok($name, false) || !preg_match('/^[A-Za-z0-9._-]{1,128}$/', $tag)) { $error = 'Not an Ollama model name and tag.'; return null; }
        $label = 'Ollama ' . $name . ':' . $tag;
    } else { $error = 'Choose Hugging Face or Ollama.'; return null; }
    if (!empty($opts['dry'])) {
        $size = 0;
        foreach ($items as $it) $size += $it['size'];
        if ($svc === 'ollama') $size = max(0, (float)$g('size', '0'));        // the page asked Ollama for it
        return array('kind' => $svc, 'label' => $label, 'size' => $size);
    }
    if (!empty($opts['listName'])) $label = $opts['listName'] . ': ' . $label;
    $p = fb_paths();
    fb_mkdir_private($p['data']);
    fb_mkdir_private($p['jobs']);
    $id = bin2hex(random_bytes(8));
    $job = array('id' => $id, 'user' => $user, 'op' => 'ai', 'service' => $svc, 'label' => $label, 'dir' => $dir, 'root' => $loc['path'],
        'model' => $svc === 'hf' ? $g('id') : strtolower($g('id')), 'tag' => $svc === 'ollama' ? $g('tag', 'latest') : '',
        'hdrs' => $tok !== '' ? array('Authorization: Bearer ' . $tok) : array(), 'gnu' => $w['gnu'], 'wget' => $w['path'], 'ca' => fb_wget_ca($w),
        'own' => $own, 'mode' => fb_new_mode($loc, false), 'dmode' => fb_new_mode($loc, true), 'admin' => $admin,
        'state' => 'queued', 'started' => time(), 'files' => count($items), 'filesDone' => 0, 'bytes' => 0, 'bytesDone' => 0, 'speed' => 0,
        'current' => '', 'errors' => array(), 'items' => array(), 'dl' => $items);
    foreach ($items as $it) $job['bytes'] += $it['size'];
    if (!empty($opts['list'])) { $job['list'] = $opts['list']; $job['listTz'] = isset($opts['tz']) ? $opts['tz'] : ''; }
    if (!fb_write_file(fb_job_file($id), json_encode($job))) { $error = 'The download could not be started.'; return null; }
    fb_job_spawn($id);
    return array('id' => $id);
}

// ---------------------------------------------------------------------------------------------
// Search (Alt+F7): a background job (search.php via job.php); results in jobs/<id>.found, one JSON line each

function fb_search_text_re($q)
{
    return '/' . str_replace('/', '\\/', $q['text']) . '/' . ($q['cs'] ? '' : 'i') . 's';
}

function fb_search_start($user, $in, &$error)
{
    $loc = null;
    $dir = fb_resolve($user, isset($in['loc']) ? (string)$in['loc'] : '', isset($in['path']) ? (string)$in['path'] : '', $error, $loc);
    if ($dir === null) return null;
    if (!is_dir($dir)) { $error = 'Not a folder.'; return null; }
    if (!fb_can_exec()) { $error = 'This NAS\'s PHP is not allowed to start programs (exec), so the search cannot run.'; return null; }
    $g = function ($k, $d = '') use ($in) { return isset($in[$k]) && is_scalar($in[$k]) ? (string)$in[$k] : $d; };
    $b = function ($k) use ($in) { return !empty($in[$k]); };
    $q = array(
        'depth' => max(-1, min(64, (int)$g('depth', '-1'))), 'mask' => substr($g('mask', '*'), 0, 1000), 'part' => $b('part'), 're' => $b('re'),
        'xdirs' => substr($g('xdirs'), 0, 1000), 'xfiles' => substr($g('xfiles'), 0, 1000), 'links' => $b('links'),
        'text' => substr($g('text'), 0, 1000), 'notc' => $b('notc'), 'cs' => $b('cs'), 'tre' => $b('tre'), 'hex' => $b('hex'),
        'type' => in_array($g('type'), array('both', 'files', 'dirs'), true) ? $g('type') : 'both',
        'from' => max(0, (int)$g('from', '0')), 'to' => max(0, (int)$g('to', '0')), 'newer' => max(0, (int)$g('newer', '0')),
        'smin' => (float)$g('smin', '-1'), 'smax' => (float)$g('smax', '-1'),
        'rights' => substr($g('rights'), 0, 10), 'owner' => substr($g('owner'), 0, 64),
    );
    if ($q['re'] && @preg_match('/' . str_replace('/', '\\/', $q['mask']) . '/i', '') === false) { $error = 'The file mask is not a valid regular expression. "Regular expression" is ticked for the mask, so * and ? are not wildcards there: .*\\.conf$ (or \\.conf$) finds names ending in .conf - or untick it to use *.conf.'; return null; }
    if ($q['text'] !== '' && $q['hex']) {
        $h = preg_replace('/[\s:,-]/', '', $q['text']);
        if ($h === '' || !preg_match('/^([0-9a-fA-F]{2})+$/', $h)) { $error = 'Hexadecimal text is pairs of digits 0-9 and a-f, like 4D 5A 90 00.'; return null; }
    } elseif ($q['text'] !== '' && $q['tre'] && @preg_match(fb_search_text_re($q), '') === false) { $error = 'The text is not a valid regular expression.'; return null; }
    $p = fb_paths();
    fb_mkdir_private($p['data']);
    fb_mkdir_private($p['jobs']);
    foreach (glob($p['jobs'] . '/*.found') ?: array() as $f) if (time() - (int)@filemtime($f) > 86400) @unlink($f);
    $id = bin2hex(random_bytes(8));
    $job = array('id' => $id, 'user' => $user, 'op' => 'search', 'loc' => $loc['label'], 'root' => $loc['path'], 'start' => $dir, 'admin' => fb_user_is_admin($user),
        'q' => $q, 'state' => 'queued', 'started' => time(), 'dirs' => 0, 'files' => 0, 'found' => 0, 'current' => '', 'errors' => array(), 'limit' => false,
        'label' => 'Search', 'items' => array());
    if (!fb_write_file(fb_job_file($id), json_encode($job))) { $error = 'The search could not be started.'; return null; }
    fb_job_spawn($id);
    return array('id' => $id);
}

function fb_search_status($user, $id, $from, &$error)
{
    if (!is_string($id) || !preg_match('/^[a-f0-9]{16}$/', $id)) { $error = 'No such search.'; return null; }
    $j = fb_read_json(fb_job_file($id));
    if (!$j || $j['user'] !== $user || $j['op'] !== 'search') { $error = 'No such search.'; return null; }
    if ($j['state'] === 'running' && time() - (int)@filemtime(fb_job_file($id)) > 120) $j['state'] = 'stalled';
    $res = array();
    $lines = @file(fb_paths()['jobs'] . '/' . $id . '.found', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $n = $lines ? count($lines) : 0;
    for ($i = max(0, (int)$from); $i < $n && count($res) < 5000; $i++) { $r = json_decode($lines[$i], true); if (is_array($r)) $res[] = $r; }
    return array('state' => $j['state'], 'dirs' => $j['dirs'], 'files' => $j['files'], 'found' => $j['found'], 'current' => $j['current'],
        'limit' => !empty($j['limit']), 'errors' => $j['errors'], 'results' => $res, 'next' => $i);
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

require_once __DIR__ . '/dllists.php';
