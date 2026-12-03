#!/usr/bin/env bash
# Tests of the page's functions (web/lib.php) against a fake root folder holding the NAS's SMS settings
# (etc/sms_conf.xml, usr/local/config/sms_conf.xml), with a local HTTP server standing in for Telegram.
#
# With WD_SEND_SMS set, WD's own send_sms (the ARM program from the NAS, e.g. run under qemu) also reads
# the settings the app writes, and its requests are compared with what the app expects it to send. That
# send_sms always reads /etc/sms_conf.xml, so this part needs root and a machine without that file.
#
# Needs: bash, php (CLI), python3, curl.   Usage: [WD_SEND_SMS=/path/to/wrapper] ./test/test.sh
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
APP="$HERE/src/customnotify"
T=$(mktemp -d)
PORT=$((20000 + RANDOM % 20000))
FAILS=0
cleanup() { [ -n "${SRV:-}" ] && kill "$SRV" 2>/dev/null; [ -n "${WD_ETC:-}" ] && rm -f /etc/sms_conf.xml; rm -rf "$T"; }
trap cleanup EXIT

cat > "$T/srv.py" <<'EOF'
import http.server, json, sys
class H(http.server.BaseHTTPRequestHandler):
    def _do(self):
        n = int(self.headers.get('Content-Length') or 0)
        body = self.rfile.read(n).decode('utf-8', 'replace') if n else ''
        with open(sys.argv[2], 'a') as f:
            f.write(json.dumps({'method': self.command, 'path': self.path, 'ctype': self.headers.get('Content-Type'), 'body': body}) + '\n')
        if '/getUpdates' in self.path:
            code, out = 200, {"ok": True, "result": [
                {"update_id": 1, "message": {"chat": {"id": 12345, "type": "private", "first_name": "Me"}, "text": "/start"}},
                {"update_id": 2, "channel_post": {"chat": {"id": -1001234567890, "type": "channel", "title": "NAS alerts"}, "text": "x"}}]}
        elif 'chat_id=404' in body:
            code, out = 400, {"ok": False, "error_code": 400, "description": "Bad Request: chat not found"}
        elif '/fail' in self.path:
            code, out = 500, {"error": "server error"}
        else:
            code, out = 200, {"ok": True}
        self.send_response(code); self.send_header('Content-Type', 'application/json'); self.end_headers()
        self.wfile.write(json.dumps(out).encode())
    do_GET = do_POST = _do
    def log_message(self, *a): pass
http.server.ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), H).serve_forever()
EOF
python3 "$T/srv.py" "$PORT" "$T/req.log" & SRV=$!
sleep 1

# --- a fake NAS: SMS settings as the dashboard leaves them for an SMS provider ----------------------------
ROOT="$T/root"
mkdir -p "$ROOT/etc" "$ROOT/usr/local/config" "$T/np/custom"
cat > "$ROOT/etc/sms_conf.xml" <<'EOF'
<?xml version="1.0" encoding="UTF-8"?>
<smsinfo>
  <common>
    <sms_enable>1</sms_enable>
    <using_station>Clickatell</using_station>
    <url_arg1>user=SECRETUSER&amp;password=SECRETPW&amp;api_id=123&amp;to=447700900123&amp;text=</url_arg1>
    <url_arg2/>
    <proxy_enable>0</proxy_enable>
    <proxy_url></proxy_url>
  </common>
  <station>
    <item item_name="Clickatell">
      <url>https://api.clickatell.com/http/sendmsg</url>
      <special_char>+</special_char>
      <country_code1>44</country_code1>
      <phone_number1 arg_name="to">7700900123</phone_number1>
      <country_code2></country_code2>
      <phone_number2 arg_name="to"></phone_number2>
      <text arg_name="text"></text>
      <username arg_name="user">SECRETUSER</username>
      <password arg_name="password">SECRETPW</password>
      <other1 arg_name="api_id">123</other1>
    </item>
  </station>
</smsinfo>
EOF
cp "$ROOT/etc/sms_conf.xml" "$ROOT/usr/local/config/sms_conf.xml"
cp "$ROOT/etc/sms_conf.xml" "$T/original.xml"

# fake send_sms for "Send a test through the NAS" (records its arguments)
mkdir -p "$T/bin"
printf '#!/bin/sh\necho "$*" >> %s\n' "$T/sendsms.log" > "$T/bin/send_sms"; chmod 755 "$T/bin/send_sms"
for a in sh curl; do ln -s "$(command -v $a)" "$T/bin/$a"; done

