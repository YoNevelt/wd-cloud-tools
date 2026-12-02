#!/usr/bin/env bash
# The app installed into a fake NAS: the app's own install/start/clean scripts, the page and its API through
# PHP's web server with real dashboard sessions, alerts going through the send_sms wrapper to a local
# HTTP server, and (when Playwright is installed) the page in a real browser.
#
# Changes the machine it runs on (writes /mnt/HD/HD_a2/Nas_Prog/customnotify, /usr/sbin/send_sms,
# /var/www/apps/customnotify), so run it in a throwaway container or VM, as root.
# Needs: php, python3, curl; node + playwright for the browser part (PW=/path/to/node_modules/..).
# Usage: ./test/test_nas.sh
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
[ -e /usr/sbin/send_sms ] && ! grep -q customnotify-wrapper /usr/sbin/send_sms && { echo "/usr/sbin/send_sms exists - this is not a test machine"; exit 1; }

cleanup() {
    [ -n "${WWW:-}" ] && kill "$WWW" 2>/dev/null
    [ -n "${SRV:-}" ] && kill "$SRV" 2>/dev/null
    [ -x "$APP/clean.sh" ] && sh "$APP/clean.sh"
    rm -rf "$APP" "$DATA" "$S" /tmp/cn-req.log /tmp/cn-srv.py /etc/sms_conf.xml
}
trap cleanup EXIT

# --- fake dashboard: users, sessions, a page that loads the app like OS 5 does -------------------------
mkdir -p "$NP" "$S" /var/www/apps
grep -q '^cntestadmin:' /etc/passwd || useradd -M -N cntestadmin 2>/dev/null
grep -q '^cntestuser:' /etc/passwd || useradd -M -N cntestuser 2>/dev/null
grep -q '^administrators:' /etc/group || groupadd administrators
usermod -a -G administrators cntestadmin
printf 'username|s:11:"cntestadmin";' > "$S/sess_cnadmin1"
printf 'username|s:10:"cntestuser";' > "$S/sess_cnuser1"
cp "$HERE/test/dash.html" /var/www/cn-dash.html
[ -e /var/www/jquery.js ] || { echo "put jquery.js into /var/www first"; exit 1; }
[ -e /etc/sms_conf.xml ] && { echo "/etc/sms_conf.xml exists - this is not a test machine"; exit 1; }
printf '<?xml version="1.0"?>\n<smsinfo><common><sms_enable>0</sms_enable><using_station>Clickatell</using_station><url_arg1>user=SECRET&amp;text=</url_arg1></common><station><item item_name="Clickatell"><url>https://api.clickatell.com/http/sendmsg</url></item></station></smsinfo>\n' > /etc/sms_conf.xml

# --- local HTTP server standing in for the web service --------------------------------------------------
cat > /tmp/cn-srv.py <<'EOF'
import http.server, json, sys
class H(http.server.BaseHTTPRequestHandler):
    def _do(self):
        n = int(self.headers.get('Content-Length') or 0)
        body = self.rfile.read(n).decode('utf-8', 'replace') if n else ''
        with open('/tmp/cn-req.log', 'a') as f:
            f.write(json.dumps({'method': self.command, 'path': self.path, 'title': self.headers.get('Title'), 'body': body}) + '\n')
        self.send_response(200); self.end_headers(); self.wfile.write(b'ok')
    do_GET = do_POST = do_PUT = _do
    def log_message(self, *a): pass
http.server.ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), H).serve_forever()
EOF
: > /tmp/cn-req.log
python3 /tmp/cn-srv.py "$HOOK_PORT" & SRV=$!

echo "install (the App Server's steps)"
rm -rf "$APP" "$DATA"; cp -a "$HERE/src/customnotify" /tmp/cn-pkg
sh /tmp/cn-pkg/install.sh /tmp/cn-pkg "$APP"
check "installed into Nas_Prog" '[ -x "$APP/bin/cn-send.sh" ] && [ ! -e /tmp/cn-pkg ]'
sh "$APP/init.sh" "$APP"
check "page linked" '[ "$(readlink /var/www/apps/customnotify)" = "$APP/web" ]'
check "send_sms taken over" 'grep -q customnotify-wrapper /usr/sbin/send_sms && [ "$(sh "$APP/bin/cn-hook.sh" status)" = installed ]'
check "no settings yet: alerts go to the NAS's own send_sms (missing here)" '! /usr/sbin/send_sms --using_station -m x 2>&1 | grep -q customnotify'

php -d session.save_path="$S" -S "127.0.0.1:$PORT" -t /var/www > /tmp/cn-www.log 2>&1 & WWW=$!
sleep 1
B="http://127.0.0.1:$PORT"
api() { # session action [json]
    curl -s -b "PHPSESSID=$1" -H 'X-CustomNotify: 1' -H "Origin: $B" -H 'Content-Type: application/json' \
        -d "${3:-{\"action\":\"$2\"\}}" "$B/apps/customnotify/api.php"
}
jq_() { python3 -c "import json,sys; d=json.load(sys.stdin); print(eval(sys.argv[1]))" "$1"; }

