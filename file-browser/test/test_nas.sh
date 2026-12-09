#!/usr/bin/env bash
# The File Browser installed into a fake NAS: the App Server's install / enable / disable / remove scripts, the
# API through PHP's web server with a real dashboard session (administrator) and the app's own sign-in (other
# users, checked against /etc/shadow), and - when Playwright is installed - the page in a browser.
#
# Changes the machine it runs on (users fbtadmin, fbtuser, fbtro, fbtdeny; /etc/samba/smb.conf, put back
# afterwards; /mnt/HD/HD_a2/...; /var/www/apps/filebrowser), so run it in a throwaway container, as root,
# with jquery.js in /var/www.   Usage: [PW=/folder/with/node_modules] [BROWSER=firefox] ./test/test_nas.sh
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
NP=/mnt/HD/HD_a2/Nas_Prog
APP="$NP/filebrowser"
DATA="$NP/custom/filebrowser"
V=/mnt/HD/HD_a2
PORT=8099
S=/tmp/fb-sess
FAILS=0
check() { if eval "$2"; then echo "  ok    $1"; else echo "  FAIL  $1"; FAILS=$((FAILS + 1)); fi; }
[ "$(id -u)" = 0 ] || { echo "run as root (in a throwaway container)"; exit 1; }
[ -e /var/www/jquery.js ] || { echo "put jquery.js into /var/www first"; exit 1; }

cleanup() {
    [ -n "${WWW:-}" ] && kill "$WWW" 2>/dev/null
    [ -n "${WEB2:-}" ] && kill "$WEB2" 2>/dev/null
    rm -rf /tmp/fb-web
    [ -x "$APP/clean.sh" ] && sh "$APP/clean.sh"
    rm -rf "$APP" "$DATA" "$S" "$V/FbtShare" "$V/FbtPublic" /var/www/fb-dash.html /tmp/fb-up.bin /tmp/fb-dl /srv/fbt-root
    [ -f /tmp/fb-smb.conf.bak ] && mv /tmp/fb-smb.conf.bak /etc/samba/smb.conf
    for u in fbtadmin fbtuser fbtro fbtdeny; do userdel "$u" 2>/dev/null; done
}
trap cleanup EXIT

# --- users with SHA-512 passwords, as OS 5 keeps them -------------------------------------------------------
grep -q '^administrators:' /etc/group || groupadd administrators
grep -q '^users:' /etc/group || groupadd users
for u in fbtadmin fbtuser fbtro fbtdeny; do
    id "$u" >/dev/null 2>&1 || useradd -M -g users "$u"
    usermod -p "$(php -r 'echo crypt($argv[1], "\$6\$" . bin2hex(random_bytes(8)) . "\$");' "pw-$u")" "$u"
done
usermod -a -G administrators fbtadmin
mkdir -p "$S" /var/www/apps /etc/samba
printf 'username|s:8:"fbtadmin";' > "$S/sess_fbadmin1"
cp "$HERE/test/dash.html" /var/www/fb-dash.html

# --- shares, written the way the dashboard writes them -------------------------------------------------------
[ -f /etc/samba/smb.conf ] && cp /etc/samba/smb.conf /tmp/fb-smb.conf.bak
cat > /etc/samba/smb.conf <<'EOF'
[global]
veto files = /:2eDS_Store/.bin/Network Trash Folder/.systemfile/lost+found/Nas_Prog/mirrored/uploaded/.wdmc/.wdtmp/.AppleDouble/

[FbtPublic]
path = /mnt/HD/HD_a2/FbtPublic
browseable = yes
public = yes
available = yes
guest ok = yes
writable = yes

[FbtShare]
path = /mnt/HD/HD_a2/FbtShare
browseable = yes
public = no
available = yes
read list = "fbtro"
write list = "@administrators","fbtuser"
invalid users = "nobody","fbtdeny"
valid users = "@administrators","fbtuser","fbtro"
EOF
rm -rf "$V/FbtShare" "$V/FbtPublic"
mkdir -p "$V/FbtShare/Docs" "$V/FbtPublic/Music" "$V/FbtShare/.wdmc"
printf 'hello from the share\n' > "$V/FbtShare/readme.txt"
printf 'line 1\nline 2\n' > "$V/FbtShare/Docs/notes.txt"
head -c 200000 /dev/urandom > "$V/FbtShare/Docs/photo.jpg"
printf '#!/bin/sh\necho hi\n' > "$V/FbtShare/Docs/run.sh"
echo "tool" > "$V/FbtShare/Docs/tool"
echo "zip" > "$V/FbtShare/Docs/archive.zip"
head -c 100000 /dev/urandom > "$V/FbtShare/Docs/blob.dat"; printf 'HELLO-STRING-INSIDE' >> "$V/FbtShare/Docs/blob.dat"
mkdir -p /srv/fbt-root && echo "a=1" > /srv/fbt-root/app.conf && chmod 600 /srv/fbt-root/app.conf
# files for the View window's viewers (Markdown, JSON, CSV, HTML, a picture)
rm -rf /srv/fbt-view && mkdir -p /srv/fbt-view/pics
cat > /srv/fbt-view/readme.md <<'MDEOF'
# Model card

