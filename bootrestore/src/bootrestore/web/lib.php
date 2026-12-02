<?php
// Boot Restore - functions shared by the settings page (index.php) and its API (api.php).
// Kept compatible with PHP 7.0, the oldest PHP found on My Cloud OS 5 firmware.

define('BR_VERSION', '2.00');
define('BR_DEFAULT_SOURCE', 'custom/persist/sbin');
define('BR_DEFAULT_TARGET', '/usr/local/bin');
define('BR_ADMIN_GROUP', 'administrators');

function br_targets()
{
    return array('/usr/local/bin', '/usr/local/sbin', '/usr/sbin', '/sbin');
}

// lines of a file without line endings; empty when the file is missing
function br_lines($file)
{
    $l = @file($file, FILE_IGNORE_NEW_LINES);
    return $l === false ? array() : $l;
}

// Test hooks: only honoured on the command line (test/test_web.php), never in the web server.
function br_test_env($name)
{
    if (PHP_SAPI !== 'cli') {
        return false;
    }
    $v = getenv($name);
    return ($v === false || $v === '') ? false : $v;
}

// /mnt/HD/HD_a2/Nas_Prog - the folder that holds the app (bootrestore/web/lib.php -> 2 levels up)
function br_nas_prog()
{
    $t = br_test_env('BOOTRESTORE_NAS_PROG');
    return $t !== false ? rtrim($t, '/') : dirname(dirname(__DIR__));
}

function br_root()
{
    $t = br_test_env('BOOTRESTORE_ROOT');
    return $t !== false ? rtrim($t, '/') : '';
}

function br_paths()
{
    $np = br_nas_prog();
    $c = $np . '/custom';
    return array(
        'nas_prog' => $np,
        'app'      => $np . '/bootrestore',
        'custom'   => $c,
        'settings' => $c . '/persist/settings',
        'persistd' => $c . '/persist.d',
        'conf'     => $c . '/bootrestore.conf',
        'log'      => $c . '/bootrestore.log',
        'home'     => br_root() . '/home/root',
    );
}

// ---------------------------------------------------------------------------------------------
// Access control

// Returns the logged-in dashboard user if that user is an administrator, otherwise an error text.
// The dashboard keeps its login in a server-side PHP session; only its id is in the browser.
function br_check_admin(&$user)
{
    $user = '';
    $t = br_test_env('BOOTRESTORE_TEST_USER');
    if ($t !== false) {
        $user = $t;
    } else {
        $name = session_name();
        if (!isset($_COOKIE[$name]) || !preg_match('/^[A-Za-z0-9,-]{1,128}$/', $_COOKIE[$name])) {
            return 'Please log in to the NAS dashboard first, then open this page again.';
        }
        session_start(array('read_and_close' => true));
        if (isset($_SESSION['username']) && is_string($_SESSION['username'])) {
            $user = $_SESSION['username'];
        }
        if ($user === '') {
            return 'Your dashboard login has expired. Please log in again, then reload this page.';
        }
    }
    if (!br_user_is_admin($user)) {
        return 'You are logged in as "' . $user . '", who is not in the "' . BR_ADMIN_GROUP
            . '" group. Only administrators can use Boot Restore.';
    }
    return '';
}

function br_user_is_admin($user, $passwd = '/etc/passwd', $group = '/etc/group')
{
    $tp = br_test_env('BOOTRESTORE_PASSWD');
    $tg = br_test_env('BOOTRESTORE_GROUP');
    if ($tp !== false) $passwd = $tp;
    if ($tg !== false) $group = $tg;
    if (!preg_match('/^[A-Za-z0-9._-]{1,64}$/', $user)) {
        return false;
    }
    $admin_gid = null;
    foreach (br_lines($group) as $line) {
        $f = explode(':', $line);
        if (count($f) >= 4 && $f[0] === BR_ADMIN_GROUP) {
            $admin_gid = $f[2];
            if (in_array($user, explode(',', $f[3]), true)) {
                return true;
            }
        }
    }
    foreach (br_lines($passwd) as $line) {
        $f = explode(':', $line);
        if (count($f) >= 4 && $f[0] === $user) {
            return $f[2] === '0' || ($admin_gid !== null && $f[3] === $admin_gid);
        }
    }
    return false;
}

// Blocks requests sent from other web sites while you are logged in (cross-site request forgery).
function br_same_origin()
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
// Settings file (custom/bootrestore.conf)

