<?php
// Custom Notification (package "customnotify") - functions shared by the page (index.php) and its API (api.php).
// Compatible with PHP 7.0+ (OS 5 firmware ships PHP 7.4).

define('CN_VERSION', '1.00');
define('CN_NAME', 'Custom Notification');
define('CN_PKG', 'customnotify');
define('CN_ADMIN_GROUP', 'administrators');

function cn_test_env($name)
{
    if (PHP_SAPI !== 'cli') return false;    // test hooks: command line (tests) only
    $v = getenv($name);
    return ($v === false || $v === '') ? false : $v;
}

function cn_paths()
{
    static $p = null;
    if ($p !== null) return $p;
    $t = cn_test_env('CN_NAS_PROG');
    $np = $t !== false ? rtrim($t, '/') : dirname(dirname(__DIR__));   // customnotify/web/lib.php -> Nas_Prog
    $root = cn_test_env('CN_ROOT');
    $root = $root !== false ? rtrim($root, '/') : '';
    $data = $np . '/custom/customnotify';
    $p = array(
        'nas_prog' => $np,
        'app'      => $np . '/' . CN_PKG,
        'data'     => $data,
        'settings' => $data . '/settings.json',
        'conf'     => $data . '/notify.conf',
        'log'      => $data . '/notify.log',
        'run'      => $root . '/tmp/customnotify',
        'smsconf'  => $root . '/etc/sms_conf.xml',
        'passwd'   => $root . '/etc/passwd',
        'group'    => $root . '/etc/group',
    );
    return $p;
}

function cn_lines($file)
{
    $l = @file($file, FILE_IGNORE_NEW_LINES);
    return $l === false ? array() : $l;
}

