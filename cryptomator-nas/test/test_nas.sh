#!/usr/bin/env bash
# End-to-end test of the whole app on a simulated My Cloud: the built .bin is installed like the App Server does it,
# the page and API are served by PHP's web server with a real dashboard-style login session, vaults are created,
# unlocked (real FUSE mounts), shared with Samba, changed and locked.
#
# !! Run this only on a throw-away Linux VM, as root: it creates /mnt/HD/HD_a2, users, groups and a test
#    /etc/samba/smb.conf, registers qemu for ARM programs and mounts FUSE file systems. !!
#
# Needs (Debian/Ubuntu): php-cli curl samba smbclient qemu-user binfmt-support libc6-armhf-cross zlib1g:armhf (copy
# libz.so.1 into /usr/arm-linux-gnueabihf/lib), python3, and node + npm for the browser test (Playwright).
# Usage: sudo ./test/test_nas.sh dist/MyCloudEX2Ultra_cryptomator_<version>.bin
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
BIN=${1:?usage: test_nas.sh <package.bin>}
[ "$(id -u)" = 0 ] || { echo "run as root (on a throw-away VM)"; exit 2; }
NP=/mnt/HD/HD_a2/Nas_Prog
PORT=8099
FAILS=0
check() { if eval "$2"; then echo "  ok    $1"; else echo "  FAIL  $1"; FAILS=$((FAILS + 1)); fi; }
api() {
    curl -s -m 300 -b "PHPSESSID=${SESS:-adminsession1}" -X POST -H 'Content-Type: application/json' -H 'X-Cryptomator: 1' \
        -H "Origin: http://127.0.0.1:$PORT" -H 'Sec-Fetch-Site: same-origin' --data "$1" "http://127.0.0.1:$PORT/apps/cryptomator/api.php"
}
# test_fs.sh as the vault user: DONE and no FAIL line (those are printed)
fs_ok() {
    local o
    o=$(sudo -u yonevelt bash "$HERE/test/test_fs.sh" "$1" /tmp 2>&1)
    echo "$o" | grep '^FAIL' >&2
    echo "$o" | grep -qx DONE && ! echo "$o" | grep -q '^FAIL'
}
json() { python3 -c "import json,sys; d=json.load(sys.stdin); print(eval(sys.argv[1]))" "$1"; }

echo "== fake NAS"
getent group admins >/dev/null || groupadd -g 2002 admins
getent group administrators >/dev/null || groupadd administrators
id yonevelt >/dev/null 2>&1 || useradd -u 1001 -g admins -M -s /bin/sh yonevelt
usermod -aG administrators yonevelt
id cvguest >/dev/null 2>&1 || useradd -M -s /bin/sh cvguest
mkdir -p /mnt/HD/HD_a2/Public /mnt/HD/HD_a2/Private "$NP" /tmp/smb/private /tmp/smb/lock /tmp/smb/state /tmp/smb/cache /tmp/smb/pid /tmp/smb/log /run/samba/ncalrpc
chmod 777 /mnt/HD/HD_a2/Public /mnt/HD/HD_a2/Private
# ARM programs through qemu with the ARM libraries, like on an ARM NAS
cat > /usr/local/bin/qemu-arm-nas <<'EOF'
#!/bin/sh
QEMU_LD_PREFIX=/usr/arm-linux-gnueabihf QEMU_CPU=cortex-a9 exec /usr/bin/qemu-arm "$@"
EOF
chmod 755 /usr/local/bin/qemu-arm-nas
mount | grep -q binfmt_misc || mount -t binfmt_misc binfmt_misc /proc/sys/fs/binfmt_misc
for f in /proc/sys/fs/binfmt_misc/qemu-arm*; do [ -e "$f" ] && [ "$(basename "$f")" != qemu-arm-nas ] && echo -1 > "$f"; done
[ -e /proc/sys/fs/binfmt_misc/qemu-arm-nas ] || echo ':qemu-arm-nas:M::\x7fELF\x01\x01\x01\x00\x00\x00\x00\x00\x00\x00\x00\x00\x02\x00\x28\x00:\xff\xff\xff\xff\xff\xff\xff\x00\xff\xff\xff\xff\xff\xff\xff\xff\xfe\xff\xff\xff:/usr/local/bin/qemu-arm-nas:' > /proc/sys/fs/binfmt_misc/register
cat > /etc/samba/smb.conf <<'EOF'
[global]
        workgroup = TEST
        security = USER
        map to guest = Bad User
        passdb backend = smbpasswd:/tmp/smb/private/smbpasswd
        private dir = /tmp/smb/private
        lock directory = /tmp/smb/lock
        state directory = /tmp/smb/state
        cache directory = /tmp/smb/cache
        pid directory = /tmp/smb/pid
        log file = /tmp/smb/log/%m.log
        smb ports = 1445
        create mask = 0777
        directory mask = 0777
        force create mode = 0777
        force directory mode = 0777
        ea support = No
        strict allocate = Yes
        load printers = No
        disable spoolss = Yes