echo "API"
check "no login: refused" 'curl -s -o /dev/null -w "%{http_code}" -X POST -H "X-CustomNotify: 1" "$B/apps/customnotify/api.php" | grep -q 403'
check "not an administrator: refused" '[ "$(api cnuser1 status | jq_ "d[\"ok\"]")" = False ]'
check "no X-CustomNotify header: refused" 'curl -s -b PHPSESSID=cnadmin1 -d "{\"action\":\"status\"}" "$B/apps/customnotify/api.php" | grep -q "Request refused"'
check "other site (Origin): refused" 'curl -s -b PHPSESSID=cnadmin1 -H "X-CustomNotify: 1" -H "Origin: http://evil.example" -d "{\"action\":\"status\"}" "$B/apps/customnotify/api.php" | grep -q "Request refused"'
check "status: SMS mode, hook installed" '[ "$(api cnadmin1 status | jq_ "(d[\"status\"][\"settings\"][\"mode\"], d[\"status\"][\"hook\"])")" = "('"'"'sms'"'"', True)" ]'
CUSTOM="{\"action\":\"save\",\"settings\":{\"mode\":\"custom\",\"format\":\"{host}: {message}\",\"custom\":{\"preset\":\"ntfy\",\"method\":\"POST\",\"url\":\"http://127.0.0.1:$HOOK_PORT/alerts\",\"type\":\"text\",\"body\":\"{text}\",\"headers\":\"Title: NAS {host}\"}}}"
check "bad settings refused" 'api cnadmin1 save "{\"action\":\"save\",\"settings\":{\"mode\":\"custom\",\"format\":\"x\",\"custom\":{\"method\":\"POST\",\"url\":\"file:///etc/passwd\",\"type\":\"text\"}}}" | grep -q "\"ok\":false"'
check "saved (custom)" 'api cnadmin1 save "$CUSTOM" | grep -q "now sent to your custom service"'
check "settings private" '[ "$(stat -c %a "$DATA/notify.conf")" = 600 ] && [ "$(stat -c %a "$DATA")" = 700 ]'
: > /tmp/cn-req.log
check "simulated alert goes through send_sms" 'api cnadmin1 simulate | grep -q "\"ok\":true" && grep -q "simulated NAS alert" /tmp/cn-req.log && grep -q "\"title\": \"NAS $(hostname)\"" /tmp/cn-req.log'
: > /tmp/cn-req.log
check "a real alert (as mail_daemon calls it)" 'PATH=/usr/sbin:/usr/bin:/bin send_sms --using_station -m "\"Volume_1\" Has Degraded." && grep -q "Volume_1" /tmp/cn-req.log'
check "test with unsaved settings (GET)" 'api cnadmin1 test "{\"action\":\"test\",\"settings\":{\"mode\":\"custom\",\"format\":\"{message}\",\"custom\":{\"method\":\"GET\",\"url\":\"http://127.0.0.1:$HOOK_PORT/get?t={text}\",\"type\":\"text\"}}}" | grep -q "Test sent" && grep -q "/get?t=This%20is%20a%20test" /tmp/cn-req.log'
check "saved settings unchanged by the test" 'grep -q "/alerts" "$DATA/notify.conf"'
check "test refused in SMS mode" 'api cnadmin1 test "{\"action\":\"test\",\"settings\":{\"mode\":\"sms\",\"format\":\"x\"}}" | grep -q "Test SMS"'
check "bad bot token: no request, clear error" 'api cnadmin1 chats "{\"action\":\"chats\",\"token\":\"x\"}" | grep -q "token"'
check "log shows the sends, never a token" 'api cnadmin1 log | grep -q "OK   custom alert"'

if [ -n "${PW:-}" ] && [ -d "$PW/node_modules/playwright" ]; then
    echo "page in a browser"
    NODE_PATH="$PW/node_modules" node "$HERE/test/ui.test.js" "$B" "$HOOK_PORT" || FAILS=$((FAILS + 1))
else
    echo "(browser test skipped: set PW to a folder with node_modules/playwright)"
fi

echo "disable / remove"
sh "$APP/stop.sh"
check "disabled: send_sms given back" '[ ! -e /usr/sbin/send_sms ] && [ "$(sh "$APP/bin/cn-hook.sh" status)" = "not installed" ]'
sh "$APP/start.sh"
check "enabled again" 'grep -q customnotify-wrapper /usr/sbin/send_sms'
sh "$APP/clean.sh"
check "clean: send_sms and page link gone, settings kept" '[ ! -e /usr/sbin/send_sms ] && [ ! -e /var/www/apps/customnotify ] && [ -s "$DATA/notify.conf" ]'
sh "$APP/remove.sh" "$APP"
check "removed: app folder gone" '[ ! -e "$APP" ]'

echo
if [ "$FAILS" -eq 0 ]; then echo "All NAS tests passed."; else echo "$FAILS NAS test(s) failed."; exit 1; fi
