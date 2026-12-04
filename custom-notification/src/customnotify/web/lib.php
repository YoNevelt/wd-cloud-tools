<?php
// Custom Notification (package "customnotify") - functions shared by the page (index.php) and its API (api.php).
// Compatible with PHP 7.0+ (OS 5 firmware ships PHP 7.4).
//
// The app only edits the NAS's own SMS settings file, sms_conf.xml (/etc/sms_conf.xml, which WD's send_sms
// reads, and /usr/local/config/sms_conf.xml, the copy kept across restarts). WD's send_sms then sends every
// alert as:  POST <url of the station item>  with the body  <url_arg1><alert>  (and again with <url_arg2>
// when set), where <alert> is '<message>\nYour <NAS name>' with each run of spaces replaced by special_char.
// Nothing else on the NAS is changed.

define('CN_VERSION', '1.01');
define('CN_NAME', 'Custom Notification');
define('CN_PKG', 'customnotify');
define('CN_ADMIN_GROUP', 'administrators');
define('CN_TG_ITEM', 'Telegram');
define('CN_CU_ITEM', 'Custom');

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
        'data'     => $data,
        'backup'   => $data . '/sms_conf.before.xml',   // the SMS provider's settings from before the app changed them
        'log'      => $data . '/changes.log',
        'run'      => $root . '/tmp/customnotify',
        'etc'      => $root . '/etc/sms_conf.xml',
        'config'   => $root . '/usr/local/config/sms_conf.xml',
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

// writes a file in one step (temporary file + rename), keeping the mode of the file it replaces
function cn_write_file($path, $text, $mode = null)
{
    if (is_link($path)) {
        $real = realpath($path);
        if ($real === false) return false;
        $path = $real;
    }
    if ($mode === null) $mode = file_exists($path) ? (fileperms($path) & 0777) : 0644;
    if (!is_dir(dirname($path))) @mkdir(dirname($path), 0700, true);
    $tmp = dirname($path) . '/.' . basename($path) . '.tmp' . getmypid();
    if (@file_put_contents($tmp, $text) !== strlen($text)) { @unlink($tmp); return false; }
    @chmod($tmp, $mode);
    if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    return true;
}

function cn_log($line)
{
    $p = cn_paths();
    if (!is_dir($p['data'])) @mkdir($p['data'], 0700, true);
    $lines = cn_lines($p['log']);
    $lines[] = date('Y-m-d H:i:s') . ' ' . $line;
    cn_write_file($p['log'], implode("\n", array_slice($lines, -200)) . "\n", 0600);
}

