#!/usr/bin/env bash
# End-to-end test of the settings page's protection with PHP's built-in web server and real PHP
# session files - the same mechanism the NAS dashboard uses. The test hooks in lib.php are off
# here (they only work on the command line), so this checks the real login check.
#
# Needs: php, curl, and two local accounts: one in the "administrators" group and one not.
# Create them once (as root):  groupadd administrators; useradd -G administrators bradmin; useradd bruser
# Usage: ./test/test_web_server.sh
# The checks below are single-quoted on purpose: check() evaluates them later.
# shellcheck disable=SC2016
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
ADMIN=${MCU_TEST_ADMIN:-bradmin}
USER=${MCU_TEST_USER:-bruser}
if ! id "$ADMIN" >/dev/null 2>&1 || ! id "$USER" >/dev/null 2>&1; then
    echo "Create the test accounts first (see the top of this file)."; exit 2
fi

T=$(mktemp -d)
PORT=$((20000 + RANDOM % 20000))
cleanup() { [ -n "${PID:-}" ] && kill "$PID" 2>/dev/null; rm -rf "$T"; }
trap cleanup EXIT
FAILS=0
check() { if eval "$2"; then echo "  ok    $1"; else echo "  FAIL  $1"; FAILS=$((FAILS + 1)); fi; }

# NAS-like layout: the dashboard serves /var/www, where apps/mycloudupgrade links to the app's web folder
mkdir -p "$T/Nas_Prog" "$T/www/apps" "$T/sess"
cp -a "$HERE/src/mycloudupgrade" "$T/Nas_Prog/mycloudupgrade"
ln -s "$T/Nas_Prog/mycloudupgrade/web" "$T/www/apps/mycloudupgrade"
printf 'username|s:%d:"%s";' "${#ADMIN}" "$ADMIN" > "$T/sess/sess_adminsession1"
printf 'username|s:%d:"%s";' "${#USER}" "$USER" > "$T/sess/sess_usersession1"
printf '' > "$T/sess/sess_emptysession1"

php -d session.save_path="$T/sess" -S "127.0.0.1:$PORT" -t "$T/www" > "$T/server.log" 2>&1 &
PID=$!
sleep 1
URL="http://127.0.0.1:$PORT/apps/mycloudupgrade"
page() { curl -s ${1:+-b "PHPSESSID=$1"} "$URL/index.php"; }
api() { # session, body, [extra curl args...]
    local s=$1 body=$2; shift 2
    curl -s -o "$T/out" -w '%{http_code}' ${s:+-b "PHPSESSID=$s"} -X POST -H 'Content-Type: application/json' "$@" --data "$body" "$URL/api.php"
}
# shellcheck disable=SC2034  # used inside the check strings
OK_HEADERS=(-H 'X-MyCloudUpgrade: 1' -H "Origin: http://127.0.0.1:$PORT" -H 'Sec-Fetch-Site: same-origin')

echo "not logged in:"
check "page asks to log in, shows no controls" 'page "" | grep -q "Please log in" && ! page "" | grep -q mcu_save'
check "API refuses (403)" '[ "$(api "" "{\"action\":\"status\"}" "${OK_HEADERS[@]}")" = 403 ]'
check "unknown session refused" '[ "$(api nosuchsession1 "{\"action\":\"status\"}" "${OK_HEADERS[@]}")" = 403 ]'
check "session without a user refused" 'page emptysession1 | grep -q "login has expired"'

echo "logged in, not an administrator:"
check "page explains why, shows no controls" 'page usersession1 | grep -q "not in the &quot;administrators&quot; group" && ! page usersession1 | grep -q mcu_save'
check "API refuses (403)" '[ "$(api usersession1 "{\"action\":\"status\"}" "${OK_HEADERS[@]}")" = 403 ]'

