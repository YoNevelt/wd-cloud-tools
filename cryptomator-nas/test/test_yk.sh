#!/usr/bin/env bash
# Tests of cm-yk (the YubiKey helper) without a YubiKey: the test build talks to a simulated key (yk_sim.py) and
# its traffic is compared with a reference client written like yubikit (yk_ref.py); finding the key is tested
# with fake sysfs trees. Runs as any user, needs gcc and python3.
# Usage: ./test/test_yk.sh
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
T=$(mktemp -d)
SOCK="$T/yk.sock"
FAILS=0
SIM=
check() { if eval "$2"; then echo "  ok    $1"; else echo "  FAIL  $1"; FAILS=$((FAILS + 1)); fi; }
json() { python3 -c "import json,sys; d=json.load(sys.stdin); print(eval(sys.argv[1]))" "$1"; }
start_sim() { stop_sim; rm -f "$T/log"; python3 "$HERE/test/yk_sim.py" "$SOCK" --log "$T/log" "$@" & SIM=$!; for _ in $(seq 50); do [ -S "$SOCK" ] && break; sleep 0.1; done; }
stop_sim() { [ -n "$SIM" ] && kill "$SIM" 2>/dev/null; wait "$SIM" 2>/dev/null; SIM=; rm -f "$SOCK"; }
trap 'stop_sim; rm -rf "$T"' EXIT
yk() { CMYK_SIM="$SOCK" "$T/cm-yk" "$@"; }
hm() { python3 -c "import hmac,hashlib,sys; print(hmac.new(bytes.fromhex(sys.argv[1]), bytes.fromhex(sys.argv[2]), hashlib.sha1).hexdigest())" "$1" "$2"; }
query() { python3 -c "
import socket,sys,json; s=socket.socket(socket.AF_UNIX); s.connect(sys.argv[1]); s.sendall(b'Q'); n=int.from_bytes(s.recv(4),'big'); b=b''
while len(b)<n: b+=s.recv(n-len(b))
d=json.loads(b); print(eval(sys.argv[2]))" "$SOCK" "$1"; }

gcc -Os -Wall -Wextra -Werror -DCMYK_SIM -DCMYK_SIM_SOCK="\"$SOCK\"" -o "$T/cm-yk" "$HERE/helper/cm-yk.c" || exit 1
SEED=0123456789abcdef0123456789abcdef01234567
SEED2=fedcba9876543210fedcba9876543210fedcba98
CH=5f3c1e88a7d24c3b9e0f1a2b3c4d5e6f708192a3b4c5d6e7f8091a2b3c4d5e6f

echo "== finding the key (fake sysfs)"
S="$T/sys"
check "nothing plugged in" 'CMYK_SYS="$S" yk find | grep -q "no YubiKey is plugged into the NAS"'
usbdev() { # name devnum: a YubiKey 5 (keyboard + FIDO interfaces) on that USB port
    local d="$S/bus/usb/devices/$1"
    mkdir -p "$d/$1:1.0" "$d/$1:1.1"
    echo 1050 > "$d/idVendor"; echo 0407 > "$d/idProduct"; echo "YubiKey OTP+FIDO+CCID" > "$d/product"
    echo 1 > "$d/busnum"; echo "$2" > "$d/devnum"; echo "189:$2" > "$d/dev"; echo 1 > "$d/bConfigurationValue"
    echo 03 > "$d/$1:1.0/bInterfaceClass"; echo 01 > "$d/$1:1.0/bInterfaceProtocol"
    echo 03 > "$d/$1:1.1/bInterfaceClass"; echo 00 > "$d/$1:1.1/bInterfaceProtocol"
}
usbdev 1-1 4
H="$S/bus/usb/devices/1-1/1-1:1.0/0003:1050:0407.0001"          # the keyboard interface's HID device, as hidraw3
mkdir -p "$H" "$S/class/hidraw/hidraw3"
ln -s "$H" "$S/class/hidraw/hidraw3/device"
printf 'DRIVER=hid-generic\nHID_ID=0003:00001050:00000407\nHID_NAME=Yubico YubiKey OTP+FIDO+CCID\n' > "$H/uevent"
printf '\x05\x01\x09\x06\xa1\x01\x05\x07' > "$H/report_descriptor"     # keyboard
echo 247:3 > "$S/class/hidraw/hidraw3/dev"
check "hidraw: the keyboard interface" '[ "$(CMYK_SYS="$S" CMYK_DEV=/devx yk find | json "(d[\"count\"], d[\"keys\"][0][\"id\"], d[\"keys\"][0][\"product\"], d[\"keys\"][0][\"transport\"], d[\"keys\"][0][\"device\"], d[\"keys\"][0][\"pid\"])")" = "(1, '"'"'1-1'"'"', '"'"'YubiKey OTP+FIDO+CCID'"'"', '"'"'hidraw'"'"', '"'"'/devx/hidraw3'"'"', 1031)" ]'
printf '\x06\xd0\xf1\x09\x01\xa1\x01' > "$H/report_descriptor"         # FIDO
check "hidraw of the FIDO interface ignored: usbfs, interface 0" '[ "$(CMYK_SYS="$S" CMYK_DEV=/devx yk find | json "(d[\"keys\"][0][\"transport\"], d[\"keys\"][0][\"device\"], d[\"keys\"][0][\"interface\"])")" = "('"'"'usbfs'"'"', '"'"'/devx/bus/usb/001/004'"'"', 0)" ]'
usbdev 1-2.1 7
check "two keys: both, in port order" '[ "$(CMYK_SYS="$S" CMYK_DEV=/devx yk find | json "(d[\"count\"], [k[\"id\"] for k in d[\"keys\"]])")" = "(2, ['"'"'1-1'"'"', '"'"'1-2.1'"'"'])" ]'
check "... no choosing for the user: status/chal/program without --key refused" 'CMYK_SYS="$S" yk status | grep -q "2 YubiKeys are plugged in - choose one" && echo 00 | CMYK_SYS="$S" yk chal 2 | grep -q "choose one"'
check "... a key that is gone: says so" 'CMYK_SYS="$S" yk status --key 1-9 | grep -q "USB port 1-9) is not plugged in any more"'
check "bad key id refused" 'CMYK_SYS="$S" yk status --key "../x" >/dev/null 2>&1; [ $? = 2 ]'
rm -rf "$S/bus/usb/devices/1-2.1"
echo 00 > "$S/bus/usb/devices/1-1/1-1:1.0/bInterfaceProtocol"
check "a key without an OTP interface: says so" 'CMYK_SYS="$S" yk find | grep -q "no OTP (keyboard) interface"'

echo "== status, program, challenge-response (simulated key)"
start_sim
check "plugged in: the simulator" 'yk find | grep -q "\"count\":1,.*\"transport\":\"simulator\""'
check "status: firmware, serial, empty slots" '[ "$(yk status | json "(d[\"version\"], d[\"serial\"], d[\"slot1\"][\"configured\"], d[\"slot2\"][\"configured\"])")" = "('"'"'5.4.3'"'"', 12345678, False, False)" ]'
check "empty slot: no answer, says why" 'echo $CH | yk chal 2 | grep -q "slot 2 did not answer - it is empty or not set up for HMAC-SHA1"'
rm -f "$T/log"
check "program slot 2" 'echo $SEED | yk program 2 | grep -q "\"ok\":true"'
cp "$T/log" "$T/log.c"
check "the key holds the seed: HMAC-SHA1, variable-length challenges, no touch" '[ "$(query "(d[\"2\"][\"key\"], d[\"2\"][\"cfg\"], d[\"2\"][\"tkt\"], d[\"2\"][\"ext\"], d[\"pgm_seq\"])")" = "('"'"'$SEED'"'"', 38, 64, 36, 1)" ]'
check "status: slot 2 in use, challenge-response (not touch-triggered)" '[ "$(yk status | json "(d[\"slot2\"][\"configured\"], d[\"slot2\"][\"touch_triggered\"])")" = "(True, False)" ]'
check "slot in use: not overwritten without --overwrite" 'echo $SEED2 | yk program 2 | grep -q "slot 2 is in use" && [ "$(query "d[\"2\"][\"key\"]")" = $SEED ]'
rm -f "$T/log"
R=$(echo $CH | yk chal 2 | json 'd["response"]')
cp "$T/log" "$T/log.cc"
check "response = HMAC-SHA1(seed, challenge)" '[ "$R" = "$(hm $SEED $CH)" ]'
for c in 00 ff00 abcd00 0101 "$(printf 'aa%.0s' $(seq 63))"; do
    check "challenge $c (padding as yubikit)" '[ "$(echo $c | yk chal 2 | json "d[\"response\"]")" = "$(hm $SEED $c)" ]'
done
check "the same traffic as yubikit's way: configuration" 'stop_sim; start_sim; python3 "$HERE/test/yk_ref.py" "$SOCK" program 2 $SEED >/dev/null && cmp -s "$T/log" "$T/log.c"'
check "the same traffic as yubikit's way: challenge" 'rm -f "$T/log"; [ "$(python3 "$HERE/test/yk_ref.py" "$SOCK" chal 2 $CH)" = "$R" ] && cmp -s "$T/log" "$T/log.cc"'
check "overwrite when confirmed" 'echo $SEED2 | yk program 2 --overwrite | grep -q "\"ok\":true" && [ "$(echo $CH | yk chal 2 | json "d[\"response\"]")" = "$(hm $SEED2 $CH)" ]'
check "wrong seed length refused" 'echo 0123 | yk program 1 | grep -q "20 bytes"'
check "no challenge, or 64 bytes, refused" 'echo | yk chal 2 | grep -q "1 to 63 bytes" && printf "aa%.0s" $(seq 64) | yk chal 2 | grep -q "1 to 63 bytes"'
check "usage" 'yk chal 3 >/dev/null 2>&1; [ $? = 2 ]'

echo "== two keys (simulated)"
start_sim
python3 "$HERE/test/yk_sim.py" "$SOCK.2" --serial 10300555 > /dev/null 2>&1 & SIM2=$!
for _ in $(seq 50); do [ -S "$SOCK.2" ] && break; sleep 0.1; done
check "list: both, each with its status" '[ "$(yk list | json "[(k[\"id\"], k[\"serial\"], k[\"version\"]) for k in d[\"keys\"]]")" = "[('"'"'sim1'"'"', 12345678, '"'"'5.4.3'"'"'), ('"'"'sim2'"'"', 10300555, '"'"'5.4.3'"'"')]" ]'
check "without --key: refused" 'echo $SEED | yk program 2 | grep -q "2 YubiKeys are plugged in - choose one"'
check "program the second key only" 'echo $SEED | yk program 2 --key sim2 | grep -q "\"ok\":true" && [ "$(yk status --key sim1 | json "d[\"slot2\"][\"configured\"]")" = False ] && [ "$(yk status --key sim2 | json "(d[\"id\"], d[\"slot2\"][\"configured\"])")" = "('"'"'sim2'"'"', True)" ]'
check "challenge-response with the chosen key" '[ "$(echo $CH | yk chal 2 --key sim2 | json "d[\"response\"]")" = "$(hm $SEED $CH)" ] && echo $CH | yk chal 2 --key sim1 | grep -q "slot 2 did not answer"'
kill $SIM2 2>/dev/null; wait $SIM2 2>/dev/null; rm -f "$SOCK.2"

echo "== touch, factory slot 1"
start_sim --slot1 otp
check "slot 1 with Yubico OTP: in use, touch-triggered" '[ "$(yk status | json "(d[\"slot1\"][\"configured\"], d[\"slot1\"][\"touch_triggered\"])")" = "(True, True)" ]'
check "... no challenge-response there" 'echo $CH | yk chal 1 | grep -q "slot 1 did not answer"'
check "touch required: waits, then answers" 'echo $SEED | yk program 2 --touch >/dev/null && echo $CH | yk chal 2 2>"$T/err" | grep -q "$(hm $SEED $CH)" && grep -q "touch the YubiKey" "$T/err"'
start_sim --touch never
echo $SEED | yk program 2 --touch >/dev/null
check "nobody touches: says so" 'echo $CH | yk chal 2 2>/dev/null | grep -q "nobody touched the YubiKey in time"'
stop_sim
check "unplugged" 'yk status | grep -q "no YubiKey is plugged into the NAS"'
check "ARM build (static, as in the package)" 'arm-linux-gnueabihf-gcc -Os -Wall -Wextra -Werror -static -o "$T/cm-yk-arm" "$HERE/helper/cm-yk.c"'

echo
if [ "$FAILS" -eq 0 ]; then echo "All YubiKey helper tests passed."; else echo "$FAILS YubiKey helper test(s) failed."; exit 1; fi