function br_valid_source($rel)
{
    if (!is_string($rel) || !preg_match('#^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$#', $rel)) {
        return false;
    }
    foreach (explode('/', $rel) as $part) {
        if ($part === '.' || $part === '..') return false;
    }
    return true;
}

function br_valid_target($t)
{
    return in_array($t, br_targets(), true);
}

function br_conf_defaults()
{
    return array(
        'restore_ssh_keys' => true,
        'restore_profile'  => true,
        'link_commands'    => true,
        'commands_source'  => BR_DEFAULT_SOURCE,
        'commands_target'  => BR_DEFAULT_TARGET,
    );
}

function br_conf_read()
{
    $p = br_paths();
    $conf = br_conf_defaults();
    foreach (br_lines($p['conf']) as $line) {
        if (!preg_match('/^\s*([a-z_]+)\s*=\s*(.*?)\s*$/', $line, $m) || !array_key_exists($m[1], $conf)) {
            continue;
        }
        if (is_bool($conf[$m[1]])) {
            $conf[$m[1]] = in_array(strtolower($m[2]), array('yes', 'on', '1', 'true'), true);
        } elseif ($m[1] === 'commands_source' && br_valid_source($m[2])) {
            $conf[$m[1]] = $m[2];
        } elseif ($m[1] === 'commands_target' && br_valid_target($m[2])) {
            $conf[$m[1]] = $m[2];
        }
    }
    return $conf;
}

function br_conf_write($in, &$error)
{
    $conf = br_conf_defaults();
    foreach (array('restore_ssh_keys', 'restore_profile', 'link_commands') as $k) {
        $conf[$k] = !empty($in[$k]);
    }
    $src = isset($in['commands_source']) ? trim((string)$in['commands_source'], " /") : '';
    if (!br_valid_source($src)) {
        $error = 'The source path may only contain letters, digits, ".", "_", "-" and "/" (no ".." parts).';
        return false;
    }
    $tgt = isset($in['commands_target']) ? (string)$in['commands_target'] : '';
    if (!br_valid_target($tgt)) {
        $error = 'Unknown target folder.';
        return false;
    }
    $conf['commands_source'] = $src;
    $conf['commands_target'] = $tgt;

    $yn = function ($b) { return $b ? 'yes' : 'no'; };
    $text = "# Boot Restore settings - written by the settings page, can also be edited by hand.\n"
        . "# commands_source is relative to /mnt/HD/HD_a2/Nas_Prog/\n"
        . "# commands_target is one of: " . implode(' ', br_targets()) . "\n"
        . 'restore_ssh_keys=' . $yn($conf['restore_ssh_keys']) . "\n"
        . 'restore_profile=' . $yn($conf['restore_profile']) . "\n"
        . 'link_commands=' . $yn($conf['link_commands']) . "\n"
        . 'commands_source=' . $conf['commands_source'] . "\n"
        . 'commands_target=' . $conf['commands_target'] . "\n";
    $p = br_paths();
    if (!br_write_file($p['conf'], $text, 0644)) {
        $error = 'Could not write ' . $p['conf'];
        return false;
    }
    return $conf;
}

function br_write_file($path, $text, $mode)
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

// ---------------------------------------------------------------------------------------------
// Inspecting folders

// Same rules as find_command() in bootrestore.sh: an executable file (or link to one), or an app
// folder with a program of the same name in the folder itself or in its bin/.
function br_find_command($path)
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