Some **bold** text, a [linked note](notes.txt), a [folder](pics/) and [the table](#sizes).

![logo](pics/pic.png)

## Sizes

| Quant | Size |
|:------|-----:|
| Q4_K_M | 4.9 GB |

- [x] tested
- [ ] released

<script>document.title = 'pwned';</script>
<a href="javascript:alert(1)" onclick="alert(2)">bad link</a>
MDEOF
printf 'linked notes\n' > /srv/fbt-view/notes.txt
python3 -c "import base64,sys; sys.stdout.buffer.write(base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='))" > /srv/fbt-view/pics/pic.png
printf '{"a":1,"b":[1,2]}' > /srv/fbt-view/data.json
printf '{oops' > /srv/fbt-view/bad.json
printf 'name;size\nQ4;4.9\n"F;16";16\n' > /srv/fbt-view/data.csv
printf '<h1>Hi</h1><script>parent.document.title="pwned"</script>' > /srv/fbt-view/page.html
printf '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="red"/></svg>' > /srv/fbt-view/logo.svg
echo "thumb" > "$V/FbtShare/.wdmc/x"
echo "pub" > "$V/FbtPublic/public.txt"
chmod -R 777 "$V/FbtShare" "$V/FbtPublic"

echo "install (the App Server's steps)"
rm -rf "$APP" "$DATA" /tmp/fb-pkg; cp -a "$HERE/src/filebrowser" /tmp/fb-pkg
sh /tmp/fb-pkg/install.sh /tmp/fb-pkg "$APP"
check "installed into Nas_Prog" '[ -f "$APP/web/lib.php" ] && [ ! -e /tmp/fb-pkg ]'
sh "$APP/init.sh" "$APP"
sleep 1
runner() { pid=$(cat "$DATA/lists/.runner.pid" 2>/dev/null); [ -n "$pid" ] && grep -q dlrun.php "/proc/$pid/cmdline" 2>/dev/null; }
check "the download lists' runner started (one)" 'runner && [ "$(pgrep -fc "web/dlrun.php")" = 1 ]'
check "page linked" '[ "$(readlink /var/www/apps/filebrowser)" = "$APP/web" ]'

# a second web server: what wget downloads (one that sends slowly, to cancel)
mkdir -p /tmp/fb-web && head -c 2500000 /dev/urandom > /tmp/fb-web/big.bin
cat > /tmp/fb-web/slow.php <<'PHPEOF'
<?php
header('Content-Type: application/octet-stream');
header('Content-Length: 6000000');
for ($i = 0; $i < 60; $i++) { echo str_repeat('x', 100000); flush(); usleep(250000); }
PHPEOF
php -S 127.0.0.1:8096 -t /tmp/fb-web "$HERE/test/ai_fake.php" > /dev/null 2>&1 & WEB2=$!
FB_AI_HF=http://127.0.0.1:8096/hf FB_AI_OLLAMA=http://127.0.0.1:8096/ollama FB_AI_REG=http://127.0.0.1:8096/reg \
php -d short_open_tag=On -d session.save_path="$S" -d upload_max_filesize=0 -d post_max_size=0 -d disable_functions=fnmatch,ctype_digit -S "127.0.0.1:$PORT" -t /var/www > /tmp/fb-www.log 2>&1 & WWW=$!
sleep 1
B="http://127.0.0.1:$PORT"
J=/tmp/fb-cookies
api() { # cookiejar json
    curl -s -b "$1" -c "$1" -H 'X-FileBrowser: 1' -H "Origin: $B" -H 'Content-Type: application/json' -d "$2" "$B/apps/filebrowser/api.php"
}
jq_() { python3 -c "import json,sys; d=json.load(sys.stdin); print(eval(sys.argv[1]))" "$1"; }

echo "API: who may do what"
rm -f $J.*
check "no X-FileBrowser header: refused" 'curl -s -d "{\"action\":\"whoami\"}" "$B/apps/filebrowser/api.php" | grep -q "Request refused"'
check "other site (Origin): refused" 'curl -s -H "X-FileBrowser: 1" -H "Origin: http://evil.example" -d "{\"action\":\"whoami\"}" "$B/apps/filebrowser/api.php" | grep -q "Request refused"'
check "nobody signed in: no user" '[ "$(api $J.none "{\"action\":\"whoami\"}" | jq_ "d[\"user\"]")" = "" ]'
check "nobody signed in: listing refused" 'api $J.none "{\"action\":\"list\",\"loc\":\"s:FbtPublic\",\"path\":\"\"}" | grep -q "sign-in has expired"'
check "nobody signed in: download refused" '[ "$(curl -s -o /dev/null -w "%{http_code}" "$B/apps/filebrowser/dl.php?loc=s:FbtPublic&path=&name=public.txt")" = 403 ]'
echo "PHPSESSID=fbadmin1" > /dev/null
printf '127.0.0.1\tFALSE\t/\tFALSE\t0\tPHPSESSID\tfbadmin1\n' > $J.admin
check "dashboard session: administrator, Root, every volume and share" 'api $J.admin "{\"action\":\"whoami\"}" | jq_ "(d[\"user\"], d[\"admin\"], d[\"how\"], [l[\"id\"] for l in d[\"locations\"]][:2])" | grep -q "('"'"'fbtadmin'"'"', True, '"'"'dashboard'"'"', \['"'"'r:'"'"', '"'"'v:HD_a2'"'"'\])"'
check "administrator works as fbtro: fbtro's shares and rights" '[ "$(api $J.admin "{\"action\":\"whoami\",\"as\":\"fbtro\"}" | jq_ "(d[\"user\"], d[\"real\"], d[\"admin\"], [(l[\"id\"], l[\"access\"]) for l in d[\"locations\"]])")" = "('"'"'fbtro'"'"', '"'"'fbtadmin'"'"', False, [('"'"'v:HD_a2'"'"', '"'"'rw'"'"'), ('"'"'v:HD_a4'"'"', '"'"'rw'"'"'), ('"'"'s:FbtPublic'"'"', '"'"'rw'"'"'), ('"'"'s:FbtShare'"'"', '"'"'ro'"'"')])" ]'
check "... and cannot change FbtShare as fbtro" 'api $J.admin "{\"action\":\"mkdir\",\"as\":\"fbtro\",\"loc\":\"s:FbtShare\",\"path\":\"\",\"name\":\"x\"}" | grep -q "only read"'
check "... nor download from a share fbtdeny cannot open, as fbtdeny" '[ "$(curl -s -b $J.admin -o /dev/null -w "%{http_code}" "$B/apps/filebrowser/dl.php?loc=s:FbtShare&path=&name=readme.txt&as=fbtdeny")" = 404 ]'
check "wrong password: refused" 'api $J.user "{\"action\":\"signin\",\"user\":\"fbtuser\",\"pass\":\"nope\"}" | grep -q "Wrong user name or password"'
check "right password: signed in" 'api $J.user "{\"action\":\"signin\",\"user\":\"fbtuser\",\"pass\":\"pw-fbtuser\"}" | grep -q "\"ok\":true" && grep -q fb_auth $J.user'
check "cookie: HttpOnly, SameSite=Strict" 'curl -s -D - -o /dev/null -H "X-FileBrowser: 1" -H "Content-Type: application/json" -d "{\"action\":\"signin\",\"user\":\"fbtro\",\"pass\":\"pw-fbtro\"}" "$B/apps/filebrowser/api.php" | grep -i "set-cookie: fb_auth" | grep -qi "httponly.*samesite=strict"'
api $J.ro '{"action":"signin","user":"fbtro","pass":"pw-fbtro"}' > /dev/null
api $J.deny '{"action":"signin","user":"fbtdeny","pass":"pw-fbtdeny"}' > /dev/null
check "fbtuser: the volumes (as Linux allows), FbtPublic + FbtShare (read/write)" '[ "$(api $J.user "{\"action\":\"whoami\"}" | jq_ "[(l[\"id\"], l[\"access\"]) for l in d[\"locations\"]]")" = "[('"'"'v:HD_a2'"'"', '"'"'rw'"'"'), ('"'"'v:HD_a4'"'"', '"'"'rw'"'"'), ('"'"'s:FbtPublic'"'"', '"'"'rw'"'"'), ('"'"'s:FbtShare'"'"', '"'"'rw'"'"')]" ]'
check "fbtro: FbtShare read only" 'api $J.ro "{\"action\":\"whoami\"}" | jq_ "[(l[\"id\"], l[\"access\"]) for l in d[\"locations\"]]" | grep -q "('"'"'s:FbtShare'"'"', '"'"'ro'"'"')"'
check "fbtdeny: no FbtShare" '! api $J.deny "{\"action\":\"whoami\"}" | grep -q FbtShare'
check "fbtdeny: listing FbtShare refused" 'api $J.deny "{\"action\":\"list\",\"loc\":\"s:FbtShare\",\"path\":\"\"}" | grep -q "not available to you"'
check "fbtdeny: download from FbtShare refused" '[ "$(curl -s -b $J.deny -o /dev/null -w "%{http_code}" "$B/apps/filebrowser/dl.php?loc=s:FbtShare&path=&name=readme.txt")" = 404 ]'
check "fbtro: new folder refused" 'api $J.ro "{\"action\":\"mkdir\",\"loc\":\"s:FbtShare\",\"path\":\"\",\"name\":\"x\"}" | grep -q "only read"'
check "fbtuser: .. refused" 'api $J.user "{\"action\":\"list\",\"loc\":\"s:FbtShare\",\"path\":\"../Nas_Prog\"}" | grep -q "not allowed"'
check "fbtuser: hidden .wdmc not listed" '! api $J.user "{\"action\":\"list\",\"loc\":\"s:FbtShare\",\"path\":\"\"}" | grep -q wdmc'
check "fbtuser: the volume, as Linux allows" 'api $J.user "{\"action\":\"list\",\"loc\":\"v:HD_a2\",\"path\":\"\"}" | grep -q "\"n\":\"FbtShare\""'
check "fbtdeny: FbtShare through the volume refused too (Samba's rules for the share)" 'api $J.deny "{\"action\":\"list\",\"loc\":\"v:HD_a2\",\"path\":\"FbtShare\"}" | grep -q "FbtShare.* is not open to fbtdeny"'
check "fbtro: FbtShare through the volume stays read only" 'api $J.ro "{\"action\":\"mkdir\",\"loc\":\"v:HD_a2\",\"path\":\"FbtShare\",\"name\":\"x\"}" | grep -q "read only for fbtro"'
check "only shares (Panel settings): no volume for users" 'api $J.admin "{\"action\":\"app_config\",\"others\":\"shares\"}" > /dev/null && api $J.user "{\"action\":\"list\",\"loc\":\"v:HD_a2\",\"path\":\"\"}" | grep -q "not available"; r=$?; api $J.admin "{\"action\":\"app_config\",\"others\":\"volumes\"}" > /dev/null; [ $r = 0 ]'
check "... which only administrators set" 'api $J.user "{\"action\":\"app_config\",\"others\":\"system\"}" | grep -q "Only administrators"'
check "download with resume (Range)" '[ "$(curl -s -b $J.user -H "Range: bytes=6-9" "$B/apps/filebrowser/dl.php?loc=s:FbtShare&path=&name=readme.txt")" = "from" ]'
check "several as a tar: the exact size is sent first (the browser shows progress)" 'curl -s -b $J.user -D /tmp/fb-h -o /tmp/fb-t.tar "$B/apps/filebrowser/dl.php?loc=s:FbtShare&path=&names[]=Docs&names[]=readme.txt" && [ "$(sed -n "s/^Content-Length: *\([0-9]*\).*/\1/Ip" /tmp/fb-h)" = "$(stat -c %s /tmp/fb-t.tar)" ] && tar -tf /tmp/fb-t.tar | grep -q Docs/notes.txt'
check "inline text is text/plain, nosniff" 'curl -s -b $J.user -D - -o /dev/null "$B/apps/filebrowser/dl.php?loc=s:FbtShare&path=&name=readme.txt&inline=1" | grep -qi "content-type: text/plain"'
check "an .html file is never shown as a page" 'echo "<script>x</script>" > "$V/FbtPublic/a.html"; curl -s -b $J.user -D - -o /dev/null "$B/apps/filebrowser/dl.php?loc=s:FbtPublic&path=&name=a.html&inline=1" | grep -qi "content-type: text/plain"'
check "users cannot work as someone else" 'api $J.user "{\"action\":\"whoami\",\"as\":\"fbtadmin\"}" | grep -q "Only administrators"'
check "upload pieces as a form (multipart)" 'id=$(api $J.user "{\"action\":\"upload_start\",\"loc\":\"s:FbtPublic\",\"path\":\"\",\"name\":\"form.txt\",\"size\":5}" | jq_ "d[\"upload\"][\"id\"]"); printf hello > /tmp/fb-piece; curl -s -b $J.user -H "X-FileBrowser: 1" -F "chunk=@/tmp/fb-piece" "$B/apps/filebrowser/api.php?action=upload_chunk&id=$id&offset=0" | grep -q "\"have\":5" && api $J.user "{\"action\":\"upload_finish\",\"id\":\"$id\"}" | grep -q ok && [ "$(cat "$V/FbtPublic/form.txt")" = hello ]'
check "file info for users: no changes" 'api $J.user "{\"action\":\"info\",\"loc\":\"s:FbtShare\",\"path\":\"\",\"name\":\"readme.txt\"}" | jq_ "(d[\"info\"][\"size\"], d[\"info\"][\"canChange\"])" | grep -qx "(21, False)" && api $J.user "{\"action\":\"chattr\",\"loc\":\"s:FbtShare\",\"path\":\"\",\"name\":\"readme.txt\",\"mode\":\"0600\"}" | grep -q "Only administrators"'
mkdir -p /var/www/fbt-x && cp "$APP"/web/*.php /var/www/fbt-x/
sed -i "s/^define('FB_BUILD', [0-9]*);/define('FB_BUILD', 2);/" /var/www/fbt-x/lib.php
check "older lib.php still cached after an update: says reload" 'curl -s -b $J.admin -H "X-FileBrowser: 1" -H "Origin: $B" -d "{\"action\":\"whoami\"}" "$B/fbt-x/api.php" | grep -q "just updated"'
cp "$APP"/web/lib.php /var/www/fbt-x/lib.php && echo "nosuch_function();" >> /var/www/fbt-x/lib.php
check "a PHP error is answered as text the page can show" 'curl -s -b $J.admin -H "X-FileBrowser: 1" -H "Origin: $B" -d "{\"action\":\"whoami\"}" "$B/fbt-x/api.php" | grep -q "PHP error on the NAS: Uncaught Error: Call to undefined function nosuch_function()"'
rm -rf /var/www/fbt-x
check "signed out: refused again" 'api $J.deny "{\"action\":\"signout\"}" >/dev/null; api $J.deny "{\"action\":\"whoami\"}" | jq_ "d[\"user\"]" | grep -qx ""'

check "the badge's count does not keep the dashboard's login alive, a real request does" 'touch -d "-5 min" "$S/sess_fbadmin1"; t=$(stat -c %Y "$S/sess_fbadmin1"); api $J.admin "{\"action\":\"dl_counts\"}" | grep -q "\"total\":0" && [ "$(stat -c %Y "$S/sess_fbadmin1")" = "$t" ] && api $J.admin "{\"action\":\"jobs\"}" >/dev/null && [ "$(stat -c %Y "$S/sess_fbadmin1")" != "$t" ]'
if [ -n "${PW:-}" ] && [ -d "$PW/node_modules/playwright" ]; then
    echo "the page in a browser"
    head -c 9500000 /dev/urandom > /tmp/fb-up.bin
    mkdir -p /tmp/fb-dl
    touch -d '-20 min' "$S/sess_fbadmin1"                    # as if the dashboard had not been used for a while
    NODE_PATH="$PW/node_modules" node "${UI_TEST:-$HERE/test/ui.test.js}" "$B" || FAILS=$((FAILS + 1))
    check "uploaded in pieces: same bytes, belongs to the chosen owner (fbtuser)" 'cmp -s /tmp/fb-up.bin "$V/FbtShare/Docs/fb-up.bin" && [ "$(stat -c %U "$V/FbtShare/Docs/fb-up.bin")" = fbtuser ] && ! ls -a "$V/FbtShare/Docs" | grep -q fb-upload'
    check "web server refused a big piece (413): smaller pieces, same bytes, the new name" 'cmp -s /tmp/fb-up.bin "$V/FbtPublic/Music/renamed.bin"'
    check "rights changed in the properties (0640)" '[ "$(stat -c %a "$V/FbtShare/readme.txt")" = 640 ]'
    check "copied by the background job" 'cmp -s "$V/FbtShare/readme.txt" "$V/FbtPublic/Music/readme.txt"'
    check "downloaded file is the same" 'cmp -s /tmp/fb-dl/readme.txt "$V/FbtShare/readme.txt"'
    check "downloaded several as a tar" 'tar -tf /tmp/fb-dl/several.tar | grep -q "Docs/notes.txt"'
    check "Ctrl+C / Ctrl+V copied notes.txt; Ctrl+X / Ctrl+V moved archive.zip" '[ -f "$V/FbtPublic/notes.txt" ] && [ -f "$V/FbtShare/Docs/notes.txt" ] && [ -f "$V/FbtPublic/archive.zip" ] && [ ! -e "$V/FbtShare/Docs/archive.zip" ]'
    check "Dual F5 copied readme.txt to the other panel, owned by the chosen user" '[ -f "$V/FbtPublic/readme.txt" ] && [ "$(stat -c %U "$V/FbtPublic/readme.txt")" = fbtuser ] && [ "$(stat -c %U "$V/FbtPublic/readme (2).txt")" = fbtadmin ]'
    check "tabs, favourites and Dual kept in the settings" 'grep -q "\"favs\":\[{\"loc\":\"s:FbtShare\",\"path\":\"Docs\"}" "$DATA/users/fbtadmin.json" && grep -q "\"lock\":\"newtab\"" "$DATA/users/fbtadmin.json"'
    check "wget: downloaded into FbtPublic, owned by the chosen user (fbtuser)" 'cmp -s /tmp/fb-web/big.bin "$V/FbtPublic/big.bin" && [ "$(stat -c %U "$V/FbtPublic/big.bin")" = fbtuser ]'
    check "wget cancelled: nothing left behind" '[ ! -e "$V/FbtPublic/slow.bin" ] && ! ls -a "$V/FbtPublic" | grep -q "fb-wget"'
    check "Hugging Face: the ticked files (README.md, tiny-Q4.gguf, sub/config.json), not the unticked one" '[ -f "$V/FbtPublic/tiny-gguf/README.md" ] && [ "$(stat -c %s "$V/FbtPublic/tiny-gguf/tiny-Q4.gguf")" = 300000 ] && [ -f "$V/FbtPublic/tiny-gguf/sub/config.json" ] && [ ! -e "$V/FbtPublic/tiny-gguf/tiny-Q8.gguf" ]'
    check "Ollama: three parts in blobs and the manifest of tinyllm:latest" '[ "$(ls "$V/FbtPublic/blobs" | grep -c "^sha256-")" = 3 ] && [ -f "$V/FbtPublic/manifests/registry.ollama.ai/library/tinyllm/latest" ]'
    check "download list: the runner downloaded both items into FbtPublic/Music" 'cmp -s /tmp/fb-web/big.bin "$V/FbtPublic/Music/list-big.bin" && cmp -s /tmp/fb-web/big.bin "$V/FbtPublic/Music/list-b2.bin" && ! ls -a "$V/FbtPublic/Music" | grep -q fb-wget'
    check "the dashboard login kept fresh by the app (its session file touched)" '[ -n "$(find "$S" -name "sess_fbadmin1" -mmin -15)" ]'
    check "edited text saved" 'grep -q "edited in the browser" "$V/FbtShare/Docs/notes.txt"'
    check "settings saved per user" 'grep -q "\"owner\":false" "$DATA/users/fbtadmin.json"'
    check "a dragged column width saved" 'grep -q "\"widths\":{\"size\":1[0-9][0-9]" "$DATA/users/fbtadmin.json" || { grep -o "\"widths\":[^}]*}" "$DATA/users/fbtadmin.json"; false; }'
else
    echo "(browser test skipped: set PW to a folder with node_modules/playwright)"
fi

echo "disable / remove"
sh "$APP/stop.sh" "$APP"
check "disabled: page gone, the lists' runner ended" '[ ! -e /var/www/apps/filebrowser ] && sleep 1 && ! runner'
sh "$APP/start.sh" "$APP"
sleep 1
check "enabled again, the runner too" '[ -L /var/www/apps/filebrowser ] && runner'
sh "$APP/clean.sh" "$APP"
check "clean: page gone, settings kept, runner ended" '[ ! -e /var/www/apps/filebrowser ] && [ -d "$DATA" ] && sleep 1 && ! runner'
sh "$APP/remove.sh" "$APP"
check "removed: app folder gone" '[ ! -e "$APP" ]'

echo
if [ "$FAILS" -eq 0 ]; then echo "All NAS tests passed."; else echo "$FAILS NAS test(s) failed."; exit 1; fi