[Public]
        guest ok = Yes
        path = /mnt/HD/HD_a2/Public
        read only = No

[Private]
        path = /mnt/HD/HD_a2/Private
        valid users = yonevelt
        read only = No
EOF
pkill smbd; sleep 1; smbd -D
(echo smbpass1; echo smbpass1) | smbpasswd -s -a yonevelt >/dev/null

echo "== install $BIN"
[ -d "$NP/cryptomator" ] && { sh "$NP/cryptomator/clean.sh"; sh "$NP/cryptomator/remove.sh" "$NP/cryptomator"; }
W=$(mktemp -d)
tail -c +205 "$BIN" | tar -xz -C "$W"
sh "$W/cryptomator/install.sh" "$W/cryptomator" "$NP/cryptomator" && sh "$NP/cryptomator/init.sh" "$NP/cryptomator"
rm -rf "$W"
S=$(mktemp -d)
printf 'username|s:8:"yonevelt";' > "$S/sess_adminsession1"
printf 'username|s:7:"cvguest";' > "$S/sess_usersession1"
php -d session.save_path="$S" -S "127.0.0.1:$PORT" -t /var/www > /tmp/cv-www.log 2>&1 &
WWW=$!
trap 'kill $WWW 2>/dev/null' EXIT
sleep 1

echo "== access control"
check "non-admin refused" '[ "$(SESS=usersession1 api "{\"action\":\"status\"}" | json "d[\"ok\"]")" = False ]'
check "foreign origin refused" '[ "$(curl -s -o /dev/null -w "%{http_code}" -b PHPSESSID=adminsession1 -X POST -H "X-Cryptomator: 1" -H "Origin: https://evil.example" --data "{\"action\":\"status\"}" http://127.0.0.1:$PORT/apps/cryptomator/api.php)" = 403 ]'
check "status" '[ "$(api "{\"action\":\"status\"}" | json "d[\"status\"][\"app_ok\"]")" = True ]'
check "browse lists shares" 'api "{\"action\":\"browse\",\"path\":\"\"}" | grep -q "\"Private\""'
check "Nas_Prog refused" 'api "{\"action\":\"browse\",\"path\":\"/mnt/HD/HD_a2/Nas_Prog\"}" | grep -q "\"ok\":false"'

