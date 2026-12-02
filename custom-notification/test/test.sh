#!/usr/bin/env bash
# Tests of the sender (cn-send.sh), the send_sms wrapper and its installer (cn-hook.sh), and the page's
# functions (lib.php), against a fake root folder and a local HTTP server that records every request.
# Uses BusyBox's sh/awk/sed (+ curl) for the scripts when installed, like the NAS.
#
# Needs: bash, python3, curl, php (busybox recommended). As root it also tests the read-only /usr/sbin
# fallback (bind mounts). Usage: ./test/test.sh
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
APP="$HERE/src/customnotify"
T=$(mktemp -d)
PORT=$((20000 + RANDOM % 20000))
FAILS=0
cleanup() { [ -n "${SRV:-}" ] && kill "$SRV" 2>/dev/null; grep " $T/" /proc/mounts | cut -d' ' -f2 | sort -r | while read -r m; do umount "$m"; done; rm -rf "$T"; }
trap cleanup EXIT
check() { if eval "$2"; then echo "  ok    $1"; else echo "  FAIL  $1"; FAILS=$((FAILS + 1)); fi; }

# --- local HTTP server: records method, path, content type, headers and body as JSON lines -----------
cat > "$T/srv.py" <<'EOF'
import http.server, json, sys
class H(http.server.BaseHTTPRequestHandler):
    def _do(self):
        n = int(self.headers.get('Content-Length') or 0)
        body = self.rfile.read(n).decode('utf-8', 'replace') if n else ''
        with open(sys.argv[2], 'a') as f:
            f.write(json.dumps({'method': self.command, 'path': self.path, 'ctype': self.headers.get('Content-Type'),
                                'title': self.headers.get('Title'), 'auth': self.headers.get('Authorization'), 'body': body}) + '\n')
        bad = '/fail' in self.path
        self.send_response(500 if bad else 200)
        self.send_header('Content-Type', 'application/json'); self.end_headers()
        if '/getUpdates' in self.path:
            out = {"ok": True, "result": [
                {"update_id": 1, "message": {"chat": {"id": 12345, "type": "private", "first_name": "Me"}, "text": "/start"}},
                {"update_id": 2, "channel_post": {"chat": {"id": -1001234567890, "type": "channel", "title": "NAS alerts"}, "text": "x"}}]}
            if '/botbad' in self.path: out = {"ok": False, "error_code": 401, "description": "Unauthorized"}
            self.wfile.write(json.dumps(out).encode())
        else:
            self.wfile.write(b'{"ok":false}' if bad else b'{"ok":true}')
    do_GET = do_POST = do_PUT = _do
    def log_message(self, *a): pass
http.server.ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), H).serve_forever()
EOF
python3 "$T/srv.py" "$PORT" "$T/req.log" & SRV=$!
sleep 1
REQ="$T/req.log"
req() { python3 -c "import json,sys; r=[json.loads(l) for l in open('$REQ')]; print(r[int(sys.argv[1])][sys.argv[2]])" "$@"; }
reset() { : > "$REQ"; }

# --- BusyBox tools (+ curl), like on the NAS ------------------------------------------------------------
BB="$T/bb"; mkdir -p "$BB"
if command -v busybox >/dev/null; then
    for a in sh awk sed tr cut head tail wc date grep cat mkdir mktemp mv rm hostname dirname touch ln chmod readlink cp; do ln -s "$(command -v busybox)" "$BB/$a"; done
    SHELL_NAME="busybox"
else
    for a in sh awk sed tr cut head tail wc date grep cat mkdir mktemp mv rm hostname dirname touch ln chmod readlink cp; do ln -s "$(command -v $a)" "$BB/$a"; done
    SHELL_NAME="system"
fi
ln -s "$(command -v curl)" "$BB/curl"
for a in mount umount; do command -v $a >/dev/null && ln -s "$(command -v $a)" "$BB/$a"; done
DATA="$T/data"; ROOT="$T/root"; mkdir -p "$DATA"
export CN_DATA="$DATA" CN_ROOT="$ROOT" CN_TELEGRAM_API="http://127.0.0.1:$PORT"
run() { env PATH="$BB" "$BB/sh" "$@"; }
send() { run "$APP/bin/cn-send.sh" "$@"; }
conf() { cat > "$DATA/notify.conf"; }