echo "administrator:"
check "page shows the controls" 'page adminsession1 | grep -q "id=\"mcu_save\""'
check "API answers" '[ "$(api adminsession1 "{\"action\":\"status\"}" "${OK_HEADERS[@]}")" = 200 ] && grep -q "\"ok\":true" "$T/out"'
check "settings saved" '[ "$(api adminsession1 "{\"action\":\"save_settings\",\"restore_ssh_keys\":true,\"restore_profile\":true,\"link_commands\":true,\"commands_source\":\"custom/apps\",\"commands_target\":\"/usr/local/bin\"}" "${OK_HEADERS[@]}")" = 200 ] && grep -q "commands_source=custom/apps" "$T/Nas_Prog/custom/mycloudupgrade.conf"'
check "bad source refused" '[ "$(api adminsession1 "{\"action\":\"save_settings\",\"commands_source\":\"../../etc\",\"commands_target\":\"/usr/local/bin\"}" "${OK_HEADERS[@]}")" = 200 ] && grep -q "\"ok\":false" "$T/out"'
mkdir -p "$T/Nas_Prog/custom/apps"
check "upload through the web server" 'printf "hello" > "$T/up.txt" && [ "$(curl -s -o "$T/out" -w "%{http_code}" -b PHPSESSID=adminsession1 -X POST -H "Content-Type: application/octet-stream" "${OK_HEADERS[@]}" --data-binary @"$T/up.txt" "$URL/api.php?action=upload&path=custom/apps&name=up.txt&offset=0&total=5")" = 200 ] && grep -q "\"done\":true" "$T/out" && [ "$(cat "$T/Nas_Prog/custom/apps/up.txt")" = hello ]'
check "upload refused without login" '[ "$(curl -s -o /dev/null -w "%{http_code}" -X POST "${OK_HEADERS[@]}" --data-binary @"$T/up.txt" "$URL/api.php?action=upload&path=custom/apps&name=x.txt&offset=0&total=5")" = 403 ] && [ ! -e "$T/Nas_Prog/custom/apps/x.txt" ]'
check "upload refused from another site" '[ "$(curl -s -o /dev/null -w "%{http_code}" -b PHPSESSID=adminsession1 -X POST -H "X-MyCloudUpgrade: 1" -H "Origin: https://evil.example" --data-binary @"$T/up.txt" "$URL/api.php?action=upload&path=custom/apps&name=y.txt&offset=0&total=5")" = 403 ] && [ ! -e "$T/Nas_Prog/custom/apps/y.txt" ]'
check "delete through the web server" '[ "$(api adminsession1 "{\"action\":\"delete\",\"path\":\"custom/apps\",\"names\":[\"up.txt\"]}" "${OK_HEADERS[@]}")" = 200 ] && grep -q "\"ok\":true" "$T/out" && [ ! -e "$T/Nas_Prog/custom/apps/up.txt" ]'
check "delete refused from another site" 'printf x > "$T/Nas_Prog/custom/apps/k.txt" && [ "$(api adminsession1 "{\"action\":\"delete\",\"path\":\"custom/apps\",\"names\":[\"k.txt\"]}" -H "X-MyCloudUpgrade: 1" -H "Origin: https://evil.example")" = 403 ] && [ -e "$T/Nas_Prog/custom/apps/k.txt" ]'
dl() { curl -s -D "$T/hdr" -o "$T/dl" -w '%{http_code}' "$@"; }
check "download: no file yet (404)" '[ "$(dl -b PHPSESSID=adminsession1 -H "Sec-Fetch-Site: same-origin" "$URL/download.php?what=keys")" = 404 ]'
check "download: profile as an attachment" 'mkdir -p "$T/Nas_Prog/custom/persist/settings" && printf "export A=1\n" > "$T/Nas_Prog/custom/persist/settings/profile" && [ "$(dl -b PHPSESSID=adminsession1 -H "Sec-Fetch-Site: same-origin" "$URL/download.php?what=profile")" = 200 ] && grep -qi "content-disposition: attachment; filename=\"profile\"" "$T/hdr" && [ "$(cat "$T/dl")" = "export A=1" ]'
check "download: refused without login" '[ "$(dl -H "Sec-Fetch-Site: same-origin" "$URL/download.php?what=profile")" = 403 ] && ! grep -q "export" "$T/dl"'
check "download: refused for non-admins" '[ "$(dl -b PHPSESSID=usersession1 "$URL/download.php?what=profile")" = 403 ]'
check "download: refused from another site" '[ "$(dl -b PHPSESSID=adminsession1 -H "Sec-Fetch-Site: cross-site" "$URL/download.php?what=profile")" = 403 ]'
check "download: only GET" '[ "$(dl -X POST -b PHPSESSID=adminsession1 -H "Sec-Fetch-Site: same-origin" "$URL/download.php?what=profile")" = 403 ]'
check "download: other files refused" '[ "$(dl -b PHPSESSID=adminsession1 -H "Sec-Fetch-Site: same-origin" "$URL/download.php?what=../../../etc/passwd")" = 404 ]'
check "folder test works" 'api adminsession1 "{\"action\":\"test_path\",\"path\":\"custom/nothere\"}" "${OK_HEADERS[@]}" >/dev/null && grep -q "\"exists\":false" "$T/out"'

echo "administrator, but forged from another site:"
check "missing X-MyCloudUpgrade header refused" '[ "$(api adminsession1 "{\"action\":\"status\"}" -H "Origin: http://127.0.0.1:$PORT")" = 403 ]'
check "foreign Origin refused" '[ "$(api adminsession1 "{\"action\":\"status\"}" -H "X-MyCloudUpgrade: 1" -H "Origin: https://evil.example")" = 403 ]'
check "cross-site fetch refused" '[ "$(api adminsession1 "{\"action\":\"status\"}" -H "X-MyCloudUpgrade: 1" -H "Sec-Fetch-Site: cross-site")" = 403 ]'
check "GET refused" '[ "$(curl -s -o /dev/null -w "%{http_code}" -b PHPSESSID=adminsession1 -H "X-MyCloudUpgrade: 1" "$URL/api.php")" = 403 ]'
check "test hooks ignored in the web server" '[ "$(MCU_TEST_USER=root api "" "{\"action\":\"status\"}" "${OK_HEADERS[@]}")" = 403 ]'
check "keepalive: the dashboard's login session gets a new time (once a minute), unchanged" 'touch -d "-5 minutes" "$T/sess/sess_adminsession1"; c=$(cat "$T/sess/sess_adminsession1"); api adminsession1 "{\"action\":\"keepalive\"}" "${OK_HEADERS[@]}" >/dev/null; [ $(( $(date +%s) - $(stat -c %Y "$T/sess/sess_adminsession1") )) -lt 30 ] && [ "$(cat "$T/sess/sess_adminsession1")" = "$c" ]'
check "no PHP errors in the server log" '! grep -qiE "PHP (Warning|Notice|Fatal|Deprecated)" "$T/server.log"'

echo
if [ "$FAILS" -eq 0 ]; then echo "All web server tests passed."; else echo "$FAILS web server test(s) failed."; cat "$T/server.log"; exit 1; fi