echo "== create, unlock, share, lock"
NAME="Test Vault $$"
R=$(api "{\"action\":\"create\",\"name\":\"$NAME\",\"parent\":\"/mnt/HD/HD_a2/Private\",\"user\":\"yonevelt\",\"password\":\"test password 1\",\"recovery_key\":true,\"mount\":{\"mode\":\"auto\"},\"share\":{\"enabled\":true,\"name\":\"TV$$\",\"users\":\"yonevelt\",\"browseable\":true}}")
ID=$(echo "$R" | json 'd.get("id","")')
KEY=$(echo "$R" | json 'd.get("recovery_key","")')
check "created, owned by yonevelt" '[ -n "$ID" ] && [ "$(stat -c %U "/mnt/HD/HD_a2/Private/$NAME/vault.cryptomator")" = yonevelt ]'
check "recovery key has 44 words" '[ "$(echo $KEY | wc -w)" = 44 ]'
check "wrong password refused" 'api "{\"action\":\"unlock\",\"id\":\"$ID\",\"password\":\"nope nope\"}" | grep -q "Wrong password"'
check "nothing left mounted" '! grep -q "/mnt/cryptomator/" /proc/mounts'
check "unlock" '[ "$(api "{\"action\":\"unlock\",\"id\":\"$ID\",\"password\":\"test password 1\"}" | json "d[\"state\"][\"state\"]")" = unlocked ]'
MP="/mnt/cryptomator/$NAME"
check "mounted as fuse.cryptomator" 'grep -q "fuse.cryptomator" /proc/mounts'
check "share in smb.conf" 'grep -q "^\[TV$$\]" /etc/samba/smb.conf'
check "file operations (test_fs.sh)" 'fs_ok "$MP"'
check "Samba upload into the share" 'echo hello > /tmp/cv-smb.txt && smbclient -p 1445 "//127.0.0.1/TV$$" -U yonevelt%smbpass1 -c "put /tmp/cv-smb.txt smb.txt" >/dev/null 2>&1 && [ "$(cat "$MP/smb.txt")" = hello ]'
check "test access" 'api "{\"action\":\"test\",\"id\":\"$ID\"}" | grep -q "\"ok\":true"'
(cd "$MP" && sleep 6) &
BUSY=$!
sleep 1
check "busy lock refused, share kept" 'api "{\"action\":\"lock\",\"id\":\"$ID\"}" | grep -q "\"busy\":true" && grep -q "^\[TV$$\]" /etc/samba/smb.conf'
wait "$BUSY"   # not a plain "wait": that would also wait for the web server
check "lock" 'api "{\"action\":\"lock\",\"id\":\"$ID\"}" | grep -q "\"ok\":true" && ! grep -q "TV$$" /etc/samba/smb.conf && [ ! -e "$MP" ]'

