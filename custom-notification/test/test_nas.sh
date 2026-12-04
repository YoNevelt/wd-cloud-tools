#!/usr/bin/env bash
# The app installed into a fake NAS: its install / enable / disable / remove scripts, the page's API through
# PHP's web server with real dashboard sessions, and (when Playwright is installed) the page in a browser.
# With WD_SEND_SMS set, "Send a test through the NAS" runs WD's own send_sms (e.g. under qemu).
#
# Changes the machine it runs on (/etc/sms_conf.xml, /usr/local/config/sms_conf.xml, /usr/sbin/send_sms,
# /mnt/HD/HD_a2/Nas_Prog/customnotify, /var/www/apps/customnotify), so run it in a throwaway container or
# VM, as root, with jquery.js in /var/www.
# Usage: [PW=/folder/with/node_modules] [WD_SEND_SMS=/path/to/wrapper] ./test/test_nas.sh
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
NP=/mnt/HD/HD_a2/Nas_Prog
APP="$NP/customnotify"
DATA="$NP/custom/customnotify"
PORT=8099
HOOK_PORT=18766
S=/tmp/cn-sess
FAILS=0
check() { if eval "$2"; then echo "  ok    $1"; else echo "  FAIL  $1"; FAILS=$((FAILS + 1)); fi; }
[ "$(id -u)" = 0 ] || { echo "run as root (in a throwaway container)"; exit 1; }
for f in /etc/sms_conf.xml /usr/local/config/sms_conf.xml /usr/sbin/send_sms; do
    [ -e "$f" ] && { echo "$f exists - this is not a test machine"; exit 1; }
done
[ -e /var/www/jquery.js ] || { echo "put jquery.js into /var/www first"; exit 1; }

cleanup() {
    [ -n "${WWW:-}" ] && kill "$WWW" 2>/dev/null
    [ -n "${SRV:-}" ] && kill "$SRV" 2>/dev/null
    [ -x "$APP/clean.sh" ] && sh "$APP/clean.sh"
    rm -rf "$APP" "$DATA" "$S" /tmp/cn-req.log /tmp/cn-srv.py /tmp/cn-original.xml /var/www/cn-dash.html /var/www/cn-dash-wd.html \
        /etc/sms_conf.xml /usr/local/config/sms_conf.xml /usr/sbin/send_sms
}
trap cleanup EXIT

# --- fake dashboard: users, sessions, a page that loads the app like OS 5 does -------------------------
mkdir -p "$NP" "$S" /var/www/apps /usr/local/config
grep -q '^cntestadmin:' /etc/passwd || useradd -M -N cntestadmin 2>/dev/null
grep -q '^cntestuser:' /etc/passwd || useradd -M -N cntestuser 2>/dev/null
grep -q '^administrators:' /etc/group || groupadd administrators
usermod -a -G administrators cntestadmin
printf 'username|s:11:"cntestadmin";' > "$S/sess_cnadmin1"
printf 'username|s:10:"cntestuser";' > "$S/sess_cnuser1"
cp "$HERE/test/dash.html" /var/www/cn-dash.html
cp "$HERE/test/dash-wd.html" /var/www/cn-dash-wd.html

# --- the NAS's SMS settings for an SMS provider, as the dashboard writes them -------------------------------
cat > /etc/sms_conf.xml <<'EOF'
<?xml version="1.0" encoding="UTF-8"?>
<smsinfo>
  <common>
    <sms_enable>1</sms_enable>
    <using_station>Clickatell</using_station>
    <url_arg1>user=SECRETUSER&amp;password=SECRETPW&amp;to=447700900123&amp;text=</url_arg1>
    <url_arg2></url_arg2>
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
    </item>
  </station>
</smsinfo>
EOF
cp /etc/sms_conf.xml /usr/local/config/sms_conf.xml
cp /etc/sms_conf.xml /tmp/cn-original.xml
if [ -n "${WD_SEND_SMS:-}" ]; then
    printf '#!/bin/sh\nexec %s "$@"\n' "$WD_SEND_SMS" > /usr/sbin/send_sms
else
    printf '#!/bin/sh\necho "$*" > /tmp/cn-sendsms.args\n' > /usr/sbin/send_sms
fi
chmod 755 /usr/sbin/send_sms