export APP T PORT CN_ROOT="$ROOT" CN_NAS_PROG="$T/np" CN_TELEGRAM_API="http://127.0.0.1:$PORT" CN_NETBIOS="MyCloudEX2Ultra" CN_PATH="$T/bin"
cat > "$T/t.php" <<'EOF'
<?php
require getenv('APP') . '/web/lib.php';
$fails = 0;
function ok($c, $what) { global $fails; echo ($c ? "  ok    " : "  FAIL  ") . $what . "\n"; if (!$c) $fails++; }
function req() { $r = array(); foreach (@file(getenv('T') . '/req.log') ?: array() as $l) $r[] = json_decode($l, true); return $r; }
function reset_req() { @file_put_contents(getenv('T') . '/req.log', ''); }
$P = cn_paths();
$etc = $P['etc'];
$cfg = $P['config'];
$e = ''; $msg = '';
$TOKEN = '123456789:AAHabcdefghijklmnopqrstuvwxyz012345';

echo "the built-in SMS format\n";
$wdTemplate = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<smsinfo version="0.0">
  <common>
    <sms_enable>1</sms_enable>
    <station_conunt>1</station_conunt>
    <using_station>SMS provider</using_station>
    <proxy_enable>0</proxy_enable>
    <proxy_url/>
    <url_arg1/>
    <url_arg2/>
  </common>
  <station>
    <item item_name="SMS provider">
      <url>https://api.smsprovider.com</url>
      <special_char> </special_char>
      <country_code1/>
      <phone_number1 arg_name="to"/>
      <country_code2/>
      <phone_number2 arg_name="to"/>
      <text arg_name="text"/>
      <username arg_name="user"/>
      <password arg_name="password"/>
      <other1 arg_name="api_id"/>
    </item>
  </station>
</smsinfo>

XML;
ok(cn_sms_xml(cn_sms_defaults(), true, '0', '') === $wdTemplate, 'the default settings: the dashboard\'s format and order');

echo "the dashboard's own Save (system_mgr.cgi cgi_sms_modify, as seen on the NAS)\n";
// It writes the form's values into the station item by position: url, special_char, country code 1, phone 1,
// country code 2, phone 2, (text left as is), then the extra rows (user name, password, others) in order.
// Empty elements come out self-closing.
function wd_form_save($text, $f)
{
    $text = preg_replace_callback('#<item item_name="[^"]*">(.*?)</item>#s', function ($it) use ($f) {
        preg_match_all('#<([A-Za-z0-9_]+)((?:\s+[a-z_]+="[^"]*")*)\s*(?:/>|>(.*?)</\1>)#s', $it[1], $m, PREG_SET_ORDER);
        $vals = array_merge(array($f['url'], $f['space'], $f['cc1'], $f['phone1'], $f['cc2'], $f['phone2'], null), $f['data']);
        $out = '<item item_name="' . $f['name'] . "\">\n";
        foreach ($m as $k => $e) {
            $v = array_key_exists($k, $vals) && $vals[$k] !== null ? $vals[$k] : (isset($e[3]) ? $e[3] : '');
            $out .= '      <' . $e[1] . $e[2] . ($v === '' ? '/>' : '>' . $v . '</' . $e[1] . '>') . "\n";
        }
        return $out . '    </item>';
    }, $text);
    foreach (array('using_station' => $f['name'], 'url_arg1' => $f['arg1'], 'url_arg2' => $f['arg2']) as $tag => $v) {
        $text = preg_replace('#<' . $tag . '\s*/>|<' . $tag . '>.*?</' . $tag . '>#s', $v === '' ? '<' . $tag . '/>' : '<' . $tag . '>' . $v . '</' . $tag . '>', $text);
    }
    return $text;
}
$form = array('name' => 'Clickatel-FORM', 'url' => 'https://api.clickatell.com/http/sendmsg', 'space' => ' ', 'cc1' => '', 'phone1' => 'PHONE_NUMBER1',
    'cc2' => '', 'phone2' => '', 'data' => array('USERNAME', 'PASSWORD', 'API_ID'),
    'arg1' => 'user=USERNAME&amp;password=PASSWORD&amp;api_id=API_ID&amp;to=PHONE_NUMBER1&amp;text=', 'arg2' => '');
$oldApp = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<smsinfo version="0.0">
  <common>
    <sms_enable>1</sms_enable>
    <station_conunt>1</station_conunt>
    <using_station>Clickatel-APP</using_station>
    <proxy_enable>0</proxy_enable>
    <proxy_url/>
    <url_arg1>user=USERNAME&amp;password=PASSWORD&amp;api_id=API_ID&amp;to=PHONE_NUMBER1&amp;text=</url_arg1>
    <url_arg2></url_arg2>
  </common>
  <station>
    <item item_name="Clickatel-APP">
      <url>https://api.clickatell.com/http/sendmsg</url>
      <special_char> </special_char>
      <username arg_name="user">USERNAME</username>
      <password arg_name="password">PASSWORD</password>
      <other1 arg_name="api_id">API_ID</other1>
      <country_code1/>
      <phone_number1 arg_name="to">PHONE_NUMBER1</phone_number1>
      <country_code2/>
      <phone_number2 arg_name="to"></phone_number2>
      <text arg_name="text"/>
    </item>
  </station>