echo "sender: Telegram ($SHELL_NAME sh)"
conf <<'EOF'
mode='telegram'
format='{host}: {message}'
tg_token='123:ABC'
tg_chats='-1001234567890, 12345'
tg_silent='yes'
EOF
reset
check "sent to two chats" 'send -m "Volume \"V1\" Is Full. & 100% ü" && [ "$(wc -l < "$REQ")" = 2 ]'
check "form-encoded text with the host name" '[ "$(req 0 body)" = "chat_id=-1001234567890&text=$(hostname)%3A+Volume+%22V1%22+Is+Full.+%26+100%25+%C3%BC&disable_notification=true" ]'
check "sendMessage of the bot" '[ "$(req 0 path)" = "/bot123:ABC/sendMessage" ]'
check "logged without the token" 'grep -q "OK   telegram alert to 2 chat(s)" "$DATA/notify.log" && ! grep -q "ABC" "$DATA/notify.log"'
sed -i "s/tg_chats=.*/tg_chats=''/" "$DATA/notify.conf"
check "no chat ID: not sent, exit 2" 'reset; send -m x; [ $? = 2 ] && [ ! -s "$REQ" ] && grep -q "chat ID missing" "$DATA/notify.log"'

echo "sender: custom services"
M=$(printf 'Line "one" \\ back\nline two\ttab')
conf <<EOF
mode='custom'
format='[{host}] {message}'
cu_method='POST'
cu_url='http://127.0.0.1:$PORT/ntfy/topic'
cu_type='text'
cu_body='{text}'
cu_headers='Title: Alert from {host}
Authorization: Bearer tk_123'
EOF
reset
check "text body + headers" 'send -m "$M" && [ "$(req 0 title)" = "Alert from $(hostname)" ] && [ "$(req 0 auth)" = "Bearer tk_123" ] && [ "$(req 0 ctype)" = "text/plain; charset=utf-8" ]'
check "text body unchanged" '[ "$(req 0 body)" = "[$(hostname)] $M" ]'
conf <<EOF
mode='custom'
format='{message}'
cu_method='POST'
cu_url='http://127.0.0.1:$PORT/discord'
cu_type='json'
cu_body='{"content": "**{host}**: {text}"}'
EOF
reset
check "JSON body is valid and exact" 'send -m "$M" && python3 -c "import json,sys; d=json.loads(open(\"$REQ\").readline())[\"body\"]; sys.exit(0 if json.loads(d)[\"content\"]==\"**$(hostname)**: \"+sys.argv[1] else 1)" "$M"'
conf <<EOF
mode='custom'
format='{message}'
cu_method='POST'
cu_url='http://127.0.0.1:$PORT/gotify/message?token=AbC'
cu_type='form'
cu_body='title={host}&message={text}&priority=5'
EOF
reset
check "form body: only the values encoded" 'send -m "a & b = c" && [ "$(req 0 body)" = "title=$(hostname)&message=a%20%26%20b%20%3D%20c&priority=5" ] && [ "$(req 0 path)" = "/gotify/message?token=AbC" ]'
conf <<EOF
mode='custom'
format='{host} - {message}'
cu_method='GET'
cu_url='http://127.0.0.1:$PORT/get?to=1&text={text}'
EOF
reset
check "GET: placeholder URL-encoded, no body" 'send --test -m "Hello world ü" && [ "$(req 0 method)" = GET ] && [ "$(req 0 path)" = "/get?to=1&text=$(hostname)%20-%20Hello%20world%20%C3%BC" ]'
check "test logged as test" 'grep -q "OK   custom test" "$DATA/notify.log"'
sed -i "s#/get?#/fail?#" "$DATA/notify.conf"
check "HTTP error: exit 1, logged" '! send -m x && grep -q "FAIL custom alert: HTTP 500" "$DATA/notify.log"'
sed -i "s#127.0.0.1:$PORT#127.0.0.1:1#" "$DATA/notify.conf"
check "unreachable: exit 1, logged" '! send -m x && grep -q "curl error" "$DATA/notify.log"'