function cn_log_tail($n)
{
    return implode("\n", array_slice(cn_lines(cn_paths()['log']), -$n));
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
        cn_dashboard_touch();          // working here keeps the dashboard login alive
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
// sms_conf.xml: reading and changing it

function cn_xd($s)
{
    return html_entity_decode($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function cn_xe($s)
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

// child elements of an XML fragment: name => array(value, attributes)
function cn_xml_children($frag)
{
    $r = array();
    preg_match_all('#<([A-Za-z0-9_]+)((?:\s+[A-Za-z0-9_:-]+\s*=\s*"[^"]*")*)\s*(?:/>|>(.*?)</\1\s*>)#s', $frag, $m, PREG_SET_ORDER);
    foreach ($m as $e) {
        $attrs = array();
        preg_match_all('#([A-Za-z0-9_:-]+)\s*=\s*"([^"]*)"#', $e[2], $a, PREG_SET_ORDER);
        foreach ($a as $x) $attrs[$x[1]] = cn_xd($x[2]);
        $r[$e[1]] = array(isset($e[3]) ? cn_xd($e[3]) : '', $attrs);
    }
    return $r;
}

function cn_xml_wellformed($text)
{
    if (!function_exists('xml_parser_create')) return true;   // no expat in this PHP: rely on the checks below
    $x = xml_parser_create();
    $ok = xml_parse($x, $text, true) === 1;
    xml_parser_free($x);
    return $ok;
}

// Reads sms_conf.xml text: common values, the station items, and the item in use.
function cn_xml_parse($text)
{
    $r = array('common' => array(), 'items' => array(), 'item' => null);
    if (preg_match('#<common\s*>(.*?)</common\s*>#s', $text, $m)) {
        foreach (cn_xml_children($m[1]) as $k => $v) $r['common'][$k] = $v[0];
    }
    if (preg_match('#<station\s*>(.*?)</station\s*>#s', $text, $m)) {
        preg_match_all('#<item((?:\s+[A-Za-z0-9_:-]+\s*=\s*"[^"]*")*)\s*>(.*?)</item\s*>#s', $m[1], $items, PREG_SET_ORDER);
        foreach ($items as $it) {
            $name = preg_match('#item_name\s*=\s*"([^"]*)"#', $it[1], $n) ? cn_xd($n[1]) : '';
            $r['items'][] = array('name' => $name, 'fields' => cn_xml_children($it[2]));
        }
    }
    // the dashboard uses the item named in using_station, else the last one
    $using = isset($r['common']['using_station']) ? $r['common']['using_station'] : '';
    foreach ($r['items'] as $it) {
        if ($it['name'] === $using) $r['item'] = $it;
    }
    if ($r['item'] === null && $using === '' && $r['items']) $r['item'] = $r['items'][count($r['items']) - 1];
    return $r;
}

function cn_field($item, $name)
{
    return ($item !== null && isset($item['fields'][$name])) ? $item['fields'][$name][0] : '';
}

// url_arg string "a=1&b=2&text=" -> array('a' => '1', 'b' => '2', 'text' => '')
function cn_args_map($args)
{
    $r = array();
    foreach (explode('&', $args) as $pair) {
        if ($pair === '') continue;
        $kv = explode('=', $pair, 2);
        $r[$kv[0]] = isset($kv[1]) ? $kv[1] : '';
    }
    return $r;
}

function cn_tg_args($chat, $silent)
{
    return 'chat_id=' . $chat . '&' . ($silent ? 'disable_notification=true&' : '') . 'text=';
}

// The built-in SMS settings, as the dashboard's SMS form has them (an empty parameter name = field not used)
function cn_sms_defaults()
{
    return array('name' => 'SMS provider', 'url' => 'https://api.smsprovider.com', 'space' => '',
        'phone_arg' => 'to', 'phone1' => '', 'phone2' => '', 'user_arg' => 'user', 'user' => '',
        'pass_arg' => 'password', 'pass' => '',
        'others' => array(array('arg' => 'api_id', 'val' => ''), array('arg' => '', 'val' => ''), array('arg' => '', 'val' => '')),
        'text_arg' => 'text');
}

function cn_defaults()
{
    return array(
        'mode' => 'sms',
        'enabled' => true,
        'sms' => cn_sms_defaults(),
        'telegram' => array('token' => '', 'chat1' => '', 'chat2' => '', 'silent' => false),
        'custom' => array('url' => '', 'args1' => '', 'args2' => '', 'space' => '%20'),
    );
}

function cn_arg_name($item, $field)
{
    return ($item !== null && isset($item['fields'][$field][1]['arg_name'])) ? $item['fields'][$field][1]['arg_name'] : '';
}

// a station item -> the built-in SMS settings (the country code is joined to the number, as the dashboard sends it)
function cn_sms_from_item($item)
{
    $s = cn_sms_defaults();
    $s['name'] = $item['name'];
    $s['url'] = trim(cn_field($item, 'url'));
    $sp = cn_field($item, 'special_char');
    $s['space'] = $sp === ' ' ? '' : $sp;
    $s['phone_arg'] = cn_arg_name($item, 'phone_number1');
    $s['phone1'] = trim(cn_field($item, 'country_code1') . cn_field($item, 'phone_number1'));
    $s['phone2'] = trim(cn_field($item, 'country_code2') . cn_field($item, 'phone_number2'));
    $s['user_arg'] = cn_arg_name($item, 'username');
    $s['user'] = $s['user_arg'] !== '' ? cn_field($item, 'username') : '';
    $s['pass_arg'] = cn_arg_name($item, 'password');
    $s['pass'] = $s['pass_arg'] !== '' ? cn_field($item, 'password') : '';
    $s['others'] = array();
    for ($i = 1; $i < 10; $i++) {                         // like the dashboard: up to the first other<N> without a name
        $a = cn_arg_name($item, 'other' . $i);
        if ($a === '') break;
        $s['others'][] = array('arg' => $a, 'val' => cn_field($item, 'other' . $i));
    }
    while (count($s['others']) < 3) $s['others'][] = array('arg' => '', 'val' => '');
    $s['text_arg'] = cn_arg_name($item, 'text');
    return $s;
}

// What the NAS's SMS settings say now, as the page's settings.
function cn_state()
{
    $p = cn_paths();
    $st = array('file' => false, 'config_file' => false, 'in_sync' => false, 'provider' => '', 'provider_host' => '',
        'sms_from' => 'example', 'settings' => cn_defaults());
    $text = @file_get_contents($p['etc']);
    $cfg = @file_get_contents($p['config']);
    $st['config_file'] = $cfg !== false;
    $s = &$st['settings'];
    $before = @file_get_contents($p['backup']);
    if ($before !== false) {
        $b = cn_xml_parse($before);
        if ($b['item'] !== null) { $s['sms'] = cn_sms_from_item($b['item']); $st['sms_from'] = 'copy'; }
    }
    if ($text === false) return $st;
    $st['file'] = true;
    $st['in_sync'] = $cfg !== false && trim($cfg) === trim($text);
    $x = cn_xml_parse($text);
    $s['enabled'] = isset($x['common']['sms_enable']) && trim($x['common']['sms_enable']) === '1';
    $item = $x['item'];
    $args1 = isset($x['common']['url_arg1']) ? $x['common']['url_arg1'] : '';
    $args2 = isset($x['common']['url_arg2']) ? $x['common']['url_arg2'] : '';
    $url = trim(cn_field($item, 'url'));
    if ($item !== null && preg_match('#^https://api\.telegram\.org/bot([^/\s]+)/sendMessage$#', $url, $m)) {
        $a1 = cn_args_map($args1);
        $a2 = cn_args_map($args2);
        $s['mode'] = 'telegram';
        $s['telegram'] = array('token' => $m[1], 'chat1' => isset($a1['chat_id']) ? $a1['chat_id'] : '',
            'chat2' => isset($a2['chat_id']) ? $a2['chat_id'] : '',
            'silent' => isset($a1['disable_notification']) && $a1['disable_notification'] === 'true');
    } elseif ($item !== null && $item['name'] === CN_CU_ITEM) {
        $s['mode'] = 'custom';
        $s['custom'] = array('url' => $url, 'args1' => $args1, 'args2' => $args2, 'space' => cn_field($item, 'special_char'));
    } else {
        $s['mode'] = 'sms';
        if ($item !== null) {
            $s['sms'] = cn_sms_from_item($item);
            $st['sms_from'] = 'current';
            $st['provider'] = $item['name'];
            if (preg_match('#^https?://([^/:?\s]+)#', $url, $h)) $st['provider_host'] = $h[1];
        }
    }
    return $st;
}

// the dashboard's checks (sms.js sms_check_field), so the dashboard's form accepts what is saved here
function cn_clean_sms($in, &$error)
{
    $s = cn_sms_defaults();
    foreach (array('name', 'url', 'space', 'phone_arg', 'phone1', 'phone2', 'user_arg', 'user', 'pass_arg', 'pass', 'text_arg') as $k) {
        $s[$k] = isset($in[$k]) ? (string)$in[$k] : '';
    }
    foreach (array('name', 'url', 'phone_arg', 'phone1', 'phone2', 'user_arg', 'pass_arg', 'text_arg') as $k) $s[$k] = trim($s[$k]);
    $s['others'] = array();
    $others = isset($in['others']) && is_array($in['others']) ? $in['others'] : array();
    foreach ($others as $o) {
        $a = isset($o['arg']) ? trim((string)$o['arg']) : '';
        $v = isset($o['val']) ? (string)$o['val'] : '';
        if ($a !== '') $s['others'][] = array('arg' => $a, 'val' => $v);
    }
    $fail = function ($m) use (&$error) { $error = 'SMS: ' . $m; return null; };
    if ($s['name'] === '' || strlen($s['name']) > 64 || preg_match('/["<>&\x00-\x1f]/', $s['name'])) return $fail('enter the name of the SMS service provider (up to 64 characters, no " < > &).');
    if ($s['name'] === CN_CU_ITEM || $s['name'] === CN_TG_ITEM) return $fail('"' . $s['name'] . '" is the name this app uses for its own settings - choose another name.');
    if ($s['url'] === '') return $fail('enter the URL.');
    $ok = @preg_match('/^https?:\/\/(([a-zA-Z0-9_-])+(\.)?)*(:\d+)?(\/((\.)?(\?)?=?&?[a-zA-Z0-9_-](\?)?)*)*$/i', $s['url']);
    if ($ok !== 1 || strlen($s['url']) > 480) return $fail('the URL is not in a form the NAS accepts (letters, digits, - _ . / ? = & only).');
    if (strlen($s['space']) > 8 || preg_match('/[\x00-\x1f]/', $s['space'])) return $fail('"Replace space character with" - up to 8 characters.');
    foreach (array('phone_arg' => 'phone number', 'text_arg' => 'message text') as $k => $label) {
        if ($s[$k] === '') return $fail('enter the parameter name for the ' . $label . '.');
    }
    foreach (array_merge(array($s['phone_arg'], $s['text_arg'], $s['user_arg'], $s['pass_arg']), array_map(function ($o) { return $o['arg']; }, $s['others'])) as $a) {
        if ($a !== '' && !preg_match('/^[A-Za-z0-9_.\-\[\]]{1,32}$/', $a)) return $fail('"' . $a . '" is not a parameter name (letters, digits, _ . - [ ]).');
    }
    if (count($s['others']) > 9) return $fail('up to 9 other parameters.');
    foreach (array('phone1', 'phone2') as $k) {
        if ($s[$k] !== '' && !preg_match('/^\d{1,20}$/', $s[$k])) return $fail('the phone number must be digits only, with the country code (e.g. 447700900123).');
    }
    if ($s['phone1'] === '' && $s['phone2'] === '') return $fail('enter a phone number.');
    if ($s['phone1'] === $s['phone2']) return $fail('the two phone numbers are the same.');
    if ($s['user_arg'] !== '' && $s['user'] === '') return $fail('enter the user name (or clear its parameter name if the provider has none).');
    if ($s['pass_arg'] !== '' && $s['pass'] === '') return $fail('enter the password (or clear its parameter name if the provider has none).');
    if ($s['pass_arg'] !== '' && preg_match('/[<>%&.*]/', $s['pass'])) return $fail('the password cannot contain < > % & . * (the NAS refuses them).');
    foreach (array_merge(array($s['user'], $s['pass']), array_map(function ($o) { return $o['val']; }, $s['others'])) as $v) {
        if (strlen($v) > 256 || preg_match('/[\x00-\x1f]/', $v)) return $fail('the values must be one line of up to 256 characters.');
    }
    if ($s['user_arg'] === '') $s['user'] = '';
    if ($s['pass_arg'] === '') $s['pass'] = '';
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
    $s['enabled'] = !empty($in['enabled']);

    if ($mode === 'sms') {
        $s['sms'] = cn_clean_sms(isset($in['sms']) && is_array($in['sms']) ? $in['sms'] : array(), $error);
        if ($s['sms'] === null) return null;
    }

    $t = isset($in['telegram']) && is_array($in['telegram']) ? $in['telegram'] : array();
    foreach (array('token', 'chat1', 'chat2') as $k) $s['telegram'][$k] = isset($t[$k]) ? trim((string)$t[$k]) : '';
    $s['telegram']['silent'] = !empty($t['silent']);
    if ($mode === 'telegram') {
        if (!preg_match('/^\d{5,20}:[A-Za-z0-9_-]{20,100}$/', $s['telegram']['token'])) {
            $error = 'Telegram: the bot token looks like 123456789:AAH... (from @BotFather).';
            return null;
        }
        if ($s['telegram']['chat1'] === '') { $error = 'Telegram: enter the chat ID.'; return null; }
        foreach (array('chat1', 'chat2') as $k) {
            $c = $s['telegram'][$k];
            if ($c !== '' && !preg_match('/^(-?\d{1,20}|@[A-Za-z][A-Za-z0-9_]{3,31})$/', $c)) {
                $error = 'Telegram: "' . $c . '" is not a chat ID (a number like 12345678 or -100..., or @channelname).';
                return null;
            }
        }
        if ($s['telegram']['chat2'] === $s['telegram']['chat1']) $s['telegram']['chat2'] = '';
    }

    $c = isset($in['custom']) && is_array($in['custom']) ? $in['custom'] : array();
    foreach (array('url', 'args1', 'args2', 'space') as $k) $s['custom'][$k] = isset($c[$k]) ? (string)$c[$k] : '';
    $s['custom']['url'] = trim($s['custom']['url']);
    if ($mode === 'custom') {
        if (!preg_match('#^https?://[^\s"<>]+$#i', $s['custom']['url']) || strlen($s['custom']['url']) > 480) {
            $error = 'Custom: the URL must start with http:// or https://, without spaces (up to 480 characters).';
            return null;
        }
        foreach (array('args1' => 'Parameters', 'args2' => 'Parameters for a second recipient') as $k => $label) {
            $v = $s['custom'][$k];
            if (preg_match('/[\x00-\x1f\x7f]/', $v) || strlen($v) > 400) {
                $error = 'Custom: ' . $label . ' - one line of up to 400 characters.';
                return null;
            }
        }
        if ($s['custom']['args1'] === '') { $error = 'Custom: enter the parameters (what comes before the alert text).'; return null; }
        if (!in_array($s['custom']['space'], array('%20', '+', ' '), true)) { $error = 'Custom: choose how spaces are sent.'; return null; }
    }
    return $s;
}

// url_arg1 / url_arg2 exactly as the dashboard builds them (sms.js sms_url_arg): user, password, others,
// phone, text - "name=value" joined with "&"; empty when that phone number is empty.
function cn_sms_args($m)
{
    $r = array();
    foreach (array($m['phone1'], $m['phone2']) as $phone) {
        if ($phone === '') { $r[] = ''; continue; }
        $a = array();
        if ($m['user_arg'] !== '') $a[] = $m['user_arg'] . '=' . $m['user'];
        if ($m['pass_arg'] !== '') $a[] = $m['pass_arg'] . '=' . $m['pass'];
        foreach ($m['others'] as $o) if ($o['arg'] !== '') $a[] = $o['arg'] . '=' . $o['val'];
        $a[] = $m['phone_arg'] . '=' . $phone;
        $a[] = $m['text_arg'] . '=';
        $r[] = implode('&', $a);
    }
    return $r;
}

// The request WD's send_sms makes for these settings: url, the url_arg of each recipient, the space character.
function cn_request($s)
{
    if ($s['mode'] === 'sms') {
        $m = $s['sms'];
        return array('url' => $m['url'], 'args' => array_values(array_filter(cn_sms_args($m), 'strlen')),
            'space' => $m['space'] === '' ? ' ' : $m['space']);
    }
    if ($s['mode'] === 'telegram') {
        $t = $s['telegram'];
        $args = array(cn_tg_args($t['chat1'], $t['silent']));
        if ($t['chat2'] !== '') $args[] = cn_tg_args($t['chat2'], $t['silent']);
        return array('url' => 'https://api.telegram.org/bot' . $t['token'] . '/sendMessage', 'args' => $args, 'space' => '%20');
    }
    $c = $s['custom'];
    $args = array($c['args1']);
    if ($c['args2'] !== '') $args[] = $c['args2'];
    return array('url' => $c['url'], 'args' => $args, 'space' => $c['space']);
}

// The whole file in the built-in SMS format, as the dashboard's own Save writes it. The order of the item's
// elements matters: the dashboard's Save (system_mgr.cgi cgi_sms_modify) writes its values by position -
// url, special_char, country_code1, phone_number1, country_code2, phone_number2, text (left as is), then
// username, password, other1... - so any other order mixes the values up. Empty elements are self-closing.
function cn_sms_xml($m, $enable, $proxy_enable, $proxy_url)
{
    $args = cn_sms_args($m);
    $el = function ($ind, $tag, $arg, $val) {
        $a = $arg !== null && $arg !== '' ? ' arg_name="' . cn_xe($arg) . '"' : '';
        return $ind . '<' . $tag . $a . ($val === '' ? '/>' : '>' . cn_xe($val) . '</' . $tag . '>') . "\n";
    };
    $c = '    ';
    $i = '      ';
    $x = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<smsinfo version=\"0.0\">\n  <common>\n"
        . $el($c, 'sms_enable', null, $enable ? '1' : '0')
        . $el($c, 'station_conunt', null, '1')
        . $el($c, 'using_station', null, $m['name'])
        . $el($c, 'proxy_enable', null, $proxy_enable)
        . $el($c, 'proxy_url', null, $proxy_url)
        . $el($c, 'url_arg1', null, $args[0])
        . $el($c, 'url_arg2', null, $args[1])
        . "  </common>\n  <station>\n"
        . '    <item item_name="' . cn_xe($m['name']) . "\">\n"
        . $el($i, 'url', null, $m['url'])
        . $el($i, 'special_char', null, $m['space'] === '' ? ' ' : $m['space'])
        . $el($i, 'country_code1', null, '')
        . $el($i, 'phone_number1', $m['phone_arg'], $m['phone1'])
        . $el($i, 'country_code2', null, '')
        . $el($i, 'phone_number2', $m['phone_arg'], $m['phone2'])
        . $el($i, 'text', $m['text_arg'], '')
        . $el($i, 'username', $m['user_arg'], $m['user'])
        . $el($i, 'password', $m['pass_arg'], $m['pass']);
    $n = 0;
    foreach ($m['others'] as $o) {
        if ($o['arg'] !== '') $x .= $el($i, 'other' . (++$n), $o['arg'], $o['val']);
    }
    return $x . "    </item>\n  </station>\n</smsinfo>\n";
}

// The station item for Telegram / Custom, laid out like the dashboard writes it (its form needs these elements).
function cn_item_xml($s)
{
    $r = cn_request($s);
    if ($s['mode'] === 'telegram') {
        $name = CN_TG_ITEM; $p1 = $s['telegram']['chat1']; $p2 = $s['telegram']['chat2']; $parg = 'chat_id'; $targ = 'text';
    } else {
        $name = CN_CU_ITEM; $p1 = ''; $p2 = ''; $parg = ''; $targ = '';
    }
    return '    <item item_name="' . cn_xe($name) . "\">\n"
        . '      <url>' . cn_xe($r['url']) . "</url>\n"
        . '      <special_char>' . cn_xe($r['space']) . "</special_char>\n"
        . "      <country_code1></country_code1>\n"
        . '      <phone_number1 arg_name="' . cn_xe($parg) . '">' . cn_xe($p1) . "</phone_number1>\n"
        . "      <country_code2></country_code2>\n"
        . '      <phone_number2 arg_name="' . cn_xe($parg) . '">' . cn_xe($p2) . "</phone_number2>\n"
        . '      <text arg_name="' . cn_xe($targ) . "\"></text>\n"
        . "      <username></username>\n"
        . "      <password></password>\n"
        . "      <other1></other1>\n"
        . "    </item>\n";
}

function cn_xml_template()
{
    return cn_sms_xml(cn_sms_defaults(), false, '0', '');
}

// Sets values in <common> (other entries untouched) and, when $item_xml is given, replaces <station>.
function cn_xml_apply($text, $common, $item_xml)
{
    if (!preg_match('#<common\s*>.*?</common\s*>#s', $text, $m, PREG_OFFSET_CAPTURE)) {
        if (!preg_match('#<smsinfo[^>]*>#', $text, $r, PREG_OFFSET_CAPTURE)) return null;
        $at = $r[0][1] + strlen($r[0][0]);
        $text = substr($text, 0, $at) . "\n  <common>\n  </common>" . substr($text, $at);
        preg_match('#<common\s*>.*?</common\s*>#s', $text, $m, PREG_OFFSET_CAPTURE);
    }
    $block = $m[0][0];
    foreach ($common as $tag => $val) {
        $new = '<' . $tag . '>' . cn_xe($val) . '</' . $tag . '>';
        $re = '#<' . $tag . '\s*/>|<' . $tag . '\s*>.*?</' . $tag . '\s*>#s';
        if (preg_match($re, $block)) {
            $block = preg_replace_callback($re, function () use ($new) { return $new; }, $block, 1);
        } else {
            $block = preg_replace('#(\s*)</common\s*>$#', "\n    " . $new . '$1</common>', $block);
        }
    }
    $text = substr($text, 0, $m[0][1]) . $block . substr($text, $m[0][1] + strlen($m[0][0]));
    if ($item_xml !== null) {
        $station = "<station>\n" . $item_xml . '  </station>';
        if (preg_match('#<station\s*/>|<station\s*>.*?</station\s*>#s', $text)) {
            $text = preg_replace_callback('#<station\s*/>|<station\s*>.*?</station\s*>#s', function () use ($station) { return $station; }, $text, 1);
        } else {
            $text = preg_replace('#</common\s*>#', "</common>\n  " . $station, $text, 1);
        }
    }
    return $text;
}

// The files to write: /etc/sms_conf.xml (used by send_sms) and the copy kept across restarts.
function cn_targets()
{
    $p = cn_paths();
    $t = array();
    foreach (array($p['etc'], $p['config']) as $f) {
        if (!file_exists($f) && !is_dir(dirname($f))) continue;
        $real = file_exists($f) ? realpath($f) : $f;
        if ($real !== false && !in_array($real, $t, true)) $t[] = $real;
    }
    return $t;
}

function cn_describe($s)
{
    if ($s['mode'] === 'telegram') {
        $n = $s['telegram']['chat2'] !== '' ? 2 : 1;
        $d = 'Telegram, ' . $n . ' chat' . ($n > 1 ? 's' : '') . ($s['telegram']['silent'] ? ', silent' : '');
    } elseif ($s['mode'] === 'custom') {
        $d = 'custom service ' . (preg_match('#^https?://([^/:?\s]+)#', $s['custom']['url'], $h) ? $h[1] : '');
    } else {
        $d = 'SMS (built-in) "' . $s['sms']['name'] . '"';
    }
    return $d . ', notification service ' . ($s['enabled'] ? 'on' : 'off');
}

// Saves the settings into sms_conf.xml. Returns true; or false with $error.
function cn_save($s, $user, &$error, &$message)
{
    $p = cn_paths();
    $error = '';
    $message = '';
    $text = @file_get_contents($p['etc']);
    if ($text === false) $text = cn_xml_template();
    $now = cn_state();
    $x = cn_xml_parse($text);

    if ($s['mode'] === 'sms') {
        $new = cn_sms_xml($s['sms'], $s['enabled'],
            isset($x['common']['proxy_enable']) && $x['common']['proxy_enable'] !== '' ? $x['common']['proxy_enable'] : '0',
            isset($x['common']['proxy_url']) ? $x['common']['proxy_url'] : '');
    } else {
        // keep the built-in SMS settings when Telegram / Custom first replaces them
        if ($now['settings']['mode'] === 'sms' && $now['provider'] !== '') {
            if (!is_dir($p['data']) && !@mkdir($p['data'], 0700, true)) { $error = 'Cannot create ' . $p['data']; return false; }
            @chmod($p['data'], 0700);
            if (!cn_write_file($p['backup'], $text, 0600)) { $error = 'Cannot keep a copy of the SMS settings in ' . $p['data']; return false; }
            cn_log('kept a copy of the SMS (built-in) settings "' . $now['provider'] . '"');
        }
        $r = cn_request($s);
        $new = cn_xml_apply($text, array(
            'sms_enable' => $s['enabled'] ? '1' : '0',
            'using_station' => $s['mode'] === 'telegram' ? CN_TG_ITEM : CN_CU_ITEM,
            'url_arg1' => $r['args'][0],
            'url_arg2' => isset($r['args'][1]) ? $r['args'][1] : '',
        ), cn_item_xml($s));
    }
    $bad = 'The SMS settings file on the NAS has an unexpected layout - nothing was changed.';
    if ($new === null || !cn_xml_wellformed($new)) { $error = $bad; return false; }
    $chk = cn_xml_parse($new);
    if ($chk['item'] === null || cn_field($chk['item'], 'url') !== cn_request($s)['url']) { $error = $bad; return false; }
    $written = array();
    foreach (cn_targets() as $f) {
        if (!cn_write_file($f, $new)) {
            $error = 'Could not write ' . $f . ($written ? ' (' . implode(', ', $written) . ' was written)' : '') . '.';
            return false;
        }
        $written[] = $f;
    }
    $after = cn_state();
    cn_log(($user !== '' ? $user . ': ' : '') . 'saved ' . cn_describe($after['settings']));
    $how = array('sms' => 'by SMS (built-in), provider "' . $s['sms']['name'] . '"', 'telegram' => 'to Telegram', 'custom' => 'to your custom service');
    $message = 'Saved. NAS alerts are sent ' . $how[$after['settings']['mode']] . '.'
        . ($s['enabled'] ? '' : ' The notification service is off, so nothing is sent until you switch it on.');
    return true;
}

// ---------------------------------------------------------------------------------------------
// Sending tests

function cn_netbios()
{
    $t = cn_test_env('CN_NETBIOS');
    if ($t !== false) return $t;
    $h = gethostname();
    return $h ? $h : 'MyCloud';
}

// The alert text as WD's send_sms sends it: '<message>\nYour <NAS name>', each run of spaces -> $space.
function cn_wd_text($message, $space)
{
    $s = $message . "\nYour " . cn_netbios();
    if ($space !== '' && strpos($s, ' ') !== false) $s = implode($space, preg_split('/ +/', $s, -1, PREG_SPLIT_NO_EMPTY));
    return $s;
}

function cn_env()
{
    $e = array('PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin', 'LANG' => 'C.UTF-8', 'HOME' => '/tmp');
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

function cn_api_url($url)
{
    $t = cn_test_env('CN_TELEGRAM_API');
    if ($t !== false && strpos($url, 'https://api.telegram.org/') === 0) return rtrim($t, '/') . substr($url, 24);
    return $url;
}

// curl with its URL in a private config file, so a token in the URL is not shown in the process list.
// $body null = GET. Returns the HTTP code (0 = no connection); reply in $reply, curl's error in $err.
function cn_http($url, $body, &$reply, &$err)
{
    $p = cn_paths();
    $reply = '';
    $err = '';
    if (!is_dir($p['run'])) @mkdir($p['run'], 0700, true);
    $id = $p['run'] . '/req' . getmypid() . '_' . mt_rand();
    $q = function ($v) { return '"' . str_replace(array('\\', '"'), array('\\\\', '\\"'), $v) . '"'; };
    $conf = 'url = ' . $q(cn_api_url($url)) . "\n";
    if ($body !== null) {
        cn_write_file($id . '.body', $body, 0600);
        $conf .= 'data-binary = ' . $q('@' . $id . '.body') . "\n";    // a form POST, like send_sms
    }
    cn_write_file($id . '.conf', $conf, 0600);
    $out = '';
    $rc = cn_run(array('curl', '-sS', '-m', '25', '-K', $id . '.conf', '-o', $id . '.reply', '-w', '%{http_code}'), $out, 40);
    $reply = (string)@file_get_contents($id . '.reply');
    foreach (array('.conf', '.body', '.reply') as $x) @unlink($id . $x);
    $code = preg_match('/(\d{3})\s*$/', $out, $m) ? (int)$m[1] : 0;
    if ($rc !== 0) $err = trim(preg_replace('/\d{3}\s*$/', '', $out));
    return $rc === 0 ? $code : 0;
}

// Sends a test message with the settings given (not saved), the way send_sms would, and checks the reply.
// Returns true when every recipient got it; one line per recipient in $lines.
function cn_test($s, &$lines)
{
    $lines = array();
    $r = cn_request($s);
    $text = cn_wd_text('This is a test from ' . CN_NAME . '.', $r['space']);
    $all = true;
    foreach ($r['args'] as $i => $args) {
        if ($s['mode'] === 'telegram') $who = 'Chat ' . ($i ? $s['telegram']['chat2'] : $s['telegram']['chat1']);
        elseif ($s['mode'] === 'sms') $who = 'Phone ' . (preg_match('/(?:^|&)' . preg_quote($s['sms']['phone_arg'], '/') . '=(\d+)/', $args, $ph) ? $ph[1] : ($i + 1));
        else $who = 'Recipient ' . ($i + 1);
        $reply = '';
        $err = '';
        $code = cn_http($r['url'], $args . $text, $reply, $err);
        $j = json_decode($reply, true);
        $ok = $code >= 200 && $code < 300 && ($s['mode'] !== 'telegram' || (is_array($j) && !empty($j['ok'])));
        if ($ok) {
            $lines[] = $who . ': sent (HTTP ' . $code . ').';
        } else {
            $all = false;
            if ($code === 0) $why = 'no connection - ' . ($err !== '' ? $err : 'curl failed');
            elseif (is_array($j) && isset($j['description'])) $why = 'HTTP ' . $code . ': ' . $j['description'];
            else $why = 'HTTP ' . $code . ($reply !== '' ? ': ' . substr(preg_replace('/\s+/', ' ', strip_tags($reply)), 0, 160) : '');
            foreach (array($s['telegram']['token'], $s['sms']['pass']) as $secret) if ($secret !== '') $why = str_replace($secret, '***', $why);
            $lines[] = $who . ': not sent - ' . $why;
        }
    }
    cn_log('test ' . cn_describe($s) . ': ' . ($all ? 'sent' : 'failed'));
    return $all;
}

// Runs WD's own sender with the saved settings, exactly as for an alert (send_sms --using_station -t).
function cn_nas_test(&$message)
{
    $st = cn_state();
    if (!$st['file']) { $message = 'There are no SMS settings on the NAS yet - save first.'; return false; }
    if (!$st['settings']['enabled']) { $message = 'The notification service is switched off (in the saved settings), so the NAS sends nothing.'; return false; }
    $out = '';
    $rc = cn_run(array('sh', '-c', 'send_sms --using_station -t'), $out, 60);
    cn_log('NAS test (send_sms --using_station -t) with ' . cn_describe($st['settings']) . ($rc === 0 ? '' : ': exit code ' . $rc));
    if ($rc === 127 || stripos($out, 'not found') !== false) { $message = 'send_sms was not found on the NAS.'; return false; }
    $message = 'The NAS\'s own sender sent its test message ("This is a SMS test.") with the saved settings. '
        . 'It does not report whether it arrived - check ' . ($st['settings']['mode'] === 'telegram' ? 'Telegram' : 'the recipient') . '.';
    return true;
}

// Chats the bot has seen (Telegram getUpdates): id, type, name
function cn_tg_chats($token, &$error)
{
    $error = '';
    if (!preg_match('/^\d{5,20}:[A-Za-z0-9_-]{20,100}$/', $token)) { $error = 'Enter the bot token first.'; return null; }
    $reply = '';
    $err = '';
    $code = cn_http('https://api.telegram.org/bot' . $token . '/getUpdates', null, $reply, $err);
    $j = json_decode($reply, true);
    if ($code === 0 || !is_array($j)) { $error = 'Telegram did not answer' . ($err !== '' ? ': ' . str_replace($token, '***', $err) : '.'); return null; }
    if (empty($j['ok'])) {
        $error = 'Telegram: ' . (isset($j['description']) ? $j['description'] : 'error') . ($code === 401 ? ' (wrong token)' : '');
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

function cn_status()
{
    $st = cn_state();
    $st['host'] = cn_netbios();
    $st['log'] = cn_log_tail(60);
    $st['version'] = CN_VERSION;
    return $st;
}

// The dashboard's login is a PHP session; its file only gets a new time when the dashboard itself asks the NAS
// something, so while only this app is used it could look idle. Opening and closing it (no change) gives it
// the time of now again, at most once a minute.
function cn_dashboard_touch()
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