</smsinfo>
XML;
$seenOnNas = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<smsinfo version="0.0">
  <common>
    <sms_enable>1</sms_enable>
    <station_conunt>1</station_conunt>
    <using_station>Clickatel-FORM</using_station>
    <proxy_enable>0</proxy_enable>
    <proxy_url/>
    <url_arg1>user=USERNAME&amp;password=PASSWORD&amp;api_id=API_ID&amp;to=PHONE_NUMBER1&amp;text=</url_arg1>
    <url_arg2/>
  </common>
  <station>
    <item item_name="Clickatel-FORM">
      <url>https://api.clickatell.com/http/sendmsg</url>
      <special_char> </special_char>
      <username arg_name="user"/>
      <password arg_name="password">PHONE_NUMBER1</password>
      <other1 arg_name="api_id"/>
      <country_code1/>
      <phone_number1 arg_name="to">PHONE_NUMBER1</phone_number1>
      <country_code2>USERNAME</country_code2>
      <phone_number2 arg_name="to">PASSWORD</phone_number2>
      <text arg_name="text">API_ID</text>
    </item>
  </station>
</smsinfo>
XML;
ok(wd_form_save($oldApp, $form) === $seenOnNas, 'the model of the dashboard\'s Save reproduces the mixed-up file seen on the NAS');
$s = cn_clean(array('mode' => 'sms', 'enabled' => true, 'sms' => array('name' => 'Clickatel-FORM', 'url' => 'https://api.clickatell.com/http/sendmsg',
    'space' => '', 'phone_arg' => 'to', 'phone1' => '447700900123', 'phone2' => '', 'user_arg' => 'user', 'user' => 'USERNAME',
    'pass_arg' => 'password', 'pass' => 'PASSWORD', 'others' => array(array('arg' => 'api_id', 'val' => 'API_ID')), 'text_arg' => 'text')), $e);
$appFile = cn_sms_xml($s['sms'], true, '0', '');
$form2 = array_merge($form, array('phone1' => '447700900123', 'arg1' => 'user=USERNAME&amp;password=PASSWORD&amp;api_id=API_ID&amp;to=447700900123&amp;text='));
ok(wd_form_save($appFile, $form2) === $appFile, 'the dashboard\'s Save over the app\'s file changes nothing (same values, same layout)');
$two = cn_clean(array_replace_recursive(array('mode' => 'sms', 'enabled' => true, 'sms' => $s['sms']), array('sms' => array('phone2' => '447700900456', 'others' => array(array('arg' => 'api_id', 'val' => '7'), array('arg' => 'from', 'val' => 'NAS'))))), $e);
$appFile = cn_sms_xml($two['sms'], true, '0', '');
$a = cn_sms_args($two['sms']);
$form3 = array_merge($form, array('phone1' => '447700900123', 'phone2' => '447700900456', 'data' => array('USERNAME', 'PASSWORD', '7', 'NAS'),
    'arg1' => str_replace('&', '&amp;', $a[0]), 'arg2' => str_replace('&', '&amp;', $a[1])));
ok(wd_form_save($appFile, $form3) === $appFile, '... also with two phones and two "Other" fields');

echo "reading the NAS's settings\n";
$st = cn_state();
$m = $st['settings']['sms'];
ok($st['settings']['mode'] === 'sms' && $st['provider'] === 'Clickatell' && $st['provider_host'] === 'api.clickatell.com' && $st['sms_from'] === 'current', 'SMS (built-in) recognised');
ok($st['settings']['enabled'] && $st['in_sync'], 'notification service on, both files the same');
ok($m['name'] === 'Clickatell' && $m['url'] === 'https://api.clickatell.com/http/sendmsg' && $m['space'] === '+', 'provider, URL, space');
ok($m['phone_arg'] === 'to' && $m['phone1'] === '447700900123' && $m['phone2'] === '', 'phone with its country code: ' . $m['phone1']);
ok($m['user_arg'] === 'user' && $m['user'] === 'SECRETUSER' && $m['pass_arg'] === 'password' && $m['pass'] === 'SECRETPW', 'user name and password');
ok($m['others'][0] === array('arg' => 'api_id', 'val' => '123') && $m['others'][1]['arg'] === '' && $m['text_arg'] === 'text', 'other parameter and text');