echo "send_sms wrapper (writable /usr/sbin, send_sms a link into the firmware modules)"
MOD="$ROOT/usr/local/modules/wd/usr/sbin"; mkdir -p "$ROOT/usr/sbin" "$MOD"
printf '#!/bin/sh\necho "WD $*" >> %s\n' "$T/orig.log" > "$MOD/send_sms"; chmod 755 "$MOD/send_sms"
ln -s "$MOD/send_sms" "$ROOT/usr/sbin/send_sms"
: > "$T/orig.log"
conf <<'EOF'
mode='telegram'
tg_token='123:ABC'
tg_chats='42'
EOF
check "installed" '[ "$(run "$APP/bin/cn-hook.sh" install)" = installed ] && [ -L "$ROOT/usr/sbin/send_sms.wd" ] && grep -q customnotify-wrapper "$ROOT/usr/sbin/send_sms"'
check "second install changes nothing" 'run "$APP/bin/cn-hook.sh" install >/dev/null && [ -L "$ROOT/usr/sbin/send_sms.wd" ] && [ "$(readlink "$ROOT/usr/sbin/send_sms.wd")" = "$MOD/send_sms" ]'
reset
SMS="$ROOT/usr/sbin/send_sms"
check "alert (--using_station -m) goes to Telegram" 'env PATH="$BB" "$SMS" --using_station -m "\"V1\" Has Degraded." && [ "$(req 0 body)" = "chat_id=42&text=$(hostname)%3A+%22V1%22+Has+Degraded." ]'
check "alert test (-t) too, success file written" 'rm -f /tmp/sms_connect_success; env PATH="$BB" "$SMS" --using_station -t && [ -e /tmp/sms_connect_success ] && [ "$(req 1 body)" = "chat_id=42&text=$(hostname)%3A+This+is+a+SMS+test." ]'
check "dashboard test (--url ...) goes to the original" 'env PATH="$BB" "$SMS" -t --url "https://x/y" --url_arg "a=1&text=" --spec_char "+" && grep -q "^WD -t --url https://x/y" "$T/orig.log"'
check "--chk_sms_enable goes to the original" 'env PATH="$BB" "$SMS" --chk_sms_enable && grep -q "^WD --chk_sms_enable" "$T/orig.log"'
sed -i "s/mode='telegram'/mode='sms'/" "$DATA/notify.conf"
check "SMS mode: alerts go to the original" 'env PATH="$BB" "$SMS" --using_station -m "sms mode" && grep -q "^WD --using_station -m sms mode" "$T/orig.log"'
sed -i "s/mode='sms'/mode='telegram'/" "$DATA/notify.conf"
cp "$SMS" "$T/wrapper.copy"; sed -i 's#^APP=.*#APP="/nonexistent"#' "$SMS"
check "app folder missing: alerts go to the original" 'env PATH="$BB" "$SMS" --using_station -m "no app" && grep -q "^WD --using_station -m no app" "$T/orig.log"'
cp "$T/wrapper.copy" "$SMS"
check "removed: the original link is back" '[ "$(run "$APP/bin/cn-hook.sh" remove)" = removed ] && [ "$(readlink "$SMS")" = "$MOD/send_sms" ] && [ ! -e "$ROOT/usr/sbin/send_sms.wd" ]'
check "status after removal" '[ "$(run "$APP/bin/cn-hook.sh" status)" = "not installed" ]'

if [ "$(id -u)" = 0 ] && command -v mount >/dev/null; then
    echo "send_sms wrapper (read-only /usr/sbin: bind mount)"
    mount --bind "$ROOT/usr/sbin" "$ROOT/usr/sbin" && mount -o remount,ro,bind "$ROOT/usr/sbin"
    reset; : > "$T/orig.log"
    check "installed over the module file, with a copy of the original" '[ "$(run "$APP/bin/cn-hook.sh" install)" = installed ] && grep -q " $MOD/send_sms " /proc/mounts && [ -x "$DATA/send_sms.orig" ]'
    check "alert goes to Telegram" 'timeout 20 env PATH="$BB" "$SMS" --using_station -m "ro" && [ "$(wc -l < "$REQ")" = 1 ]'
    check "other calls reach the original (no loop)" 'timeout 20 env PATH="$BB" "$SMS" --chk_sms_enable && grep -q "^WD --chk_sms_enable" "$T/orig.log"'
    check "removed: unmounted, original unchanged" 'run "$APP/bin/cn-hook.sh" remove >/dev/null && ! grep -q " $MOD/send_sms " /proc/mounts && grep -q "^echo \"WD" "$MOD/send_sms" && [ ! -e "$DATA/send_sms.orig" ]'
    umount "$ROOT/usr/sbin"
else
    echo "(read-only fallback not tested: needs root)"
fi