# --- local HTTP server standing in for the web service --------------------------------------------------
cat > /tmp/cn-srv.py <<'EOF'
import http.server, json, sys
class H(http.server.BaseHTTPRequestHandler):
    def _do(self):
        n = int(self.headers.get('Content-Length') or 0)
        body = self.rfile.read(n).decode('utf-8', 'replace') if n else ''
        with open('/tmp/cn-req.log', 'a') as f:
            f.write(json.dumps({'method': self.command, 'path': self.path, 'body': body}) + '\n')
        self.send_response(200); self.end_headers(); self.wfile.write(b'{"ok":true}')
    do_GET = do_POST = _do
    def log_message(self, *a): pass
http.server.ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), H).serve_forever()
EOF
: > /tmp/cn-req.log
python3 /tmp/cn-srv.py "$HOOK_PORT" & SRV=$!

echo "install (the App Server's steps)"
rm -rf "$APP" "$DATA" /tmp/cn-pkg; cp -a "$HERE/src/customnotify" /tmp/cn-pkg
sh /tmp/cn-pkg/install.sh /tmp/cn-pkg "$APP"
check "installed into Nas_Prog" '[ -f "$APP/web/lib.php" ] && [ ! -e /tmp/cn-pkg ]'
sh "$APP/init.sh" "$APP"
check "page linked" '[ "$(readlink /var/www/apps/customnotify)" = "$APP/web" ]'
check "nothing else changed" 'cmp -s /etc/sms_conf.xml /tmp/cn-original.xml && cmp -s /usr/local/config/sms_conf.xml /tmp/cn-original.xml'

php -d session.save_path="$S" -S "127.0.0.1:$PORT" -t /var/www > /tmp/cn-www.log 2>&1 & WWW=$!
sleep 1
B="http://127.0.0.1:$PORT"
api() { # session action [json]
    curl -s -b "PHPSESSID=$1" -H 'X-CustomNotify: 1' -H "Origin: $B" -H 'Content-Type: application/json' \
        -d "${3:-{\"action\":\"$2\"\}}" "$B/apps/customnotify/api.php"
}
jq_() { python3 -c "import json,sys; d=json.load(sys.stdin); print(eval(sys.argv[1]))" "$1"; }

echo "API"
check "keepalive: the dashboard's login session gets a new time (once a minute), unchanged" 'touch -d "-5 minutes" "$S/sess_cnadmin1"; c=$(cat "$S/sess_cnadmin1"); api cnadmin1 keepalive >/dev/null; [ $(( $(date +%s) - $(stat -c %Y "$S/sess_cnadmin1") )) -lt 30 ] && [ "$(cat "$S/sess_cnadmin1")" = "$c" ]'
check "no login: refused" 'curl -s -o /dev/null -w "%{http_code}" -X POST -H "X-CustomNotify: 1" "$B/apps/customnotify/api.php" | grep -q 403'
check "not an administrator: refused" '[ "$(api cnuser1 status | jq_ "d[\"ok\"]")" = False ]'
check "no X-CustomNotify header: refused" 'curl -s -b PHPSESSID=cnadmin1 -d "{\"action\":\"status\"}" "$B/apps/customnotify/api.php" | grep -q "Request refused"'
check "other site (Origin): refused" 'curl -s -b PHPSESSID=cnadmin1 -H "X-CustomNotify: 1" -H "Origin: http://evil.example" -d "{\"action\":\"status\"}" "$B/apps/customnotify/api.php" | grep -q "Request refused"'
check "status: SMS (built-in) Clickatell, its form values" 'S1=$(api cnadmin1 status); echo "$S1" | grep -q "\"provider\":\"Clickatell\"" && echo "$S1" | grep -q "\"phone1\":\"447700900123\""'
check "bad settings refused, files unchanged" 'api cnadmin1 save "{\"action\":\"save\",\"settings\":{\"mode\":\"custom\",\"enabled\":true,\"custom\":{\"url\":\"file:///etc/passwd\",\"args1\":\"m=\",\"space\":\"+\"}}}" | grep -q "\"ok\":false" && cmp -s /etc/sms_conf.xml /tmp/cn-original.xml'
CUSTOM="{\"action\":\"save\",\"settings\":{\"mode\":\"custom\",\"enabled\":true,\"custom\":{\"url\":\"http://127.0.0.1:$HOOK_PORT/alerts\",\"args1\":\"title=NAS&message=\",\"args2\":\"\",\"space\":\"%20\"}}}"
check "saved (custom)" 'api cnadmin1 save "$CUSTOM" | grep -q "now sent\|are sent to your custom service"'
check "both SMS settings files written" 'cmp -s /etc/sms_conf.xml /usr/local/config/sms_conf.xml && grep -q "<using_station>Custom</using_station>" /etc/sms_conf.xml && grep -q "<url_arg1>title=NAS&amp;message=</url_arg1>" /etc/sms_conf.xml'
check "copy of the provider settings kept, private" 'cmp -s "$DATA/sms_conf.before.xml" /tmp/cn-original.xml && [ "$(stat -c %a "$DATA/sms_conf.before.xml")" = 600 ]'
: > /tmp/cn-req.log
check "test with unsaved settings" 'api cnadmin1 test "{\"action\":\"test\",\"settings\":{\"mode\":\"custom\",\"enabled\":true,\"custom\":{\"url\":\"http://127.0.0.1:$HOOK_PORT/unsaved\",\"args1\":\"m=\",\"args2\":\"\",\"space\":\"+\"}}}" | grep -q "Test sent" && grep -q "\"path\": \"/unsaved\"" /tmp/cn-req.log && grep -q "m=This+is+a+test+from+Custom+Notification" /tmp/cn-req.log'
check "SMS test with incomplete settings refused" 'api cnadmin1 test "{\"action\":\"test\",\"settings\":{\"mode\":\"sms\",\"enabled\":true,\"sms\":{\"name\":\"X\"}}}" | grep -q "SMS: enter the URL"'
: > /tmp/cn-req.log
if [ -n "${WD_SEND_SMS:-}" ]; then
    check "test through the NAS: WD's send_sms sends with the saved settings" 'api cnadmin1 nas_test | grep -q "\"ok\":true" && sleep 3 && grep -q "\"path\": \"/alerts\"" /tmp/cn-req.log && grep -q "title=NAS&message=This%20is%20a%20SMS%20test." /tmp/cn-req.log'