echo "checking settings\n";
$smsIn = array('mode' => 'sms', 'enabled' => true, 'sms' => array('name' => 'MySMS', 'url' => 'https://api.mysms.example/send', 'space' => '',
    'phone_arg' => 'to', 'phone1' => '447700900123', 'phone2' => '447700900456', 'user_arg' => 'user', 'user' => 'me',
    'pass_arg' => 'password', 'pass' => 'S3cret-pw', 'others' => array(array('arg' => 'api_id', 'val' => '99'), array('arg' => '', 'val' => 'x'), array('arg' => 'from', 'val' => 'NAS')),
    'text_arg' => 'text'));
ok(cn_clean($smsIn, $e) !== null, 'SMS settings accepted ' . $e);
$bad = function ($change, $what) use ($smsIn) {
    $e = '';
    ok(cn_clean(array_replace_recursive($smsIn, array('sms' => $change)), $e) === null, $what . ' refused: ' . $e);
};
$bad(array('phone1' => '-1001234'), 'negative phone number');
$bad(array('phone1' => '', 'phone2' => ''), 'no phone number');
$bad(array('phone2' => '447700900123'), 'the same phone twice');
$bad(array('user' => ''), 'missing user name');
$bad(array('pass' => ''), 'missing password');
$bad(array('pass' => 'a.b'), 'password with "."');
$bad(array('url' => 'https://api.mysms.example/send?x=a b'), 'URL the dashboard would refuse');
$bad(array('name' => 'Custom'), 'the name "Custom"');
$bad(array('phone_arg' => ''), 'no phone parameter name');
$bad(array('others' => array(array('arg' => 'a b', 'val' => '1'))), 'bad parameter name');
$s = cn_clean(array_replace_recursive($smsIn, array('sms' => array('user_arg' => '', 'pass_arg' => '', 'user' => 'ignored', 'pass' => ''))), $e);
ok($s !== null && $s['sms']['user'] === '' && $s['sms']['pass'] === '', 'no user/password parameter: not needed');
$tg = array('mode' => 'telegram', 'enabled' => true, 'telegram' => array('token' => $TOKEN, 'chat1' => '-1001234567890', 'chat2' => '', 'silent' => false));
ok(cn_clean($tg, $e) !== null, 'Telegram settings accepted');
ok(cn_clean(array_replace_recursive($tg, array('telegram' => array('token' => 'nope'))), $e) === null && strpos($e, 'token') !== false, 'bad token refused');
ok(cn_clean(array_replace_recursive($tg, array('telegram' => array('chat1' => '12&text=x'))), $e) === null, 'bad chat ID refused (no extra parameters)');
ok(cn_clean(array_replace_recursive($tg, array('telegram' => array('chat1' => ''))), $e) === null, 'chat ID required');
$cu = array('mode' => 'custom', 'enabled' => true, 'custom' => array('url' => 'https://push.example/message?token=AbC', 'args1' => 'title=NAS&message=', 'args2' => '', 'space' => '%20'));
ok(cn_clean($cu, $e) !== null, 'custom settings accepted');
ok(cn_clean(array_replace_recursive($cu, array('custom' => array('url' => 'file:///etc/passwd'))), $e) === null, 'non-http URL refused');
ok(cn_clean(array_replace_recursive($cu, array('custom' => array('url' => 'https://x/<b>'))), $e) === null, 'URL with < refused');
ok(cn_clean(array_replace_recursive($cu, array('custom' => array('args1' => "a=1\nb="))), $e) === null, 'line break in parameters refused');
ok(cn_clean(array_replace_recursive($cu, array('custom' => array('space' => 'x'))), $e) === null, 'unknown space character refused');

echo "saving SMS (built-in)\n";
$s = cn_clean($smsIn, $e);
ok(cn_save($s, 'yonevelt', $e, $msg), 'saved: ' . $msg . $e);
$x = file_get_contents($etc);
ok($x === file_get_contents($cfg) && cn_xml_wellformed($x), 'both files written, the same, well-formed');
$p = cn_xml_parse($x);
ok($p['common']['url_arg1'] === 'user=me&password=S3cret-pw&api_id=99&from=NAS&to=447700900123&text=', 'url_arg1 built like the dashboard: ' . $p['common']['url_arg1']);
ok($p['common']['url_arg2'] === 'user=me&password=S3cret-pw&api_id=99&from=NAS&to=447700900456&text=', 'url_arg2 for the second phone');
ok(strpos($x, '<smsinfo version="0.0">') !== false && strpos($x, '<station_conunt>1</station_conunt>') !== false && strpos($x, '<special_char> </special_char>') !== false
    && strpos($x, '<other1 arg_name="api_id">99</other1>') !== false && strpos($x, '<other2 arg_name="from">NAS</other2>') !== false
    && strpos($x, '<text arg_name="text"/>') !== false && strpos($x, '&amp;') !== false, 'the dashboard\'s layout; unnamed "Other" left out');