echo "page functions (lib.php)"
cat > "$T/t.php" <<'EOF'
<?php
require getenv('APP') . '/web/lib.php';
$e = '';
$ok = function ($c, $what) { echo ($c ? "  ok    " : "  FAIL  ") . $what . "\n"; if (!$c) $GLOBALS['fails']++; };
$fails = 0;
$base = array('mode' => 'telegram', 'format' => '{host}: {message}',
    'telegram' => array('token' => '123456789:AAHxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 'chats' => '-100123, 42;@mychan', 'silent' => true));
$s = cn_clean($base, $e);
$ok($s !== null && $s['telegram']['chats'] === '-100123, 42, @mychan', 'telegram settings accepted, chat list tidied');
$ok(cn_clean(array_replace_recursive($base, array('telegram' => array('token' => 'nope'))), $e) === null && strpos($e, 'token') !== false, 'bad token refused');
$ok(cn_clean(array_replace_recursive($base, array('telegram' => array('chats' => '12; rm -rf /'))), $e) === null, 'bad chat ID refused');
$c = array('mode' => 'custom', 'format' => 'x', 'custom' => array('method' => 'POST', 'url' => 'https://ntfy.sh/t', 'type' => 'text', 'body' => '{text}', 'headers' => "Title: {host}"));
$ok(cn_clean($c, $e) !== null, 'custom settings accepted');
$ok(cn_clean(array_replace_recursive($c, array('custom' => array('url' => 'ftp://x'))), $e) === null, 'non-http URL refused');
$ok(cn_clean(array_replace_recursive($c, array('custom' => array('headers' => "no colon here"))), $e) === null, 'bad header refused');
$ok(cn_clean(array('mode' => 'mail', 'format' => 'x'), $e) === null, 'unknown mode refused');
// quoting: the shell file gives back exactly what was saved
$tricky = array_replace_recursive($c, array('format' => "it's \$HOME `id` \"q\"", 'custom' => array('body' => "a'b\nc\$(x)")));
$s = cn_clean($tricky, $e);
$ok($s !== null && cn_save($s, $e), 'saved');
$out = shell_exec('sh -c \'. "$1"; printf "%s|%s" "$format" "$cu_body"\' x ' . escapeshellarg(cn_paths()['conf']));
$ok($out === "it's \$HOME `id` \"q\"|a'b\nc\$(x)", 'notify.conf reads back exactly (no shell expansion)');
$ok((fileperms(cn_paths()['conf']) & 0777) === 0600, 'notify.conf is private (600)');
$ok(cn_settings()['format'] === $s['format'], 'settings.json reads back');
// chats from getUpdates
$chats = cn_tg_chats('123456789:AAHxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', $e);
$ok(is_array($chats) && count($chats) === 2 && $chats[1]['id'] === '-1001234567890' && $chats[1]['name'] === 'NAS alerts', 'chats found with getUpdates');
$ok(cn_tg_chats('bad', $e) === null, 'no token: no request');
// the NAS's SMS settings: provider shown, secrets not
$w = cn_wd_sms();
$ok($w['enabled'] === true && $w['station'] === 'Clickatell' && $w['host'] === 'api.clickatell.com', 'WD SMS settings read (host only)');
// test send with unsaved settings
$t = cn_clean(array('mode' => 'custom', 'format' => '{message}', 'custom' => array('method' => 'POST', 'url' => 'http://127.0.0.1:' . getenv('PORT') . '/test', 'type' => 'text', 'body' => '{text}')), $e);
$line = '';
$ok(cn_test($t, $line) && strpos($line, 'OK   custom test') !== false, 'test with unsaved settings: ' . $line);
$ok(!file_exists(cn_paths()['run'] . '/test.conf'), 'temporary test settings removed');
exit($fails ? 1 : 0);
EOF
mkdir -p "$ROOT/etc" "$T/np/custom"
ln -s "$APP" "$T/np/customnotify"
cat > "$ROOT/etc/sms_conf.xml" <<'EOF'
<?xml version="1.0" encoding="UTF-8"?>
<smsinfo version="0.0"><common><sms_enable>1</sms_enable><using_station>Clickatell</using_station>
<url_arg1>user=SECRETUSER&amp;password=SECRETPW&amp;to=44&amp;text=</url_arg1></common>
<station><item item_name="Clickatell"><url>https://api.clickatell.com/http/sendmsg</url></item></station></smsinfo>
EOF
env APP="$APP" PORT="$PORT" CN_NAS_PROG="$T/np" CN_DATA="$T/np/custom/customnotify" CN_ROOT="$ROOT" CN_PATH="$BB" \
    CN_TELEGRAM_API="http://127.0.0.1:$PORT" php "$T/t.php" || FAILS=$((FAILS + 1))

echo
if [ "$FAILS" -eq 0 ]; then echo "All tests passed ($SHELL_NAME sh)."; else echo "$FAILS test(s) failed."; exit 1; fi