echo "== password, recovery key, settings"
check "change password (the old masterkey backup offered for deleting)" 'api "{\"action\":\"change_password\",\"id\":\"$ID\",\"old\":\"test password 1\",\"new\":\"test password 2\"}" | grep -q "\"ok\":true.*\"backups\":1"'
check "same recovery key" '[ "$(api "{\"action\":\"recovery_key\",\"id\":\"$ID\",\"password\":\"test password 2\"}" | json "d[\"recovery_key\"]")" = "$KEY" ]'
check "recover with the key" 'api "{\"action\":\"recover\",\"id\":\"$ID\",\"recovery_key\":\"$KEY\",\"new\":\"test password 3\"}" | grep -q "\"ok\":true.*\"backups\":2"'
VDIR=$(api '{"action":"status"}' | json "[v['path'] for v in d['status']['vaults'] if v['id']=='$ID'][0]")
cp "$VDIR/masterkey.cryptomator" "$VDIR/masterkey.cryptomator.CAFE0001.bkup"      # a copy of the current one: harmless, stays
check "delete the old masterkey backups: only those that open with an old key go" 'api "{\"action\":\"delete_key_backups\",\"id\":\"$ID\"}" | grep -q "Deleted 2 old masterkey backups" && [ "$(ls "$VDIR"/masterkey.cryptomator.*.bkup)" = "$VDIR/masterkey.cryptomator.CAFE0001.bkup" ] && [ -s "$VDIR/masterkey.cryptomator" ]'
check "... nothing left to delete" 'api "{\"action\":\"delete_key_backups\",\"id\":\"$ID\"}" | grep -q "There is no old masterkey backup"'
mkdir -p "/mnt/HD/HD_a2/Private/Plain$$" && chmod 777 "/mnt/HD/HD_a2/Private/Plain$$"
check "custom mount point" 'api "{\"action\":\"save\",\"id\":\"$ID\",\"mount\":{\"mode\":\"custom\",\"path\":\"/mnt/HD/HD_a2/Private/Plain$$\"}}" | grep -q "\"ok\":true"'
check "unlock there, data still there" 'api "{\"action\":\"unlock\",\"id\":\"$ID\",\"password\":\"test password 3\"}" | grep -q unlocked && [ "$(cat "/mnt/HD/HD_a2/Private/Plain$$/smb.txt")" = hello ]'
check "stop.sh locks everything" 'sh "$NP/cryptomator/stop.sh" && sleep 2 && ! grep -q "Plain$$" /proc/mounts && ! grep -q "cryptomator-vaults" /etc/samba/smb.conf'
check "remove from list keeps files" 'api "{\"action\":\"remove\",\"ids\":[\"$ID\"]}" | grep -q "\"ok\":true" && [ -f "/mnt/HD/HD_a2/Private/$NAME/vault.cryptomator" ]'
check "open existing" 'api "{\"action\":\"add_existing\",\"path\":\"/mnt/HD/HD_a2/Private/$NAME\",\"user\":\"yonevelt\"}" | grep -q "\"ok\":true"'
echo "== YubiKey (simulated key: test/yk_sim.py; the installed cm-yk replaced by its test build)"
YKS=/tmp/cv-yk.sock
gcc -Os -Wall -Wextra -Werror -DCMYK_SIM -DCMYK_SIM_SOCK="\"$YKS\"" -o "$NP/cryptomator/bin/cm-yk" "$HERE/helper/cm-yk.c"
rm -f "$YKS"
yk_hmac() { python3 -c "import hmac,hashlib,sys; print(hmac.new(bytes.fromhex(sys.argv[1]), bytes.fromhex(sys.argv[2]), hashlib.sha1).hexdigest())" "$1" "$2"; }
check "no key: status says so" '[ "$(api "{\"action\":\"status\"}" | json "d[\"status\"][\"yubikey\"]")" = 0 ]'
python3 "$HERE/test/yk_sim.py" "$YKS" > /dev/null 2>&1 & YKSIM=$!
trap 'kill $WWW $YKSIM 2>/dev/null' EXIT
for _ in $(seq 50); do [ -S "$YKS" ] && break; sleep 0.1; done
check "key plugged in" '[ "$(api "{\"action\":\"yk_present\"}" | json "d[\"present\"]")" = 1 ] && [ "$(api "{\"action\":\"status\"}" | json "d[\"status\"][\"yubikey\"]")" = 1 ]'
check "key status: firmware, empty slot 2" '[ "$(api "{\"action\":\"yk_status\"}" | json "(d[\"present\"], d[\"keys\"][0][\"version\"], d[\"keys\"][0][\"slot2\"][\"configured\"])")" = "(1, '"'"'5.4.3'"'"', False)" ]'
SEED=$(api '{"action":"yk_seed"}' | json 'd["seed"]')
check "generated seed: 20 bytes" 'echo "$SEED" | grep -qE "^[0-9a-f]{40}$"'
check "bad seed refused" 'api "{\"action\":\"yk_program\",\"slot\":2,\"seed\":\"12zz\"}" | grep -q "40 hex digits"'
check "configure slot 2 (written and tested against the seed)" 'api "{\"action\":\"yk_program\",\"slot\":2,\"seed\":\"$SEED\"}" | grep -q "\"ok\":true"'
check "slot in use: not replaced unless confirmed" 'api "{\"action\":\"yk_program\",\"slot\":2,\"seed\":\"$SEED\"}" | grep -q "slot 2 is in use"'
check "use current setting: slot 2 answers" 'api "{\"action\":\"yk_test\",\"slot\":2}" | grep -q "\"ok\":true" && api "{\"action\":\"yk_test\",\"slot\":1}" | grep -q "slot 1 did not answer"'
YN="YubiKey Vault $$"
yk_chal() { python3 -c "import json,sys; print([v for v in json.load(open(sys.argv[1])) if v['id']==sys.argv[2]][0]['challenge'])" "$NP/custom/cryptomator/vaults.json" "$1" 2>/dev/null; }
OID=$(python3 -c "import json,sys; print([v for v in json.load(open(sys.argv[1])) if v['name']==sys.argv[2]][0]['id'])" "$NP/custom/cryptomator/vaults.json" "$NAME")
check "every vault has a challenge (older lists get one), nothing says which use a key" '[ -n "$(yk_chal "$OID")" ] && ! grep -q "\"yubikey\"\|\"slot\"\|\"phrase\"" "$NP/custom/cryptomator/vaults.json"'
R=$(api "{\"action\":\"create\",\"name\":\"$YN\",\"parent\":\"/mnt/HD/HD_a2/Private\",\"user\":\"yonevelt\",\"password\":\"\",\"yubikey_slot\":2,\"recovery_key\":true,\"mount\":{\"mode\":\"auto\"}}")
YID=$(echo "$R" | json 'd.get("id","")')
YKEY=$(echo "$R" | json 'd.get("recovery_key","")')
CHAL=$(yk_chal "$YID")
check "created with the YubiKey only (slot 2)" '[ -n "$YID" ] && echo "$CHAL" | grep -qE "^[0-9a-f]{64}$"'
check "unlock with slot 2" '[ "$(api "{\"action\":\"unlock\",\"id\":\"$YID\",\"password\":\"\",\"yubikey_slot\":2}" | json "d[\"state\"][\"state\"]")" = unlocked ]'
check "lock" 'api "{\"action\":\"lock\",\"id\":\"$YID\"}" | grep -q "\"ok\":true"'
check "slot 1 (empty): the key says so" 'api "{\"action\":\"unlock\",\"id\":\"$YID\",\"password\":\"\",\"yubikey_slot\":1}" | grep -q "slot 1 did not answer"'
check "no slot, nothing typed: refused" 'api "{\"action\":\"unlock\",\"id\":\"$YID\",\"password\":\"\"}" | grep -q "enter a password"'
check "the password is the response in hex: opens without the key too (as on a PC)" '[ "$(api "{\"action\":\"unlock\",\"id\":\"$YID\",\"password\":\"$(yk_hmac $SEED $CHAL)\"}" | json "d[\"state\"][\"state\"]")" = unlocked ] && api "{\"action\":\"lock\",\"id\":\"$YID\"}" | grep -q "\"ok\":true"'
check "change password: YubiKey + password" 'api "{\"action\":\"change_password\",\"id\":\"$YID\",\"old\":\"\",\"old_yubikey_slot\":2,\"new\":\"my phrase\",\"new_yubikey_slot\":2}" | grep -q "\"ok\":true"'
CHAL2=$(yk_chal "$YID")
check "... with a new challenge" '[ -n "$CHAL2" ] && [ "$CHAL2" != "$CHAL" ]'
# the list could not be saved after the vault's key changed (or the NAS lost power then): it is completed later
yk_edit() { python3 - "$NP/custom/cryptomator/vaults.json" "$YID" "$1" <<'PYEOF'
import json, sys, hashlib, time
f, vid, what = sys.argv[1:4]
l = json.load(open(f))
for v in l:
    if v['id'] != vid: continue
    cur = hashlib.sha256(open(v['path'] + '/masterkey.cryptomator', 'rb').read()).hexdigest()
    if what == 'changed':      # as left by a change whose list was not saved: the old challenge, the new one pending
        v['pending'] = {'challenge': v['challenge'], 'before': '0' * 64, 'at': int(time.time())}
        v['challenge'] = 'ab' * 32
    elif what == 'unchanged':  # a change that never happened (the masterkey file is as before), 11 minutes ago
        v['pending'] = {'challenge': 'cd' * 32, 'before': cur, 'at': int(time.time()) - 660}
    elif what == 'running':    # a change still running
        v['pending'] = {'challenge': 'ef' * 32, 'before': cur, 'at': int(time.time())}
json.dump(l, open(f, 'w'))
PYEOF
}
pending() { grep -q '"pending"' "$NP/custom/cryptomator/vaults.json"; }
yk_edit changed; api '{"action":"status"}' > /dev/null
check "key changed but the list not saved: the next read takes the new challenge (the masterkey file changed)" '[ "$(yk_chal "$YID")" = "$CHAL2" ] && ! pending'
yk_edit running; api '{"action":"status"}' > /dev/null
check "... a change still running is left alone" '[ "$(yk_chal "$YID")" = "$CHAL2" ] && pending'
yk_edit unchanged; api '{"action":"status"}' > /dev/null
check "... a change that did not happen is dropped after 10 minutes" '[ "$(yk_chal "$YID")" = "$CHAL2" ] && ! pending'
check "a wrong old key: nothing changes, nothing pending" 'api "{\"action\":\"change_password\",\"id\":\"$YID\",\"old\":\"nope\",\"old_yubikey_slot\":2,\"new\":\"x y z w\",\"new_yubikey_slot\":2}" | grep -q "Wrong password" && [ "$(yk_chal "$YID")" = "$CHAL2" ] && ! pending'
check "wrong typed part: just \"Wrong password.\"" '[ "$(api "{\"action\":\"unlock\",\"id\":\"$YID\",\"password\":\"other\",\"yubikey_slot\":2}" | json "d[\"error\"]")" = "Wrong password." ]'
check "recovery key with slot 2 + password" '[ "$(api "{\"action\":\"recovery_key\",\"id\":\"$YID\",\"password\":\"my phrase\",\"yubikey_slot\":2}" | json "d[\"recovery_key\"]")" = "$YKEY" ]'
check "the whole password typed: response + password" '[ "$(api "{\"action\":\"recovery_key\",\"id\":\"$YID\",\"password\":\"$(yk_hmac $SEED $CHAL2)my phrase\"}" | json "d[\"recovery_key\"]")" = "$YKEY" ]'
check "a vault without a key, slot ticked: just \"Wrong password.\"" '[ "$(api "{\"action\":\"recovery_key\",\"id\":\"$OID\",\"password\":\"test password 3\",\"yubikey_slot\":2}" | json "d[\"error\"]")" = "Wrong password." ]'
check "the page is not told which vaults use a key" '! api "{\"action\":\"status\"}" | grep -q "\"yubikey\":{\|\"phrase\"\|\"slot\""'
python3 "$HERE/test/yk_sim.py" "$YKS.2" --serial 10300555 > /dev/null 2>&1 & YKSIM2=$!
for _ in $(seq 50); do [ -S "$YKS.2" ] && break; sleep 0.1; done
check "two keys: both listed, in port order, each with its details" '[ "$(api "{\"action\":\"yk_present\"}" | json "d[\"present\"]")" = 2 ] && [ "$(api "{\"action\":\"yk_status\"}" | json "[(k[\"id\"], k[\"serial\"]) for k in d[\"keys\"]]")" = "[('"'"'sim1'"'"', 12345678), ('"'"'sim2'"'"', 10300555)]" ]'
check "... no key chosen: refused, nothing guessed" 'api "{\"action\":\"recovery_key\",\"id\":\"$YID\",\"password\":\"my phrase\",\"yubikey_slot\":2}" | grep -q "2 YubiKeys are plugged in - choose one" && api "{\"action\":\"yk_program\",\"slot\":1,\"seed\":\"$SEED\"}" | grep -q "choose one"'
check "... the chosen one is used" '[ "$(api "{\"action\":\"recovery_key\",\"id\":\"$YID\",\"password\":\"my phrase\",\"yubikey_slot\":2,\"yubikey_key\":\"sim1\"}" | json "d[\"recovery_key\"]")" = "$YKEY" ] && api "{\"action\":\"recovery_key\",\"id\":\"$YID\",\"password\":\"my phrase\",\"yubikey_slot\":2,\"yubikey_key\":\"sim2\"}" | grep -q "slot 2 did not answer"'
check "... configure the second one only" 'api "{\"action\":\"yk_program\",\"slot\":2,\"key\":\"sim2\",\"seed\":\"$SEED\"}" | grep -q "\"ok\":true" && [ "$(api "{\"action\":\"yk_status\"}" | json "[k[\"slot2\"][\"configured\"] for k in d[\"keys\"]]")" = "[True, True]" ]'
check "... the same secret on both: either opens the vault" '[ "$(api "{\"action\":\"recovery_key\",\"id\":\"$YID\",\"password\":\"my phrase\",\"yubikey_slot\":2,\"yubikey_key\":\"sim2\"}" | json "d[\"recovery_key\"]")" = "$YKEY" ]'
kill $YKSIM2; wait $YKSIM2 2>/dev/null; rm -f "$YKS.2"
kill $YKSIM; wait $YKSIM 2>/dev/null; rm -f "$YKS"
check "key unplugged: says so" '[ "$(api "{\"action\":\"yk_present\"}" | json "d[\"present\"]")" = 0 ] && api "{\"action\":\"unlock\",\"id\":\"$YID\",\"password\":\"my phrase\",\"yubikey_slot\":2}" | grep -q "no YubiKey is plugged into the NAS"'
check "recover: plain password, a new challenge" 'api "{\"action\":\"recover\",\"id\":\"$YID\",\"recovery_key\":\"$YKEY\",\"new\":\"plain password 9\"}" | grep -q "\"ok\":true" && [ "$(yk_chal "$YID")" != "$CHAL2" ] && [ "$(api "{\"action\":\"recovery_key\",\"id\":\"$YID\",\"password\":\"plain password 9\"}" | json "d[\"recovery_key\"]")" = "$YKEY" ]'
python3 "$HERE/test/yk_sim.py" "$YKS" > /dev/null 2>&1 & YKSIM=$!     # plugged in again (blank) for the browser test
for _ in $(seq 50); do [ -S "$YKS" ] && break; sleep 0.1; done
check "keepalive: the dashboard's login session gets a new time (once a minute), unchanged" 'touch -d "-5 minutes" "$S/sess_adminsession1"; c=$(cat "$S/sess_adminsession1"); api "{\"action\":\"keepalive\"}" >/dev/null; [ $(( $(date +%s) - $(stat -c %Y "$S/sess_adminsession1") )) -lt 30 ] && [ "$(cat "$S/sess_adminsession1")" = "$c" ]'
check "no PHP errors" '! grep -qiE "PHP (Warning|Notice|Fatal|Deprecated)" /tmp/cv-www.log'

if command -v node >/dev/null && [ -d "${PW_DIR:-/nonexistent}/node_modules/playwright" ]; then
    echo "== page in a browser (Playwright)"
    cp "$PW_DIR/node_modules/jquery/dist/jquery.min.js" /var/www/jquery.js
    cp "$HERE/test/dash.html" /var/www/dash.html
    check "create wizard + options in the browser" 'NODE_PATH="$PW_DIR/node_modules" node "$HERE/test/ui.test.js" "http://127.0.0.1:$PORT" > /tmp/cv-ui.log 2>&1; tail -1 /tmp/cv-ui.log | grep -q "UI OK"'
else
    echo "(browser test skipped: set PW_DIR to a folder with npm packages playwright and jquery@3.5.1)"
fi

echo
if [ "$FAILS" -eq 0 ]; then echo "All NAS tests passed."; else echo "$FAILS NAS test(s) failed."; exit 1; fi