$rb = cn_state()['settings']['sms'];
$rb['others'] = array_values(array_filter($rb['others'], function ($o) { return $o['arg'] !== ''; }));
ok($rb === $s['sms'] && cn_state()['sms_from'] === 'current', 'reads back the same');
$one = cn_clean(array_replace_recursive($smsIn, array('sms' => array('phone1' => '', 'phone2' => '447700900456'))), $e);
cn_save($one, '', $e, $msg);
$p = cn_xml_parse(file_get_contents($etc));
ok($p['common']['url_arg1'] === '' && strpos($p['common']['url_arg2'], 'to=447700900456&text=') !== false, 'only phone 2: url_arg1 empty, like the dashboard');
file_put_contents($etc, file_get_contents(getenv('T') . '/original.xml')); copy($etc, $cfg);

echo "saving Telegram\n";
$s = cn_clean(array_replace_recursive($tg, array('telegram' => array('chat2' => '12345678', 'silent' => true))), $e);
ok(cn_save($s, 'yonevelt', $e, $msg), 'saved: ' . $msg . $e);
$x = file_get_contents($etc);
ok($x === file_get_contents($cfg), 'both files written, the same');
ok(cn_xml_wellformed($x), 'well-formed XML');
$p = cn_xml_parse($x);
ok($p['common']['using_station'] === 'Telegram' && $p['item']['name'] === 'Telegram', 'station "Telegram" in use');
ok(cn_field($p['item'], 'url') === 'https://api.telegram.org/bot' . $TOKEN . '/sendMessage', 'URL with the token');
ok($p['common']['url_arg1'] === 'chat_id=-1001234567890&disable_notification=true&text=', 'url_arg1: ' . $p['common']['url_arg1']);
ok($p['common']['url_arg2'] === 'chat_id=12345678&disable_notification=true&text=', 'url_arg2: second chat');
ok(strpos($x, '<url_arg1>chat_id=-1001234567890&amp;disable_notification=true&amp;text=</url_arg1>') !== false, '& written as &amp;');
ok(cn_field($p['item'], 'special_char') === '%20' && $p['item']['fields']['phone_number1'][1]['arg_name'] === 'chat_id'
    && $p['item']['fields']['text'][1]['arg_name'] === 'text', 'item laid out like the working example');
ok($p['common']['proxy_enable'] === '0' && array_key_exists('proxy_url', $p['common']), 'other entries kept');
ok(count($p['items']) === 1 && strpos($x, 'SECRET') === false, 'SMS provider replaced');
ok(file_exists($P['backup']) && file_get_contents($P['backup']) === file_get_contents(getenv('T') . '/original.xml'), 'copy of the SMS settings kept');
ok((fileperms($P['backup']) & 0777) === 0600 && (fileperms($P['data']) & 0777) === 0700, 'the copy is private (600, folder 700)');
$st = cn_state();
ok($st['settings']['mode'] === 'telegram' && $st['settings']['telegram']['chat2'] === '12345678' && $st['settings']['telegram']['silent'], 'read back as Telegram');
ok($st['sms_from'] === 'copy' && $st['settings']['sms']['name'] === 'Clickatell' && $st['settings']['sms']['phone1'] === '447700900123', 'SMS form filled from the copy');
ok(strpos(file_get_contents($P['log']), $TOKEN) === false && strpos(file_get_contents($P['log']), 'Telegram, 2 chats, silent') !== false, 'logged without the token');

echo "hand-made Telegram settings are recognised\n";
$hand = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<smsinfo>\n  <common>\n    <sms_enable>1</sms_enable>\n    <using_station>Telegram</using_station>\n"
    . "    <url_arg1>chat_id=-1000000000000&amp;text=</url_arg1>\n    <url_arg2></url_arg2>\n  </common>\n  <station>\n    <item item_name=\"Telegram\">\n"
    . "      <url>https://api.telegram.org/bot0000000000:xxxxxxxxxxxxxxxxxxxxxxxxxxxxx/sendMessage</url>\n      <special_char>%20</special_char>\n"
    . "      <phone_number1 arg_name=\"bot_id\">bot0000000000:xxx</phone_number1>\n      <phone_number2 arg_name=\"chat_id\">-1000000000000</phone_number2>\n"
    . "      <text arg_name=\"text\"></text>\n    </item>\n  </station>\n</smsinfo>\n";