function cn_write_file($path, $text, $mode)
{
    if (!is_dir(dirname($path))) @mkdir(dirname($path), 0700, true);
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
// Access control (the same rules as the other apps in wd-cloud-tools)

function cn_check_admin(&$user)
{
    $user = '';
    $t = cn_test_env('CN_TEST_USER');
    if ($t !== false) {
        $user = $t;
    } else {
        $name = session_name();
        if (!isset($_COOKIE[$name]) || !preg_match('/^[A-Za-z0-9,-]{1,128}$/', $_COOKIE[$name])) {
            return 'Please log in to the NAS dashboard first, then open this page again.';
        }
        session_start(array('read_and_close' => true));
        if (isset($_SESSION['username']) && is_string($_SESSION['username'])) $user = $_SESSION['username'];
        if ($user === '') return 'Your dashboard login has expired. Please log in again, then reload this page.';
    }
    if (!cn_user_is_admin($user)) {
        return 'You are logged in as "' . $user . '", who is not in the "' . CN_ADMIN_GROUP . '" group. Only administrators can use ' . CN_NAME . '.';
    }
    return '';
}

function cn_user_is_admin($user)
{
    $p = cn_paths();
    if (!preg_match('/^[A-Za-z0-9._-]{1,64}$/', $user)) return false;
    $admin_gid = null;
    foreach (cn_lines($p['group']) as $line) {
        $f = explode(':', $line);
        if (count($f) >= 4 && $f[0] === CN_ADMIN_GROUP) {
            $admin_gid = $f[2];
            if (in_array($user, explode(',', $f[3]), true)) return true;
        }
    }
    foreach (cn_lines($p['passwd']) as $line) {
        $f = explode(':', $line);
        if (count($f) >= 4 && $f[0] === $user) return $f[2] === '0' || ($admin_gid !== null && $f[3] === $admin_gid);
    }
    return false;
}

function cn_same_origin()
{
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin') return false;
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
// Settings: settings.json for the page, notify.conf (shell) for the sender

function cn_defaults()
{
    return array(
        'mode' => 'sms',
        'format' => '{host}: {message}',
        'telegram' => array('token' => '', 'chats' => '', 'silent' => false),
        'custom' => array('preset' => 'ntfy', 'method' => 'POST', 'url' => '', 'type' => 'text', 'body' => '{text}', 'headers' => ''),
    );
}

function cn_settings()
{
    $d = cn_defaults();
    $raw = @file_get_contents(cn_paths()['settings']);
    $s = $raw === false ? null : json_decode($raw, true);
    if (!is_array($s)) return $d;
    foreach ($d as $k => $v) {
        if (!isset($s[$k])) $s[$k] = $v;
        elseif (is_array($v)) $s[$k] = array_merge($v, is_array($s[$k]) ? $s[$k] : array());
    }
    return $s;
}

// Checks settings from the page. Returns the cleaned settings, or null with $error.
function cn_clean($in, &$error)
{
    $error = '';
    $s = cn_defaults();
    $mode = isset($in['mode']) ? (string)$in['mode'] : '';
    if (!in_array($mode, array('sms', 'telegram', 'custom'), true)) { $error = 'Choose how alerts are sent.'; return null; }
    $s['mode'] = $mode;
    $fmt = isset($in['format']) ? str_replace(array("\r", "\0"), '', (string)$in['format']) : '';
    if (trim($fmt) === '' || strlen($fmt) > 500) { $error = 'Message format: 1 to 500 characters.'; return null; }
    $s['format'] = $fmt;

    $t = isset($in['telegram']) && is_array($in['telegram']) ? $in['telegram'] : array();
    $s['telegram']['token'] = isset($t['token']) ? trim((string)$t['token']) : '';
    $chats = isset($t['chats']) ? (string)$t['chats'] : '';
    $list = preg_split('/[\s,;]+/', $chats, -1, PREG_SPLIT_NO_EMPTY);
    $s['telegram']['chats'] = implode(', ', $list);
    $s['telegram']['silent'] = !empty($t['silent']);
    if ($mode === 'telegram') {
        if (!preg_match('/^\d{5,20}:[A-Za-z0-9_-]{20,100}$/', $s['telegram']['token'])) {
            $error = 'Telegram: the bot token looks like 123456789:AAH... (from @BotFather).';
            return null;
        }
        if (!$list) { $error = 'Telegram: enter at least one chat ID.'; return null; }
        foreach ($list as $c) {
            if (!preg_match('/^(-?\d{1,20}|@[A-Za-z][A-Za-z0-9_]{3,31})$/', $c)) {
                $error = 'Telegram: "' . $c . '" is not a chat ID (a number like 12345 or -100..., or @channelname).';
                return null;
            }
        }
    }

    $c = isset($in['custom']) && is_array($in['custom']) ? $in['custom'] : array();
    foreach (array('preset', 'method', 'url', 'type', 'body', 'headers') as $k) {
        if (isset($c[$k])) $s['custom'][$k] = str_replace(array("\r", "\0"), '', (string)$c[$k]);
    }
    $s['custom']['url'] = trim($s['custom']['url']);
    if (!in_array($s['custom']['method'], array('GET', 'POST', 'PUT'), true)) $s['custom']['method'] = 'POST';
    if (!in_array($s['custom']['type'], array('text', 'json', 'form'), true)) $s['custom']['type'] = 'text';
    if ($mode === 'custom') {
        if (!preg_match('#^https?://[^\s/]+\S*$#i', $s['custom']['url']) || strlen($s['custom']['url']) > 2000) {
            $error = 'Custom: the URL must start with http:// or https:// (no spaces).';
            return null;
        }
        if (strlen($s['custom']['body']) > 4000 || strlen($s['custom']['headers']) > 4000) {
            $error = 'Custom: body and headers can have up to 4000 characters each.';
            return null;
        }
        foreach (explode("\n", $s['custom']['headers']) as $h) {
            if (trim($h) === '') continue;
            if (!preg_match('/^[A-Za-z0-9-]{1,64}:\s*\S/', $h)) {
                $error = 'Custom: each header line looks like  Name: value  ("' . substr($h, 0, 40) . '").';
                return null;
            }
        }
    }
    return $s;
}

function cn_sh($s)
{
    return "'" . str_replace("'", "'\\''", (string)$s) . "'";
}

// notify.conf for cn-send.sh (sourced by sh)
function cn_conf_text($s)
{
    $l = array(
        '# written by the Custom Notification page - edit there',
        'mode=' . cn_sh($s['mode']),
        'format=' . cn_sh($s['format']),
        'tg_token=' . cn_sh($s['telegram']['token']),
        'tg_chats=' . cn_sh($s['telegram']['chats']),
        'tg_silent=' . cn_sh($s['telegram']['silent'] ? 'yes' : 'no'),
        'cu_method=' . cn_sh($s['custom']['method']),
        'cu_url=' . cn_sh($s['custom']['url']),
        'cu_type=' . cn_sh($s['custom']['type']),
        'cu_body=' . cn_sh($s['custom']['body']),
        'cu_headers=' . cn_sh($s['custom']['headers']),
    );
    return implode("\n", $l) . "\n";
}

function cn_save($s, &$error)
{
    $p = cn_paths();
    $error = '';
    if (!is_dir($p['data']) && !@mkdir($p['data'], 0700, true)) { $error = 'Cannot create ' . $p['data']; return false; }
    @chmod($p['data'], 0700);   // holds the bot token
    if (!cn_write_file($p['settings'], json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", 0600)
        || !cn_write_file($p['conf'], cn_conf_text($s), 0600)) {
        $error = 'Cannot write the settings in ' . $p['data'];
        return false;
    }
    return true;
}

// ---------------------------------------------------------------------------------------------
// Running the scripts

function cn_env()
{
    $e = array('PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin', 'LANG' => 'C.UTF-8', 'HOME' => '/tmp');
    foreach (array('CN_DATA', 'CN_ROOT', 'CN_TELEGRAM_API') as $k) {
        if (cn_test_env($k) !== false) $e[$k] = cn_test_env($k);
    }
    if (cn_test_env('CN_PATH') !== false) $e['PATH'] = cn_test_env('CN_PATH');
    return $e;
}

// runs a command (array of arguments), returns the exit code; output in $out
function cn_run($args, &$out, $timeout = 60)
{
    $out = '';
    $cmd = implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
    $proc = proc_open($cmd, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w')), $pipes, '/tmp', cn_env());
    if (!is_resource($proc)) { $out = 'could not start ' . $args[0]; return 127; }
    stream_set_blocking($pipes[1], false);
    $start = time();
    while (!feof($pipes[1])) {
        $r = array($pipes[1]);
        $w = null;
        $x = null;
        if (@stream_select($r, $w, $x, 1) > 0) $out .= (string)fread($pipes[1], 65536);
        if (time() - $start > $timeout) { proc_terminate($proc); $out .= "\n(timed out)"; break; }
    }
    fclose($pipes[1]);
    return proc_close($proc);
}

function cn_log_tail($n)
{
    return implode("\n", array_slice(cn_lines(cn_paths()['log']), -$n));
}

// Sends a test with the settings given (not saved). Returns true when sent; $line = what the log says.
function cn_test($s, &$line)
{
    $p = cn_paths();
    if (!is_dir($p['run'])) @mkdir($p['run'], 0700, true);
    $tmp = $p['run'] . '/test.conf';
    cn_write_file($tmp, cn_conf_text($s), 0600);
    $before = count(cn_lines($p['log']));
    $out = '';
    $rc = cn_run(array('sh', $p['app'] . '/bin/cn-send.sh', '--conf', $tmp, '--test', '-m', 'This is a test from ' . CN_NAME . '.'), $out);
    @unlink($tmp);
    $new = array_slice(cn_lines($p['log']), $before);
    $line = $new ? implode("\n", $new) : trim($out);
    return $rc === 0;
}

// Sends an alert exactly the way the NAS does (mail_daemon -> send_sms --using_station), with the saved settings.
function cn_simulate(&$line)
{
    $p = cn_paths();
    $root = cn_test_env('CN_ROOT');
    $before = count(cn_lines($p['log']));
    @unlink(($root !== false ? $root : '') . '/tmp/sms_connect_success');
    @unlink(($root !== false ? $root : '') . '/tmp/sms_connect_fail');
    $out = '';
    $cmd = 'send_sms --using_station -m "Test alert from ' . CN_NAME . ' (simulated NAS alert)."';
    $rc = cn_run(array('sh', '-c', $cmd), $out, 90);
    $new = array_slice(cn_lines($p['log']), $before);
    $line = $new ? implode("\n", $new) : trim(preg_replace('/\s+/', ' ', $out));
    return $rc === 0;
}

// Chats the bot has seen (Telegram getUpdates): id, type, name
function cn_tg_chats($token, &$error)
{
    $error = '';
    if (!preg_match('/^\d{5,20}:[A-Za-z0-9_-]{20,100}$/', $token)) { $error = 'Enter the bot token first.'; return null; }
    $api = cn_test_env('CN_TELEGRAM_API') !== false ? cn_test_env('CN_TELEGRAM_API') : 'https://api.telegram.org';
    $out = '';
    $rc = cn_run(array('curl', '-sS', '-m', '20', $api . '/bot' . $token . '/getUpdates'), $out, 30);
    $j = json_decode($out, true);
    if ($rc !== 0 || !is_array($j)) { $error = 'Telegram did not answer: ' . substr(trim($out), 0, 200); return null; }
    if (empty($j['ok'])) {
        $error = 'Telegram: ' . (isset($j['description']) ? $j['description'] : 'error') . (isset($j['error_code']) && $j['error_code'] == 401 ? ' (wrong token)' : '');
        return null;
    }
    $chats = array();
    foreach ((array)$j['result'] as $u) {
        foreach (array('message', 'edited_message', 'channel_post', 'edited_channel_post', 'my_chat_member') as $k) {
            if (!isset($u[$k]['chat']['id'])) continue;
            $c = $u[$k]['chat'];
            $name = isset($c['title']) ? $c['title'] : trim((isset($c['first_name']) ? $c['first_name'] : '') . ' ' . (isset($c['last_name']) ? $c['last_name'] : ''));
            if ($name === '' && isset($c['username'])) $name = '@' . $c['username'];
            $chats[(string)$c['id']] = array('id' => (string)$c['id'], 'type' => isset($c['type']) ? $c['type'] : '', 'name' => $name);
        }
    }
    return array_values($chats);
}

// ---------------------------------------------------------------------------------------------
// The NAS's own SMS settings and the send_sms takeover

function cn_wd_sms()
{
    $p = cn_paths();
    $r = array('enabled' => null, 'station' => '', 'host' => '');
    $x = @file_get_contents($p['smsconf']);
    if ($x === false) return $r;
    if (preg_match('#<sms_enable>\s*(\d)\s*</sms_enable>#', $x, $m)) $r['enabled'] = $m[1] === '1';
    if (preg_match('#<using_station>([^<]*)</using_station>#', $x, $m)) $r['station'] = html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
    if (preg_match('#<url>\s*https?://([^/<\s]+)#', $x, $m)) $r['host'] = $m[1];   // only the host: the URL may hold secrets
    return $r;
}

function cn_hook_status()
{
    $out = '';
    cn_run(array('sh', cn_paths()['app'] . '/bin/cn-hook.sh', 'status'), $out, 10);
    return trim($out) === 'installed';
}

function cn_hostname()
{
    $h = gethostname();
    return $h ? $h : 'NAS';
}

function cn_status()
{
    $s = cn_settings();
    return array(
        'settings' => $s,
        'hook' => cn_hook_status(),
        'wd_sms' => cn_wd_sms(),
        'host' => cn_hostname(),
        'log' => cn_log_tail(80),
        'version' => CN_VERSION,
    );
}