function br_describe_file($path)
{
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

function br_scan($rel, $target)
{
    $p = br_paths();
    $dir = $p['nas_prog'] . '/' . $rel;
    $rows = array();
    $names = @scandir($dir);
    if ($names === false) return null;
    foreach ($names as $n) {
        if ($n === '.' || $n === '..') continue;
        $path = $dir . '/' . $n;
        $prog = br_find_command($path);
        $row = array('name' => $n, 'type' => '', 'command' => '', 'state' => '', 'note' => '');
        if (is_link($path)) {
            $row['type'] = 'link to ' . readlink($path);
        } elseif (is_dir($path)) {
            $row['type'] = $prog !== null ? 'app folder' : 'folder';
        } else {
            $row['type'] = br_describe_file($path);
        }
        if ($n[0] === '.') {
            $row['note'] = 'hidden - ignored';
        } elseif ($prog !== null) {
            $row['command'] = $n;
            if ($prog !== $path) {
                $row['note'] = 'runs ' . substr($prog, strlen($path) + 1);
            }
            $dest = br_root() . $target . '/' . $n;
            if (is_link($dest)) {
                $row['state'] = readlink($dest) === $prog ? 'linked' : 'linked elsewhere';
            } elseif (file_exists($dest)) {
                $row['state'] = 'name taken by firmware';
            } else {
                $row['state'] = 'not linked yet';
            }
        } elseif (is_file($path) && !is_executable($path)) {
            $row['note'] = 'not executable (chmod +x to use it)';
        } elseif (is_dir($path)) {
            $row['note'] = 'no program named ' . $n . ' inside';
        }
        $rows[] = $row;
    }
    return $rows;
}

function br_count_keys($file)
{
    $n = 0;
    foreach (br_lines($file) as $line) {
        if (preg_match('/^[a-z]/', trim($line))) $n++;
    }
    return $n;
}

function br_status()
{
    $p = br_paths();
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
    return array(
        'version' => BR_VERSION,
        'conf' => br_conf_read(),
        'targets' => br_targets(),
        'nas_prog' => $p['nas_prog'] . '/',
        'keys' => array(
            'saved' => is_file($saved_keys) ? br_count_keys($saved_keys) : null,
            'saved_date' => is_file($saved_keys) ? date('Y-m-d H:i', filemtime($saved_keys)) : '',
            'live' => is_file($live_keys) ? br_count_keys($live_keys) : null,
            'same' => is_file($saved_keys) && is_file($live_keys) && md5_file($saved_keys) === md5_file($live_keys),
        ),
        'profile' => array(
            'saved' => is_file($saved_prof),
            'saved_date' => is_file($saved_prof) ? date('Y-m-d H:i', filemtime($saved_prof)) : '',
            'live' => is_link($live_prof) ? 'link' : (is_file($live_prof) ? 'file' : 'none'),
            'linked' => is_link($live_prof) && readlink($live_prof) === $saved_prof,
        ),
        'scripts' => $scripts,
        'log' => br_log_tail(60),
        'can_run' => br_can_exec(),
    );
}

function br_log_tail($lines)
{
    $p = br_paths();
    $all = @file($p['log'], FILE_IGNORE_NEW_LINES);
    if (!$all) return '';
    return implode("\n", array_slice($all, -$lines));
}

// ---------------------------------------------------------------------------------------------
// Actions

function br_create_source($rel, &$error)
{
    if (!br_valid_source($rel)) {
        $error = 'Invalid path.';
        return false;
    }
    $p = br_paths();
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

function br_save_keys(&$error)
{
    $p = br_paths();
    $live = $p['home'] . '/.ssh/authorized_keys';
    if (!is_file($live) || br_count_keys($live) === 0) {
        $error = 'There are no keys in /home/root/.ssh/authorized_keys to save.';
        return false;
    }
    @mkdir($p['settings'], 0755, true);
    if (!br_write_file($p['settings'] . '/authorized_keys', file_get_contents($live), 0600)) {
        $error = 'Could not save the keys.';
        return false;
    }
    return true;
}

function br_save_profile(&$error)
{
    $p = br_paths();
    $live = $p['home'] . '/.profile';
    if (is_link($live)) {
        $error = '/home/root/.profile is already a link (to ' . readlink($live) . ') - edit that file instead.';
        return false;
    }
    if (!is_file($live)) {
        $error = 'There is no /home/root/.profile to save.';
        return false;
    }
    @mkdir($p['settings'], 0755, true);
    if (!br_write_file($p['settings'] . '/profile', file_get_contents($live), 0644)) {
        $error = 'Could not save the profile.';
        return false;
    }
    return true;
}

function br_can_exec()
{
    if (!function_exists('exec')) return false;
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    return !in_array('exec', $disabled, true);
}

function br_run_now(&$error)
{
    $p = br_paths();
    if (!br_can_exec()) {
        $error = 'This PHP cannot run commands. Over SSH, run: ' . $p['app'] . '/bootrestore.sh --force';
        return false;
    }
    $out = array();
    $rc = 0;
    exec(escapeshellarg($p['app'] . '/bootrestore.sh') . ' --force 2>&1', $out, $rc);
    if ($rc !== 0) {
        $error = 'bootrestore.sh failed (exit code ' . $rc . '): ' . implode(' ', $out);
        return false;
    }
    sleep(1);   // let quick persist.d scripts write to the log
    return true;
}