$x0 = file_get_contents($etc); file_put_contents($etc, $hand);
$st = cn_state();
ok($st['settings']['mode'] === 'telegram' && $st['settings']['telegram']['chat1'] === '-1000000000000' && !$st['settings']['telegram']['silent'], 'read as Telegram, chat -1000000000000');
ok(!$st['in_sync'], 'files differing is noticed');
file_put_contents($etc, $x0);

echo "test sends (the request send_sms makes)\n";
reset_req();
$lines = array();
ok(cn_test($s, $lines), 'test sent to both chats: ' . implode(' ', $lines));
$r = req();
$text = 'This%20is%20a%20test%20from%20Custom%20Notification.' . "\nYour%20MyCloudEX2Ultra";
ok(count($r) === 2 && $r[0]['method'] === 'POST' && $r[0]['path'] === '/bot' . $TOKEN . '/sendMessage', 'POST to sendMessage');
ok($r[0]['ctype'] === 'application/x-www-form-urlencoded' && $r[0]['body'] === 'chat_id=-1001234567890&disable_notification=true&text=' . $text, 'body like send_sms: ' . json_encode($r[0]['body']));
ok($r[1]['body'] === 'chat_id=12345678&disable_notification=true&text=' . $text, 'second chat');
$badtg = cn_clean(array_replace_recursive($tg, array('telegram' => array('chat1' => '404'))), $e);
ok(!cn_test($badtg, $lines) && strpos(implode(' ', $lines), 'chat not found') !== false, 'Telegram\'s error shown: ' . implode(' ', $lines));
ok(strpos(implode(' ', $lines), $TOKEN) === false, 'token not in the result');
reset_req();
$c2 = cn_clean(array('mode' => 'custom', 'enabled' => true, 'custom' => array('url' => 'http://127.0.0.1:' . getenv('PORT') . '/ntfy/topic', 'args1' => 'NAS alert: ', 'args2' => '', 'space' => ' ')), $e);
ok(cn_test($c2, $lines), 'custom test sent');
$r = req();
ok($r[0]['body'] === "NAS alert: This is a test from Custom Notification.\nYour MyCloudEX2Ultra", 'plain-text spaces: ' . json_encode($r[0]['body']));
reset_req();
$sm = cn_clean(array_replace_recursive($smsIn, array('sms' => array('url' => 'http://127.0.0.1:' . getenv('PORT') . '/sms', 'space' => '+'))), $e);
ok(cn_test($sm, $lines) && count(req()) === 2, 'SMS test sent to both phones: ' . implode(' ', $lines));
ok(req()[0]['body'] === 'user=me&password=S3cret-pw&api_id=99&from=NAS&to=447700900123&text=This+is+a+test+from+Custom+Notification.' . "\nYour+MyCloudEX2Ultra", 'SMS body like the dashboard\'s');
$c3 = cn_clean(array('mode' => 'custom', 'enabled' => true, 'custom' => array('url' => 'http://127.0.0.1:' . getenv('PORT') . '/fail', 'args1' => 'm=', 'args2' => '', 'space' => '+')), $e);
ok(!cn_test($c3, $lines) && strpos($lines[0], 'HTTP 500') !== false, 'HTTP error shown: ' . $lines[0]);
$c4 = cn_clean(array('mode' => 'custom', 'enabled' => true, 'custom' => array('url' => 'http://127.0.0.1:1/x', 'args1' => 'm=', 'args2' => '', 'space' => '+')), $e);
ok(!cn_test($c4, $lines) && strpos($lines[0], 'no connection') !== false, 'no connection shown');
ok(cn_wd_text('a  b ', '+') === "a+b+\nYour+MyCloudEX2Ultra", 'runs of spaces become one, like send_sms');

echo "chat IDs from Telegram\n";
$chats = cn_tg_chats($TOKEN, $e);
ok(is_array($chats) && count($chats) === 2 && $chats[1]['id'] === '-1001234567890' && $chats[1]['name'] === 'NAS alerts', 'chats found');
ok(cn_tg_chats('bad', $e) === null, 'no token: no request');

echo "test through the NAS\n";
ok(cn_nas_test($msg) && trim(file_get_contents(getenv('T') . '/sendsms.log')) === '--using_station -t', 'runs send_sms --using_station -t');