else
    check "test through the NAS runs send_sms --using_station -t" 'api cnadmin1 nas_test | grep -q "\"ok\":true" && [ "$(cat /tmp/cn-sendsms.args)" = "--using_station -t" ]'
fi
check "bad bot token: no request, clear error" 'api cnadmin1 chats "{\"action\":\"chats\",\"token\":\"x\"}" | grep -q "token"'

if [ -n "${PW:-}" ] && [ -d "$PW/node_modules/playwright" ]; then
    echo "page in a browser"
    NODE_PATH="$PW/node_modules" node "$HERE/test/ui.test.js" "$B" "$HOOK_PORT" || FAILS=$((FAILS + 1))
    check "back to SMS (built-in): the same request as before" 'cmp -s /etc/sms_conf.xml /usr/local/config/sms_conf.xml && grep -q "<using_station>Clickatell</using_station>" /etc/sms_conf.xml && grep -q "<url_arg1>user=SECRETUSER&amp;password=SECRETPW&amp;api_id=123&amp;to=447700900123&amp;text=</url_arg1>" /etc/sms_conf.xml && grep -q "<sms_enable>1</sms_enable>" /etc/sms_conf.xml'
else
    echo "(browser test skipped: set PW to a folder with node_modules/playwright)"
fi

echo "disable / remove"
api cnadmin1 save "$CUSTOM" > /dev/null
cp /etc/sms_conf.xml /tmp/cn-saved.xml
sh "$APP/stop.sh"
check "disabled: the saved settings stay" 'cmp -s /etc/sms_conf.xml /tmp/cn-saved.xml'
sh "$APP/start.sh"
check "enabled again: page linked" '[ -L /var/www/apps/customnotify ]'
sh "$APP/clean.sh"
check "clean: page link gone, the NAS's settings and the copy stay" '[ ! -e /var/www/apps/customnotify ] && cmp -s /etc/sms_conf.xml /tmp/cn-saved.xml && [ -s "$DATA/sms_conf.before.xml" ]'
sh "$APP/remove.sh" "$APP"
check "removed: app folder gone" '[ ! -e "$APP" ]'
rm -f /tmp/cn-saved.xml /tmp/cn-sendsms.args

echo
if [ "$FAILS" -eq 0 ]; then echo "All NAS tests passed."; else echo "$FAILS NAS test(s) failed."; exit 1; fi
