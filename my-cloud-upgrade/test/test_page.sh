#!/usr/bin/env bash
# The settings page itself in a simulated browser (jsdom), served by PHP's web server with a real
# login session: buttons, row selection, delete, uploads, key files, Apply order, idle-timer keep-alive.
#
# Needs: php, node + npm, ssh-keygen, puttygen, and the "bradmin" administrator account described at the
# top of test_web_server.sh. jsdom and jQuery are installed once into ~/.cache/mcu-page-test.
# Usage: ./test/test_page.sh
set -eu
HERE=$(cd "$(dirname "$0")/.." && pwd)
ADMIN=${MCU_TEST_ADMIN:-bradmin}
for c in php node npm ssh-keygen puttygen; do
    command -v "$c" >/dev/null || { echo "Missing: $c (see the top of this file)."; exit 2; }
done
id "$ADMIN" >/dev/null 2>&1 || { echo "Create the test accounts first (see test_web_server.sh)."; exit 2; }

MODS=${XDG_CACHE_HOME:-$HOME/.cache}/mcu-page-test
if [ ! -d "$MODS/node_modules/jsdom" ] || [ ! -d "$MODS/node_modules/jquery" ]; then
    mkdir -p "$MODS"
    (cd "$MODS" && npm install --silent --no-audit --no-fund jsdom@24 jquery@3.5.1 >/dev/null)
fi

T=$(mktemp -d)
PORT=$((20000 + RANDOM % 20000))
cleanup() { [ -n "${PID:-}" ] && kill "$PID" 2>/dev/null; rm -rf "$T"; }
trap cleanup EXIT

# test keys in every format the page reads
mkdir "$T/keys"
ssh-keygen -q -t ed25519 -N '' -C 'me@pc' -f "$T/keys/ed"
ssh-keygen -q -t rsa -b 2048 -N '' -C 'rsa key' -f "$T/keys/rsa"
ssh-keygen -q -t ecdsa -N '' -C 'ec' -f "$T/keys/ec"
ssh-keygen -e -f "$T/keys/rsa.pub" > "$T/keys/rsa.rfc"
puttygen "$T/keys/ed" -O private -o "$T/keys/ed.ppk"
puttygen "$T/keys/rsa" -O private -o "$T/keys/rsa2.ppk" --ppk-param version=2

# NAS-like layout, as in test_web_server.sh
mkdir -p "$T/Nas_Prog/custom/apps" "$T/Nas_Prog/custom/persist.d" "$T/www/apps" "$T/sess"
cp -a "$HERE/src/mycloudupgrade" "$T/Nas_Prog/mycloudupgrade"
ln -s "$T/Nas_Prog/mycloudupgrade/web" "$T/www/apps/mycloudupgrade"
printf 'username|s:%d:"%s";' "${#ADMIN}" "$ADMIN" > "$T/sess/sess_adminsession1"
printf 'commands_source=custom/apps\n' > "$T/Nas_Prog/custom/mycloudupgrade.conf"
php -d session.save_path="$T/sess" -S "127.0.0.1:$PORT" -t "$T/www" > "$T/server.log" 2>&1 &
PID=$!
sleep 1

NODE_PATH="$MODS/node_modules" node "$HERE/test/page.test.js" "http://127.0.0.1:$PORT" "$T/keys"
if grep -qiE "PHP (Warning|Notice|Fatal|Deprecated)" "$T/server.log"; then
    echo "PHP errors in the server log:"; cat "$T/server.log"; exit 1
fi