echo "saving a custom service\n";
$s = cn_clean(array('mode' => 'custom', 'enabled' => true, 'custom' => array('url' => 'https://push.example/message?token=AbC&x=1', 'args1' => 'title=NAS%20alert&priority=5&message=', 'args2' => 'title=Copy&message=', 'space' => '+')), $e);
ok(cn_save($s, 'yonevelt', $e, $msg), 'saved');
$x = file_get_contents($etc);
$p = cn_xml_parse($x);
ok(cn_xml_wellformed($x) && $p['common']['using_station'] === 'Custom' && cn_field($p['item'], 'url') === 'https://push.example/message?token=AbC&x=1' && strpos($x, '?token=AbC&amp;x=1</url>') !== false, 'URL with & kept exactly');
ok($p['common']['url_arg1'] === 'title=NAS%20alert&priority=5&message=' && $p['common']['url_arg2'] === 'title=Copy&message=' && cn_field($p['item'], 'special_char') === '+', 'parameters and space');
ok(file_get_contents($P['backup']) === file_get_contents(getenv('T') . '/original.xml'), 'the copy still holds the SMS settings (not Telegram)');
ok(cn_state()['settings']['mode'] === 'custom' && cn_state()['settings']['custom']['args2'] === 'title=Copy&message=', 'read back as custom');

echo "notification service off, and back to SMS (built-in)\n";
$s['enabled'] = false;
ok(cn_save($s, '', $e, $msg) && strpos(file_get_contents($etc), '<sms_enable>0</sms_enable>') !== false && strpos($msg, 'switch it on') !== false, 'switched off');
ok(!cn_nas_test($msg) && strpos($msg, 'off') !== false, 'NAS test refused while off');
$st = cn_state();
$back = array('mode' => 'sms', 'enabled' => true, 'sms' => $st['settings']['sms']);
ok(cn_save(cn_clean($back, $e), '', $e, $msg) && strpos($msg, '"Clickatell"') !== false, 'back to SMS (built-in) with the kept values: ' . $msg . $e);
$p = cn_xml_parse(file_get_contents($etc));
ok($p['common']['using_station'] === 'Clickatell' && $p['common']['url_arg1'] === 'user=SECRETUSER&password=SECRETPW&api_id=123&to=447700900123&text='
    && $p['common']['sms_enable'] === '1' && file_get_contents($cfg) === file_get_contents($etc), 'the same request as before Telegram: ' . $p['common']['url_arg1']);
unlink($P['backup']);
file_put_contents($etc, $hand); file_put_contents($cfg, $hand);
ok(cn_state()['sms_from'] === 'example' && cn_state()['settings']['sms']['name'] === 'SMS provider', 'no copy: the SMS form shows the example');

echo "file layouts\n";
file_put_contents($etc, '<?xml version="1.0"?><smsinfo><common><sms_enable>0</sms_enable></common></smsinfo>');
unlink($cfg);
ok(cn_save(cn_clean($tg, $e), '', $e, $msg), 'compact file without station: saved');
$p = cn_xml_parse(file_get_contents($etc));
ok(cn_xml_wellformed(file_get_contents($etc)) && $p['item']['name'] === 'Telegram' && $p['common']['url_arg1'] === 'chat_id=-1001234567890&text=' && $p['common']['url_arg2'] === '', 'missing entries added');
ok(file_exists($cfg) && file_get_contents($cfg) === file_get_contents($etc), 'missing config copy created');
unlink($cfg); symlink($etc, $cfg);
ok(cn_save(cn_clean(array_replace_recursive($tg, array('telegram' => array('chat1' => '42'))), $e), '', $e, $msg) && is_link($cfg) && strpos(file_get_contents($etc), 'chat_id=42&amp;') !== false, 'config copy as a link: the link is kept');
unlink($cfg); copy($etc, $cfg);
unlink($etc);
ok(cn_save(cn_clean($tg, $e), '', $e, $msg) && cn_xml_parse(file_get_contents($etc))['item']['name'] === 'Telegram', 'no settings file yet: created');
file_put_contents($etc, 'not xml at all');
ok(!cn_save(cn_clean($tg, $e), '', $e, $msg) && file_get_contents($etc) === 'not xml at all', 'unexpected file: nothing changed');
ok(cn_save(cn_clean($smsIn, $e), '', $e, $msg) && cn_xml_wellformed(file_get_contents($etc)), 'SMS (built-in) replaces even an unreadable file with the dashboard\'s format');
exit($fails ? 1 : 0);
EOF
echo "page functions (lib.php)"
php "$T/t.php" || FAILS=$((FAILS + 1))

# --- WD's own send_sms reading what the app wrote ----------------------------------------------------------
if [ -n "${WD_SEND_SMS:-}" ]; then
    echo "WD's send_sms with the app's settings"
    if [ "$(id -u)" != 0 ] || [ -e /etc/sms_conf.xml ]; then
        echo "  FAIL  needs root and no /etc/sms_conf.xml"; FAILS=$((FAILS + 1))
    else
        WD_ETC=1
        mkdir -p "$ROOT/etc"
        cat > "$T/wd.php" <<'EOF'
