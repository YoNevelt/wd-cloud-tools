<?php
// My Cloud Upgrade (package "mycloudupgrade") - functions shared by the settings page (index.php)
// and its API (api.php). Compatible with PHP 7.0+ (OS 5 firmware ships PHP 7.4).

define('MCU_VERSION', '4.01');
define('MCU_NAME', 'My Cloud Upgrade');
define('MCU_OLD_NAME', 'bootrestore');    // package name up to version 3.x
define('MCU_DEFAULT_SOURCE', 'custom/persist/sbin');
define('MCU_DEFAULT_TARGET', '/usr/local/bin');
define('MCU_ADMIN_GROUP', 'administrators');
define('MCU_MAX_TEXT', 65536);             // largest authorized_keys / profile accepted from the page

function mcu_targets()
{
    return array('/usr/local/bin', '/usr/local/sbin', '/usr/sbin', '/sbin');
}

// lines of a file without line endings; empty when the file is missing
function mcu_lines($file)
{
    $l = @file($file, FILE_IGNORE_NEW_LINES);
    return $l === false ? array() : $l;
}

// Test hooks: only honoured on the command line (the test scripts), never in the web server.
function mcu_test_env($name)
{
    if (PHP_SAPI !== 'cli') {
        return false;
    }
    $v = getenv($name);
    return ($v === false || $v === '') ? false : $v;
}

// /mnt/HD/HD_a2/Nas_Prog - the folder that holds the app (mycloudupgrade/web/lib.php -> 2 levels up)
function mcu_nas_prog()
{
    $t = mcu_test_env('MCU_NAS_PROG');
    return $t !== false ? rtrim($t, '/') : dirname(dirname(__DIR__));
}

function mcu_root()
{
    $t = mcu_test_env('MCU_ROOT');
    return $t !== false ? rtrim($t, '/') : '';
}

function mcu_paths()
{
    $np = mcu_nas_prog();
    $c = $np . '/custom';
    $sshd = mcu_test_env('MCU_SSHD');
    $proc = mcu_test_env('MCU_PROC');
    // up to version 3.x the app was called "bootrestore": take over its settings file and log (once)
    foreach (array('conf', 'log') as $ext) {
        if (!file_exists("$c/mycloudupgrade.$ext") && is_file("$c/" . MCU_OLD_NAME . ".$ext")) {
            @rename("$c/" . MCU_OLD_NAME . ".$ext", "$c/mycloudupgrade.$ext");
        }
    }
    return array(
        'nas_prog' => $np,
        'app'      => $np . '/mycloudupgrade',
        'old_app'  => $np . '/' . MCU_OLD_NAME,
        'custom'   => $c,
        'settings' => $c . '/persist/settings',
        'persistd' => $c . '/persist.d',
        'conf'     => $c . '/mycloudupgrade.conf',
        'log'      => $c . '/mycloudupgrade.log',
        'home'     => mcu_root() . '/home/root',
        'sshd'     => $sshd !== false ? $sshd : '/usr/sbin/sshd',
        'proc'     => $proc !== false ? $proc : '/proc',
    );
}

function mcu_write_file($path, $text, $mode)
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

function mcu_can_exec()
{
    if (!function_exists('exec')) return false;
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    return !in_array('exec', $disabled, true);
}

