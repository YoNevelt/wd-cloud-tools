#!/usr/bin/env bash
# Tests bootrestore.sh against a fake root folder - nothing outside a temporary folder is touched.
# Uses BusyBox's sh (like the NAS) when it is installed, otherwise the system's sh.
#
# Usage: ./test/test.sh
# The checks below are single-quoted on purpose: check() evaluates them later.
# shellcheck disable=SC2016
set -u

HERE=$(cd "$(dirname "$0")/.." && pwd)
SH="sh"
command -v busybox >/dev/null 2>&1 && SH="busybox sh"

T=$(mktemp -d)
trap 'rm -rf "$T"' EXIT
FAILS=0
pass() { echo "  ok    $1"; }
fail() { echo "  FAIL  $1"; FAILS=$((FAILS + 1)); }
check() { if eval "$2"; then pass "$1"; else fail "$1"; fi; }

# layout like on the NAS: <Nas_Prog>/bootrestore (the app) and <Nas_Prog>/custom (your files)
NP="$T/Nas_Prog"; C="$NP/custom"; ROOT="$T/root"
mkdir -p "$NP" "$ROOT/home/root" "$ROOT/usr/bin"
cp -a "$HERE/src/bootrestore" "$NP/bootrestore"
mkdir -p "$C/persist/home/root/.ssh" "$C/persist/mnt/HD" "$C/persist/usr/bin" "$C/boot.d"
echo 'export EDITOR=nano' > "$C/profile"
ln -s "$C/profile" "$C/persist/home/root/.profile"
chmod 700 "$C/persist/home/root/.ssh"
echo "ssh-ed25519 AAAAtest test" > "$C/persist/home/root/.ssh/authorized_keys"
chmod 600 "$C/persist/home/root/.ssh/authorized_keys"
echo "must never be written" > "$C/persist/mnt/HD/evil.txt"
ln -s /some/where/nano "$C/persist/usr/bin/nano"
mkdir -p "$C/persist/folder with spaces"; echo spaced > "$C/persist/folder with spaces/file name.txt"
echo "old content" > "$ROOT/home/root/.profile"
printf 'echo "boot.d says hi"\nexit 3\n' > "$C/boot.d/10-hello.sh"

export BOOTRESTORE_ROOT="$ROOT" BOOTRESTORE_MARKER="$T/marker"
LOG="$C/bootrestore.log"

echo "first run (init.sh):"
$SH "$NP/bootrestore/init.sh" "$NP/bootrestore"
sleep 2   # boot.d runs in the background
check "existing file replaced by the persist/ version (symlink kept)" '[ -L "$ROOT/home/root/.profile" ] && [ "$(readlink "$ROOT/home/root/.profile")" = "$C/profile" ]'
check "missing .ssh folder created with mode 700" '[ "$(stat -c %a "$ROOT/home/root/.ssh")" = 700 ]'
check "authorized_keys restored with mode 600" '[ "$(stat -c %a "$ROOT/home/root/.ssh/authorized_keys")" = 600 ]'
check "symlink into /usr/bin restored" '[ "$(readlink "$ROOT/usr/bin/nano")" = /some/where/nano ]'
check "paths with spaces restored" '[ "$(cat "$ROOT/folder with spaces/file name.txt")" = spaced ]'
check "/mnt is never written" '[ ! -e "$ROOT/mnt" ]'
check "protected path reported in the log" 'grep -q "skipped /mnt (protected path)" "$LOG"'
check "boot.d script ran and its output was logged" 'grep -q "boot.d says hi" "$LOG"'
check "boot.d exit code logged" 'grep -q "10-hello.sh exit code 3" "$LOG"'

echo "second run (start.sh, same boot):"
$SH "$NP/bootrestore/start.sh"
sleep 1
check "runs only once per boot" '[ "$(grep -c "restore started" "$LOG")" = 1 ]'

echo "forced run:"
$SH "$NP/bootrestore/bootrestore.sh" --force
sleep 2
check "--force runs again" '[ "$(grep -c "restore started" "$LOG")" = 2 ]'

echo "removal:"
$SH "$NP/bootrestore/remove.sh" "/some/other/path"
check "remove.sh ignores paths that are not the app folder" '[ -d "$NP/bootrestore" ]'
$SH "$NP/bootrestore/clean.sh"
$SH "$NP/bootrestore/remove.sh" "$NP/bootrestore"
check "remove.sh deletes the app folder" '[ ! -e "$NP/bootrestore" ]'
check "your custom/ folder is kept" '[ -f "$C/persist/home/root/.ssh/authorized_keys" ]'

echo
if [ "$FAILS" -eq 0 ]; then
    echo "All tests passed ($SH)."
else
    echo "$FAILS test(s) failed. Log:"; cat "$LOG"
    exit 1
fi