<?php
// saves settings with the app, then prints the bodies send_sms must send for a message
require getenv('APP') . '/web/lib.php';
$in = json_decode($argv[1], true);
$e = ''; $m = '';
$s = cn_clean($in, $e);
if ($s === null || !cn_save($s, '', $e, $m)) { fwrite(STDERR, "save failed: $e\n"); exit(1); }
$r = cn_request($s);
foreach ($r['args'] as $a) echo json_encode($a . cn_wd_text($argv[2], $r['space'])), "\n";
EOF
        cp "$T/original.xml" "$ROOT/etc/sms_conf.xml"
        wd_case() { # name settings-json message send_sms-args...
            local name=$1 json=$2 m=$3; shift 3
            : > "$T/req.log"
            php "$T/wd.php" "$json" "$m" > "$T/expect" || { echo "  FAIL  $name: app could not save"; FAILS=$((FAILS + 1)); return; }
            sed "s#https://api.telegram.org#http://127.0.0.1:$PORT#; s#https://push.example#http://127.0.0.1:$PORT#" "$ROOT/etc/sms_conf.xml" > /etc/sms_conf.xml
            FAKE_NETBIOS=MyCloudEX2Ultra "$WD_SEND_SMS" "$@" >/dev/null 2>&1
            sleep 3
            if python3 - "$T/req.log" "$T/expect" <<'PY'
import json, sys
got = sorted(json.loads(l)['body'] for l in open(sys.argv[1]))
want = sorted(json.loads(l) for l in open(sys.argv[2]))
if got != want:
    print('    send_sms sent:', got); print('    app expected: ', want); sys.exit(1)
PY
            then echo "  ok    $name"; else echo "  FAIL  $name"; FAILS=$((FAILS + 1)); fi
        }
        TOK=123456789:AAHabcdefghijklmnopqrstuvwxyz012345
        wd_case "Telegram, one chat: an alert" \
            '{"mode":"telegram","enabled":true,"telegram":{"token":"'$TOK'","chat1":"-1001234567890","chat2":"","silent":false}}' \
            '"Volume_1" Has  Degraded.' --using_station -m '"Volume_1" Has  Degraded.'
        wd_case "Telegram, two chats, silent: send_sms's own test" \
            '{"mode":"telegram","enabled":true,"telegram":{"token":"'$TOK'","chat1":"-1001234567890","chat2":"12345678","silent":true}}' \
            'This is a SMS test.' --using_station -t
        wd_case "custom form, two recipients" \
            '{"mode":"custom","enabled":true,"custom":{"url":"https://push.example/message?token=AbC","args1":"title=NAS%20alert&priority=5&message=","args2":"title=Copy&message=","space":"+"}}' \
            'Firmware Update , Version=5.30.113' --using_station -m 'Firmware Update , Version=5.30.113'
        wd_case "custom plain text (ntfy)" \
            '{"mode":"custom","enabled":true,"custom":{"url":"https://push.example/ntfy","args1":"NAS alert: ","args2":"","space":" "}}' \
            'UPS Status Has Been Changed : On Battery' --using_station -m 'UPS Status Has Been Changed : On Battery'
        : > "$T/req.log"
        php "$T/wd.php" '{"mode":"telegram","enabled":false,"telegram":{"token":"'$TOK'","chat1":"-1001234567890","chat2":"","silent":false}}' x > /dev/null
        sed "s#https://api.telegram.org#http://127.0.0.1:$PORT#" "$ROOT/etc/sms_conf.xml" > /etc/sms_conf.xml
        FAKE_NETBIOS=MyCloudEX2Ultra "$WD_SEND_SMS" --using_station -m x >/dev/null 2>&1; sleep 2
        if [ ! -s "$T/req.log" ]; then echo "  ok    alerts off: send_sms sends nothing"; else echo "  FAIL  alerts off: send_sms sent"; FAILS=$((FAILS + 1)); fi
        wd_case "SMS (built-in), two phones, as the dashboard writes it" \
            '{"mode":"sms","enabled":true,"sms":{"name":"MySMS","url":"https://push.example/sms","space":"","phone_arg":"to","phone1":"447700900123","phone2":"447700900456","user_arg":"user","user":"me","pass_arg":"password","pass":"pw1","others":[{"arg":"api_id","val":"99"}],"text_arg":"text"}}' \
            'Volume Is Full.' --using_station -m 'Volume Is Full.'
    fi
else
    echo "(WD's send_sms not tested: set WD_SEND_SMS)"
fi

echo
if [ "$FAILS" -eq 0 ]; then echo "All tests passed."; else echo "$FAILS test group(s) failed."; exit 1; fi