// runs a command (arguments already escaped); returns the exit code, standard output and error
// output separately
function mcu_exec_split($cmd, &$stdout, &$stderr)
{
    $stdout = array();
    $stderr = '';
    if (!mcu_can_exec() || !function_exists('proc_open')) {
        $stderr = 'this PHP cannot run commands';
        return 127;
    }
    $p = proc_open($cmd, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    if (!is_resource($p)) {
        $stderr = 'could not start: ' . $cmd;
        return 127;
    }
    $o = stream_get_contents($pipes[1]);
    $stderr = trim(stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    $rc = proc_close($p);
    $stdout = $o === '' ? array() : explode("\n", rtrim($o, "\n"));
    return $rc;
}

// runs a command (arguments already escaped); returns the exit code, output lines in $out
function mcu_exec($cmd, &$out)
{
    $out = array();
    $rc = 1;
    if (!mcu_can_exec()) {
        $out = array('this PHP cannot run commands');
        return 127;
    }
    exec($cmd . ' 2>&1', $out, $rc);
    return $rc;
}

// ---------------------------------------------------------------------------------------------
// Access control

// Empty string when the logged-in dashboard user is an administrator, otherwise the reason.
// The dashboard keeps its login in a server-side PHP session; only its id is in the browser.
function mcu_check_admin(&$user)
{
    $user = '';
    $t = mcu_test_env('MCU_TEST_USER');
    if ($t !== false) {
        $user = $t;
    } else {
        $name = session_name();
        if (!isset($_COOKIE[$name]) || !preg_match('/^[A-Za-z0-9,-]{1,128}$/', $_COOKIE[$name])) {
            return 'Please log in to the NAS dashboard first, then open this page again.';
        }
        session_start(array('read_and_close' => true));
        mcu_dashboard_touch();          // working here keeps the dashboard login alive
        if (isset($_SESSION['username']) && is_string($_SESSION['username'])) {
            $user = $_SESSION['username'];
        }
        if ($user === '') {
            return 'Your dashboard login has expired. Please log in again, then reload this page.';
        }
    }
    if (!mcu_user_is_admin($user)) {
        return 'You are logged in as "' . $user . '", who is not in the "' . MCU_ADMIN_GROUP
            . '" group. Only administrators can use ' . MCU_NAME . '.';
    }
    return '';
}

function mcu_user_is_admin($user, $passwd = '/etc/passwd', $group = '/etc/group')
{
    $tp = mcu_test_env('MCU_PASSWD');
    $tg = mcu_test_env('MCU_GROUP');
    if ($tp !== false) $passwd = $tp;
    if ($tg !== false) $group = $tg;
    if (!preg_match('/^[A-Za-z0-9._-]{1,64}$/', $user)) {
        return false;
    }
    $admin_gid = null;
    foreach (mcu_lines($group) as $line) {
        $f = explode(':', $line);
        if (count($f) >= 4 && $f[0] === MCU_ADMIN_GROUP) {
            $admin_gid = $f[2];
            if (in_array($user, explode(',', $f[3]), true)) {
                return true;
            }
        }
    }
    foreach (mcu_lines($passwd) as $line) {
        $f = explode(':', $line);
        if (count($f) >= 4 && $f[0] === $user) {
            return $f[2] === '0' || ($admin_gid !== null && $f[3] === $admin_gid);
        }
    }
    return false;
}

// Blocks requests sent from other web sites while you are logged in (cross-site request forgery).
function mcu_same_origin()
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
// Settings file (custom/mycloudupgrade.conf)

function mcu_valid_source($rel)
{
    if (!is_string($rel) || !preg_match('#^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$#', $rel)) {
        return false;
    }
    foreach (explode('/', $rel) as $part) {
        if ($part === '.' || $part === '..') return false;
    }
    return true;
}

function mcu_valid_target($t)
{
    return in_array($t, mcu_targets(), true);
}

function mcu_ssh_modes()
{
    return array('key', 'key+password');
}

function mcu_conf_defaults()
{
    return array(
        'restore_ssh_keys' => true,
        'restore_profile'  => true,
        'link_commands'    => true,
        'commands_source'  => MCU_DEFAULT_SOURCE,
        'commands_target'  => MCU_DEFAULT_TARGET,
        'ssh_login'        => '',          // '' = leave sshd_config alone
    );
}

function mcu_conf_read()
{
    $p = mcu_paths();
    $conf = mcu_conf_defaults();
    foreach (mcu_lines($p['conf']) as $line) {
        if (!preg_match('/^\s*([a-z_]+)\s*=\s*(.*?)\s*$/', $line, $m) || !array_key_exists($m[1], $conf)) {
            continue;
        }
        if (is_bool($conf[$m[1]])) {
            $conf[$m[1]] = in_array(strtolower($m[2]), array('yes', 'on', '1', 'true'), true);
        } elseif ($m[1] === 'commands_source' && mcu_valid_source($m[2])) {
            $conf[$m[1]] = $m[2];
        } elseif ($m[1] === 'commands_target' && mcu_valid_target($m[2])) {
            $conf[$m[1]] = $m[2];
        } elseif ($m[1] === 'ssh_login' && in_array($m[2], mcu_ssh_modes(), true)) {
            $conf[$m[1]] = $m[2];
        }
    }
    return $conf;
}

// Changes the settings given in $in (others stay as they are) and writes the file.
function mcu_conf_write($in, &$error)
{
    $conf = mcu_conf_read();
    foreach (array('restore_ssh_keys', 'restore_profile', 'link_commands') as $k) {
        if (array_key_exists($k, $in)) $conf[$k] = !empty($in[$k]);
    }
    if (array_key_exists('commands_source', $in)) {
        $src = trim((string)$in['commands_source'], " /");
        if (!mcu_valid_source($src)) {
            $error = 'The source path may only contain letters, digits, ".", "_", "-" and "/" (no ".." parts).';
            return false;
        }
        $conf['commands_source'] = $src;
    }
    if (array_key_exists('commands_target', $in)) {
        if (!mcu_valid_target((string)$in['commands_target'])) {
            $error = 'Unknown target folder.';
            return false;
        }
        $conf['commands_target'] = (string)$in['commands_target'];
    }
    if (array_key_exists('ssh_login', $in)) {
        if ($in['ssh_login'] !== '' && !in_array($in['ssh_login'], mcu_ssh_modes(), true)) {
            $error = 'Unknown SSH login mode.';
            return false;
        }
        $conf['ssh_login'] = (string)$in['ssh_login'];
    }

    $yn = function ($b) { return $b ? 'yes' : 'no'; };
    $text = "# " . MCU_NAME . " settings - written by the settings page, can also be edited by hand.\n"
        . "# commands_source is relative to /mnt/HD/HD_a2/Nas_Prog/\n"
        . "# commands_target is one of: " . implode(' ', mcu_targets()) . "\n"
        . "# ssh_login: key | key+password | empty (sshd_config is not changed)\n"
        . 'restore_ssh_keys=' . $yn($conf['restore_ssh_keys']) . "\n"
        . 'restore_profile=' . $yn($conf['restore_profile']) . "\n"
        . 'link_commands=' . $yn($conf['link_commands']) . "\n"
        . 'commands_source=' . $conf['commands_source'] . "\n"
        . 'commands_target=' . $conf['commands_target'] . "\n"
        . 'ssh_login=' . $conf['ssh_login'] . "\n";
    $p = mcu_paths();
    if (!mcu_write_file($p['conf'], $text, 0644)) {
        $error = 'Could not write ' . $p['conf'];
        return false;
    }
    return $conf;
}

// ---------------------------------------------------------------------------------------------
// SSH keys

// Checks authorized_keys text. Returns the cleaned text (LF line ends, final newline) or false.
function mcu_check_keys($text, &$count, &$error)
{
    $count = 0;
    $text = str_replace(array("\r\n", "\r"), "\n", (string)$text);
    if (strlen($text) > MCU_MAX_TEXT) {
        $error = 'The key file is too large.';
        return false;
    }
    if (preg_match('/PRIVATE KEY/', $text)) {
        $error = 'This looks like a PRIVATE key. Only public keys (usually the .pub file) belong on the NAS - '
            . 'keep the private key on your own computer.';
        return false;
    }
    $types = '(?:ssh-(?:rsa|ed25519|dss)|ecdsa-sha2-nistp(?:256|384|521)|sk-ssh-ed25519@openssh\.com|sk-ecdsa-sha2-nistp256@openssh\.com)';
    $n = 0;
    foreach (explode("\n", $text) as $line) {
        $n++;
        $l = trim($line);
        if ($l === '' || $l[0] === '#') continue;
        // optional options in front (e.g. from="..."), then the key type and the base64 key
        if (!preg_match('/^(?:\S.*\s)?' . $types . '\s+[A-Za-z0-9+\/]{20,}={0,3}(?:\s.*)?$/', $l)) {
            $error = 'Line ' . $n . ' is not a public SSH key: ' . (strlen($l) > 40 ? substr($l, 0, 40) . '...' : $l);
            return false;
        }
        $count++;
    }
    $text = rtrim($text, "\n");
    return $text === '' ? '' : $text . "\n";
}

function mcu_count_keys($file)
{
    $count = 0;
    $err = '';
    if (!is_file($file) || mcu_check_keys(@file_get_contents($file), $count, $err) === false) return 0;
    return $count;
}

// Copies the saved keys to the live authorized_keys (folder 700, file 600).
function mcu_apply_keys(&$error)
{
    $p = mcu_paths();
    $saved = $p['settings'] . '/authorized_keys';
    if (!is_file($saved)) return true;
    $dir = $p['home'] . '/.ssh';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
        $error = 'Could not create ' . $dir;
        return false;
    }
    @chmod($dir, 0700);
    if (!mcu_write_file($dir . '/authorized_keys', file_get_contents($saved), 0600)) {
        $error = 'Could not write ' . $dir . '/authorized_keys';
        return false;
    }
    return true;
}

function mcu_save_keys_text($text, &$count, &$error)
{
    $clean = mcu_check_keys($text, $count, $error);
    if ($clean === false) return false;
    $p = mcu_paths();
    $conf = mcu_conf_read();
    if ($count === 0 && $conf['ssh_login'] === 'key') {
        $error = 'SSH login is set to "key only" - saving no keys would lock you out. '
            . 'Switch to "key + password" first.';
        return false;
    }
    if (!mcu_write_file($p['settings'] . '/authorized_keys', $clean, 0600)) {
        $error = 'Could not save the keys.';
        return false;
    }
    if ($conf['restore_ssh_keys']) {
        return mcu_apply_keys($error);
    }
    return true;
}

// ---------------------------------------------------------------------------------------------
// Profile

function mcu_save_profile_text($text, &$error)
{
    $text = str_replace(array("\r\n", "\r"), "\n", (string)$text);
    if (strlen($text) > MCU_MAX_TEXT) {
        $error = 'The profile is too large.';
        return false;
    }
    if ($text !== '' && substr($text, -1) !== "\n") $text .= "\n";
    $p = mcu_paths();
    $saved = $p['settings'] . '/profile';
    if (!mcu_write_file($saved, $text, 0644)) {
        $error = 'Could not save the profile.';
        return false;
    }
    $conf = mcu_conf_read();
    if ($conf['restore_profile']) {
        $live = $p['home'] . '/.profile';
        if (is_dir($live) && !is_link($live)) {
            $error = $live . ' is a folder.';
            return false;
        }
        if (!(is_link($live) && readlink($live) === $saved)) {
            @mkdir($p['home'], 0755, true);
            @unlink($live);
            if (!@symlink($saved, $live)) {
                $error = 'Saved, but could not link ' . $live;
                return false;
            }
        }
    }
    return true;
}

// Text for an editor: the saved copy, otherwise the file in use, otherwise empty.
function mcu_editor_text($saved, $live)
{
    if (is_file($saved)) return array('text' => (string)@file_get_contents($saved), 'from' => 'saved');
    if (is_file($live)) return array('text' => (string)@file_get_contents($live), 'from' => 'live');
    return array('text' => '', 'from' => 'none');
}

// ---------------------------------------------------------------------------------------------
// SSH login mode (sshd_config)

// Finds the listening sshd: its pid and config file. sshd shows "... [listener] ..." as its
// command line; older versions show "/usr/sbin/sshd -f <config>".
function mcu_sshd_find()
{
    $p = mcu_paths();
    $found = @glob($p['proc'] . '/[0-9]*/cmdline');
    foreach ($found ? $found : array() as $f) {
        $cmd = trim(str_replace("\0", ' ', (string)@file_get_contents($f)));
        if ($cmd === '' || strpos($cmd, 'sshd') === false || strpos($cmd, '@') !== false) continue;
        if (strpos($cmd, '[listener]') === false && !preg_match('#^(sshd: )?\S*/sshd(\s|$)#', $cmd)) continue;
        $conf = '/etc/ssh/sshd_config';
        if (preg_match('/\s-f\s+(\S+)/', $cmd, $m)) $conf = $m[1];
        return array('pid' => (int)basename(dirname($f)), 'config' => mcu_root() . $conf);
    }
    return null;
}

// first active (not commented, outside Match blocks) value of an sshd option, '' if not set
function mcu_sshd_option($lines, $name)
{
    foreach ($lines as $l) {
        if (preg_match('/^\s*Match\s/i', $l)) break;
        if (preg_match('/^\s*' . $name . '\s+(\S+)/i', $l, $m)) return strtolower($m[1]);
    }
    return '';
}

// Sets options before any Match block, removing other active settings of the same options.
// sshd uses the first value it finds, so the new lines go to the top.
function mcu_sshd_set($lines, $opts)
{
    $out = array();
    $in_match = false;
    foreach ($lines as $l) {
        if (preg_match('/^\s*Match\s/i', $l)) $in_match = true;
        $drop = false;
        if (!$in_match) {
            foreach ($opts as $name => $v) {
                if (preg_match('/^\s*' . $name . '\s/i', $l)) $drop = true;
            }
        }
        if (!$drop) $out[] = $l;
    }
    $head = array('# set by ' . MCU_NAME . ' - change it on its settings page');
    foreach ($opts as $name => $v) $head[] = $name . ' ' . $v;
    return array_merge($head, $out);
}

function mcu_ssh_status()
{
    $d = mcu_sshd_find();
    if ($d === null) {
        return array('running' => false, 'password' => '', 'pubkey' => '', 'config' => '');
    }
    $lines = mcu_lines($d['config']);
    $pw = mcu_sshd_option($lines, 'PasswordAuthentication');
    $pk = mcu_sshd_option($lines, 'PubkeyAuthentication');
    return array(
        'running' => true,
        'config' => $d['config'],
        'password' => $pw === '' ? 'yes' : $pw,      // OpenSSH default when not set
        'pubkey' => $pk === '' ? 'yes' : $pk,
    );
}

// Applies the login mode to the running sshd: checks the new config with "sshd -t" first, then
// tells sshd to reload it (HUP). Open SSH sessions are not affected.
function mcu_ssh_apply($mode, &$error)
{
    if (!in_array($mode, mcu_ssh_modes(), true)) {
        $error = 'Unknown SSH login mode.';
        return false;
    }
    $p = mcu_paths();
    $d = mcu_sshd_find();
    if ($d === null) {
        $error = 'SSH is not running. Enable it in the dashboard under Settings > Network first.';
        return false;
    }
    if ($mode === 'key') {
        $saved = mcu_count_keys($p['settings'] . '/authorized_keys');
        $live = mcu_count_keys($p['home'] . '/.ssh/authorized_keys');
        if ($saved === 0 || $live === 0) {
            $error = '"Key only" needs at least one stored public key that is also in use - otherwise nobody '
                . 'could log in. Store your key above first.';
            return false;
        }
    }
    $lines = mcu_lines($d['config']);
    if (!$lines) {
        $error = 'Could not read ' . $d['config'];
        return false;
    }
    $new = mcu_sshd_set($lines, array(
        'PubkeyAuthentication' => 'yes',
        'PasswordAuthentication' => $mode === 'key' ? 'no' : 'yes',
    ));
    $tmp = $d['config'] . '.mcu-new';
    if (@file_put_contents($tmp, implode("\n", $new) . "\n") === false) {
        $error = 'Could not write ' . $tmp;
        return false;
    }
    @chmod($tmp, 0644);
    $out = array();
    if (mcu_exec(escapeshellarg($p['sshd']) . ' -t -f ' . escapeshellarg($tmp), $out) !== 0) {
        @unlink($tmp);
        $error = 'sshd rejected the new settings, nothing was changed: ' . implode(' ', $out);
        return false;
    }
    if (!@rename($tmp, $d['config'])) {
        @unlink($tmp);
        $error = 'Could not replace ' . $d['config'];
        return false;
    }
    mcu_exec('kill -HUP ' . (int)$d['pid'], $out);
    return true;
}

// ---------------------------------------------------------------------------------------------
// Inspecting the source folder

// Same rules as find_command() in mycloudupgrade.sh: an executable file (or link to one), or an app
// folder with a program of the same name in the folder itself or in its bin/.
function mcu_find_command($path)
{
    $n = basename($path);
    if ($n === '' || $n[0] === '.') return null;
    if (is_dir($path)) {
        foreach (array($path . '/' . $n, $path . '/bin/' . $n) as $c) {
            if (is_file($c) && is_executable($c)) return $c;
        }
        return null;
    }
    return (is_file($path) && is_executable($path)) ? $path : null;
}

function mcu_is_archive($name)
{
    return (bool)preg_match('/\.(tar\.gz|tgz|tar)$/i', $name);
}

function mcu_describe_file($path)
{
    if (mcu_is_archive($path)) return 'archive';
    $h = @fopen($path, 'rb');
    if (!$h) return 'file';
    $head = fread($h, 128);
    fclose($h);
    if (substr($head, 0, 4) === "\x7fELF" && strlen($head) >= 20) {
        $m = ord($head[18]) | (ord($head[19]) << 8);
        $arch = array(40 => 'ARM', 183 => 'ARM 64-bit', 62 => 'x86-64', 3 => 'x86');
        return 'program' . (isset($arch[$m]) ? ' (' . $arch[$m] . ')' : '');
    }
    if (substr($head, 0, 2) === '#!') {
        $first = strtok(substr($head, 2), "\n");
        $words = preg_split('/\s+/', trim((string)$first));
        $interp = basename($words[0]);
        if ($interp === 'env' && isset($words[1])) $interp = $words[1];
        return 'script' . ($interp !== '' ? ' (' . $interp . ')' : '');
    }
    return 'file';
}

function mcu_scan($rel, $target)
{
    $p = mcu_paths();
    $dir = $p['nas_prog'] . '/' . $rel;
    $rows = array();
    $names = @scandir($dir);
    if ($names === false) return null;
    foreach ($names as $n) {
        if ($n === '.' || $n === '..') continue;
        $path = $dir . '/' . $n;
        $prog = mcu_find_command($path);
        $row = array('name' => $n, 'type' => '', 'command' => '', 'state' => '', 'note' => '',
            'size' => is_file($path) ? filesize($path) : null, 'action' => '');
        if (is_link($path)) {
            $row['type'] = 'link to ' . readlink($path);
        } elseif (is_dir($path)) {
            $row['type'] = $prog !== null ? 'app folder' : 'folder';
        } else {
            $row['type'] = mcu_describe_file($path);
        }
        if ($n[0] === '.') {
            $row['note'] = 'hidden - ignored';
        } elseif (is_file($path) && mcu_is_archive($n)) {
            $row['note'] = 'Install extracts it into this folder';
            $row['action'] = 'install';
        } elseif ($prog !== null) {
            $row['command'] = $n;
            if ($prog !== $path) {
                $row['note'] = 'runs ' . substr($prog, strlen($path) + 1);
            }
            $dest = mcu_root() . $target . '/' . $n;
            if (is_link($dest)) {
                $row['state'] = readlink($dest) === $prog ? 'linked' : 'linked elsewhere';
            } elseif (file_exists($dest)) {
                $row['state'] = 'name taken by firmware';
            } else {
                $row['state'] = 'not linked yet';
            }
        } elseif (is_file($path) && !is_link($path) && !is_executable($path)) {
            $row['note'] = 'not executable';
            $row['action'] = 'chmod';
        } elseif (is_dir($path)) {
            $row['note'] = 'no program named ' . $n . ' inside';
        }
        $rows[] = $row;
    }
    return $rows;
}

// ---------------------------------------------------------------------------------------------
// Uploading and installing into the source folder

function mcu_valid_filename($name)
{
    return is_string($name) && (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]{0,127}$/', $name)
        && strpos($name, '..') === false;
}

// Receives one piece of an upload. Pieces arrive in order; the last one renames the file.
function mcu_upload_chunk($rel, $name, $offset, $total, $data, $overwrite, &$done, &$error)
{
    $done = false;
    if (!mcu_valid_source($rel) || !mcu_valid_filename($name)) {
        $error = 'Invalid folder or file name. File names may contain letters, digits, ".", "_", "+" and "-".';
        return false;
    }
    $p = mcu_paths();
    $dir = $p['nas_prog'] . '/' . $rel;
    if (!is_dir($dir)) {
        $error = 'The folder does not exist - create it first.';
        return false;
    }
    $final = $dir . '/' . $name;
    $part = $dir . '/.upload-' . $name . '.part';
    $offset = (int)$offset;
    $total = (int)$total;
    if ($offset === 0) {
        if (file_exists($final) && !$overwrite) {
            $error = 'exists';
            return false;
        }
        if (is_dir($final)) {
            $error = 'A folder with that name exists.';
            return false;
        }
        $free = @disk_free_space($dir);
        if ($free !== false && $free < $total + 1048576) {
            $error = 'Not enough free space on the volume.';
            return false;
        }
        @unlink($part);
    } elseif (!is_file($part) || filesize($part) !== $offset) {
        $error = 'The upload was interrupted - please start it again.';
        @unlink($part);
        return false;
    }
    if (@file_put_contents($part, $data, FILE_APPEND) === false) {
        $error = 'Could not write the file.';
        return false;
    }
    clearstatcache();
    if (filesize($part) >= $total) {
        @chmod($part, 0644);
        if (!@rename($part, $final)) {
            $error = 'Could not finish the upload.';
            return false;
        }
        $done = true;
    }
    return true;
}

// Extracts a .tar.gz / .tgz / .tar from the source folder into the same folder, after checking
// that nothing in it would land outside the folder.
function mcu_install_archive($rel, $name, $remove, &$installed, &$error)
{
    $installed = array();
    if (!mcu_valid_source($rel) || !mcu_valid_filename($name) || !mcu_is_archive($name)) {
        $error = 'Only .tar.gz, .tgz and .tar archives can be installed.';
        return false;
    }
    $p = mcu_paths();
    $dir = $p['nas_prog'] . '/' . $rel;
    $file = $dir . '/' . $name;
    if (!is_file($file)) {
        $error = 'The archive does not exist.';
        return false;
    }
    $z = preg_match('/\.tar$/i', $name) ? '' : 'z';
    $out = array();
    $warn = '';
    if (mcu_exec_split('tar -tv' . $z . 'f ' . escapeshellarg($file), $out, $warn) !== 0) {
        $error = 'This is not a valid archive: ' . ($warn !== '' ? $warn : 'tar failed');
        return false;
    }
    // GNU and BusyBox tar warn "removing leading '/' (or '../') from member names"
    if (stripos($warn, 'leading') !== false) {
        $error = 'Refused: the archive contains absolute or "../" paths, which point outside the folder.';
        return false;
    }
    $top = array();
    foreach ($out as $line) {
        if (trim($line) === '') continue;
        // "perms owner size date time name" or "... name -> target" for links
        $f = preg_split('/\s+/', trim($line), 6);
        if (count($f) < 6) {
            $error = 'Could not read the archive listing.';
            return false;
        }
        $entry = $f[5];
        $target = null;
        if ($line[0] === 'l' && strpos($entry, ' -> ') !== false) {
            list($entry, $target) = explode(' -> ', $entry, 2);
        } elseif ($line[0] === 'h' && strpos($entry, ' link to ') !== false) {
            list($entry, $target) = explode(' link to ', $entry, 2);
        }
        foreach (array($entry, $target) as $path) {
            if ($path === null) continue;
            if ($path === '' || $path[0] === '/' || in_array('..', explode('/', $path), true)) {
                $error = 'Refused: the archive contains "' . $path . '", which points outside the folder.';
                return false;
            }
        }
        $first = explode('/', preg_replace('#^\./#', '', $entry));
        if ($first[0] !== '' && $first[0] !== '.') $top[$first[0]] = true;
    }
    if (mcu_exec('tar -x' . $z . 'f ' . escapeshellarg($file) . ' -C ' . escapeshellarg($dir), $out) !== 0) {
        $error = 'Extracting failed: ' . implode(' ', array_slice($out, 0, 3));
        return false;
    }
    if ($remove) @unlink($file);
    $installed = array_keys($top);
    return true;
}

function mcu_make_executable($rel, $name, &$error)
{
    $p = mcu_paths();
    if (!mcu_valid_source($rel) || !mcu_valid_filename($name)) {
        $error = 'Invalid file.';
        return false;
    }
    $file = $p['nas_prog'] . '/' . $rel . '/' . $name;
    if (!is_file($file) || is_link($file)) {
        $error = 'Only files can be made executable.';
        return false;
    }
    if (!@chmod($file, 0755)) {
        $error = 'Could not change the permissions.';
        return false;
    }
    return true;
}

function mcu_create_source($rel, &$error)
{
    if (!mcu_valid_source($rel)) {
        $error = 'Invalid path.';
        return false;
    }
    $p = mcu_paths();
    $dir = $p['nas_prog'] . '/' . $rel;
    if (is_dir($dir)) return true;
    if (file_exists($dir)) {
        $error = 'A file with that name already exists.';
        return false;
    }
    if (!@mkdir($dir, 0755, true)) {
        $error = 'Could not create the folder.';
        return false;
    }
    return true;
}

// ---------------------------------------------------------------------------------------------
// Deleting from a folder (the commands source folder or custom/persist.d)

// Paths below Nas_Prog that the page never deletes: the app itself and the stored settings.
function mcu_protected_paths()
{
    return array('mycloudupgrade', 'custom', 'custom/persist', 'custom/persist/settings', 'custom/persist.d',
        'custom/mycloudupgrade.conf', 'custom/mycloudupgrade.log');
}

// Removes a file, a link or a whole folder. Links are removed, never followed.
function mcu_remove_tree($path)
{
    if (is_link($path) || !is_dir($path)) {
        return @unlink($path);
    }
    $names = @scandir($path);
    if ($names === false) return false;
    $ok = true;
    foreach ($names as $n) {
        if ($n === '.' || $n === '..') continue;
        $ok = mcu_remove_tree($path . '/' . $n) && $ok;
    }
    return @rmdir($path) && $ok;
}

// Deletes the named entries of $rel (relative to Nas_Prog). Command links that point at a deleted
// entry are removed from every target folder as well. $deleted gets the names that are gone.
function mcu_delete($rel, $names, &$deleted, &$error)
{
    $deleted = array();
    $first = explode('/', (string)$rel);
    if (!mcu_valid_source($rel) || $first[0] === 'mycloudupgrade'
        || $rel === 'custom/persist/settings' || strpos($rel, 'custom/persist/settings/') === 0) {
        $error = 'Invalid folder.';
        return false;
    }
    if (!is_array($names) || count($names) === 0 || count($names) > 1000) {
        $error = 'Nothing selected.';
        return false;
    }
    $p = mcu_paths();
    $dir = $p['nas_prog'] . '/' . $rel;
    if (!is_dir($dir) || is_link($dir)) {
        $error = 'The folder does not exist.';
        return false;
    }
    $problems = array();
    foreach ($names as $n) {
        if (!is_string($n) || $n === '' || $n === '.' || $n === '..' || strpbrk($n, "/\\\0") !== false || strlen($n) > 255) {
            $problems[] = 'invalid name';
            continue;
        }
        if (in_array($rel . '/' . $n, mcu_protected_paths(), true)) {
            $problems[] = $n . ' is protected';
            continue;
        }
        $full = $dir . '/' . $n;
        if (!file_exists($full) && !is_link($full)) {
            $problems[] = $n . ' not found';
            continue;
        }
        if (!mcu_remove_tree($full)) {
            $problems[] = $n . ' could not be deleted';
            continue;
        }
        $deleted[] = $n;
        foreach (mcu_targets() as $t) {
            $tdir = mcu_root() . $t;
            $entries = @scandir($tdir);
            foreach ($entries ? $entries : array() as $e) {
                $l = $tdir . '/' . $e;
                if (!is_link($l)) continue;
                $to = readlink($l);
                if ($to === $full || strpos($to, $full . '/') === 0) {
                    @unlink($l);
                }
            }
        }
    }
    clearstatcache();
    if ($problems) {
        $error = (count($deleted) ? 'Deleted ' . count($deleted) . ', but: ' : '') . implode('; ', $problems) . '.';
        return false;
    }
    return true;
}

// ---------------------------------------------------------------------------------------------
// Downloads (download.php): the key file or the profile, the stored copy or else the one in use

function mcu_download_file($what)
{
    $p = mcu_paths();
    if ($what === 'keys') {
        $f = mcu_editor_text($p['settings'] . '/authorized_keys', $p['home'] . '/.ssh/authorized_keys');
        $f['name'] = 'authorized_keys';
    } elseif ($what === 'profile') {
        $f = mcu_editor_text($p['settings'] . '/profile', $p['home'] . '/.profile');
        $f['name'] = 'profile';
    } else {
        return null;
    }
    return $f['from'] === 'none' ? null : $f;
}

// ---------------------------------------------------------------------------------------------
// Status for the page

function mcu_status()
{
    $p = mcu_paths();
    $live_keys = $p['home'] . '/.ssh/authorized_keys';
    $saved_keys = $p['settings'] . '/authorized_keys';
    $live_prof = $p['home'] . '/.profile';
    $saved_prof = $p['settings'] . '/profile';
    $scripts = array();
    $found = @glob($p['persistd'] . '/*');
    foreach ($found ? $found : array() as $f) {
        if (!is_file($f)) continue;
        $scripts[] = array(
            'name' => basename($f),
            'runs' => substr($f, -3) === '.sh',
            'size' => filesize($f),
            'modified' => date('Y-m-d H:i', filemtime($f)),
        );
    }
    $keys = mcu_editor_text($saved_keys, $live_keys);
    $prof = mcu_editor_text($saved_prof, $live_prof);
    return array(
        'name' => MCU_NAME,
        'version' => MCU_VERSION,
        'conf' => mcu_conf_read(),
        'targets' => mcu_targets(),
        'nas_prog' => $p['nas_prog'] . '/',
        'ssh' => mcu_ssh_status(),
        'keys' => array(
            'text' => $keys['text'],
            'from' => $keys['from'],
            'saved' => is_file($saved_keys) ? mcu_count_keys($saved_keys) : null,
            'live' => is_file($live_keys) ? mcu_count_keys($live_keys) : null,
            'same' => is_file($saved_keys) && is_file($live_keys) && md5_file($saved_keys) === md5_file($live_keys),
        ),
        'profile' => array(
            'text' => $prof['text'],
            'from' => $prof['from'],
            'linked' => is_link($live_prof) && readlink($live_prof) === $saved_prof,
        ),
        'scripts' => $scripts,
        'log' => mcu_log_tail(60),
        'can_run' => mcu_can_exec(),
        'old_app' => is_dir($p['old_app']),
    );
}

function mcu_log_tail($lines)
{
    $p = mcu_paths();
    $all = mcu_lines($p['log']);
    return implode("\n", array_slice($all, -$lines));
}

function mcu_run_now(&$error)
{
    $p = mcu_paths();
    $out = array();
    $rc = mcu_exec(escapeshellarg($p['app'] . '/mycloudupgrade.sh') . ' --force', $out);
    if ($rc !== 0) {
        $error = 'mycloudupgrade.sh failed (exit code ' . $rc . '): ' . implode(' ', $out);
        return false;
    }
    sleep(1);   // let quick persist.d scripts write to the log
    return true;
}

// The dashboard's login is a PHP session; its file only gets a new time when the dashboard itself asks the NAS
// something, so while only this app is used it could look idle. Opening and closing it (no change) gives it
// the time of now again, at most once a minute.
function mcu_dashboard_touch()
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
