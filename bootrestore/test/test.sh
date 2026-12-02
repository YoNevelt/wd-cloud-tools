#!/usr/bin/env bash
# Tests bootrestore.sh and the lifecycle scripts against a fake root folder - nothing outside a
# temporary folder is touched. Uses BusyBox's sh (like the NAS) when installed, otherwise sh.
# The settings page has its own tests: php test/test_web.php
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
NP="$T/Nas_Prog"; C="$NP/custom"; ROOT="$T/root"; P="$C/persist"
mkdir -p "$NP" "$ROOT/home/root" "$ROOT/usr/local/bin" "$ROOT/var/www"
cp -a "$HERE/src/bootrestore" "$NP/bootrestore"
export BOOTRESTORE_ROOT="$ROOT" BOOTRESTORE_MARKER="$T/marker"
LOG="$C/bootrestore.log"
run() { $SH "$NP/bootrestore/bootrestore.sh" --force; sleep 1; }

# --- version 1 layout, to be migrated -------------------------------------------------------
mkdir -p "$P/home/root/.ssh" "$P/etc" "$C/boot.d"
echo 'export EDITOR=nano' > "$C/profile"
ln -s "$C/profile" "$P/home/root/.profile"
chmod 700 "$P/home/root/.ssh"
printf 'ssh-ed25519 AAAAone one\n# comment\nssh-rsa AAAAtwo two\n' > "$P/home/root/.ssh/authorized_keys"
chmod 644 "$P/home/root/.ssh/authorized_keys"
echo "hello" > "$P/etc/motd"
printf 'echo "first script"\n' > "$C/boot.d/10-first.sh"
printf 'echo "second script"\nexit 3\n' > "$C/boot.d/20-second.sh"
echo "not a script" > "$C/boot.d/notes.txt"

# --- commands in the default source folder ---------------------------------------------------
S="$C/persist/sbin"; mkdir -p "$S/nano/bin" "$S/cryptomator-cli" "$S/emptyapp" "$S/.hidden"
printf '#!/bin/sh\necho cm\n' > "$S/cmcli"; chmod 755 "$S/cmcli"
printf '#!/bin/sh\necho x\n' > "$S/notexec.sh"; chmod 644 "$S/notexec.sh"
printf '#!/bin/sh\n' > "$S/nano/bin/nano"; chmod 755 "$S/nano/bin/nano"
printf '#!/bin/sh\n' > "$S/cryptomator-cli/cryptomator-cli"; chmod 755 "$S/cryptomator-cli/cryptomator-cli"
printf '#!/bin/sh\n' > "$S/fwtool"; chmod 755 "$S/fwtool"
echo "firmware" > "$ROOT/usr/local/bin/fwtool"          # same name as a "firmware" file
printf '#!/bin/sh\n' > "$S/.secret"; chmod 755 "$S/.secret"

echo "first boot (init.sh) with the version 1 layout:"
$SH "$NP/bootrestore/init.sh" "$NP/bootrestore"
sleep 2
check "profile moved into persist/settings" '[ -f "$P/settings/profile" ] && [ ! -L "$P/settings/profile" ] && grep -q EDITOR "$P/settings/profile"'
check "old custom/profile kept as a link to it" '[ "$(readlink "$C/profile")" = "$P/settings/profile" ]'
check "authorized_keys moved into persist/settings with mode 600" '[ "$(stat -c %a "$P/settings/authorized_keys")" = 600 ]'
check "old persist/home removed" '[ ! -e "$P/home" ]'
check "boot.d renamed to persist.d" '[ -f "$C/persist.d/10-first.sh" ] && [ ! -e "$C/boot.d" ]'
check "leftover persist/etc reported" 'grep -q "persist/etc is not restored" "$LOG"'
check "/etc/motd is not restored any more" '[ ! -e "$ROOT/etc/motd" ]'
check "/home/root/.profile linked to persist/settings/profile" '[ "$(readlink "$ROOT/home/root/.profile")" = "$P/settings/profile" ]'
check ".ssh created with mode 700" '[ "$(stat -c %a "$ROOT/home/root/.ssh")" = 700 ]'
check "authorized_keys copied (not linked) with mode 600" '[ ! -L "$ROOT/home/root/.ssh/authorized_keys" ] && [ "$(stat -c %a "$ROOT/home/root/.ssh/authorized_keys")" = 600 ]'
check "key count logged" 'grep -q "(2 key(s))" "$LOG"'
check "executable script linked" '[ "$(readlink "$ROOT/usr/local/bin/cmcli")" = "$S/cmcli" ]'
check "app folder with bin/<name> linked" '[ "$(readlink "$ROOT/usr/local/bin/nano")" = "$S/nano/bin/nano" ]'
check "app folder with <name>/<name> linked" '[ "$(readlink "$ROOT/usr/local/bin/cryptomator-cli")" = "$S/cryptomator-cli/cryptomator-cli" ]'
check "non-executable file skipped with a hint" '[ ! -e "$ROOT/usr/local/bin/notexec.sh" ] && grep -q "skipped notexec.sh (not executable" "$LOG"'
check "folder without a program ignored" '[ ! -e "$ROOT/usr/local/bin/emptyapp" ]'
check "hidden entries ignored" '[ ! -e "$ROOT/usr/local/bin/.secret" ] && [ ! -e "$ROOT/usr/local/bin/.hidden" ]'
check "firmware file never replaced" '[ "$(cat "$ROOT/usr/local/bin/fwtool")" = firmware ] && grep -q "skipped fwtool" "$LOG"'
check "settings page linked into /var/www/apps" '[ "$(readlink "$ROOT/var/www/apps/bootrestore")" = "$NP/bootrestore/web" ]'
check "persist.d scripts ran in alphabetical order" '[ "$(grep -n "first script" "$LOG" | cut -d: -f1)" -lt "$(grep -n "second script" "$LOG" | cut -d: -f1)" ]'
check "persist.d exit code logged" 'grep -q "20-second.sh exit code 3" "$LOG"'
check "non-.sh files in persist.d not run" '! grep -q "notes.txt" "$LOG"'

echo "same boot again (start.sh):"
$SH "$NP/bootrestore/start.sh"; sleep 1
check "runs only once per boot" '[ "$(grep -c "restore started" "$LOG")" = 1 ]'

echo "settings switched off and changed (bootrestore.conf):"
rm -rf "$ROOT/home/root/.ssh" "$ROOT/home/root/.profile"
printf 'restore_ssh_keys=no\nrestore_profile=no\nlink_commands=yes\ncommands_source=custom/apps\ncommands_target=/usr/local/sbin\n' > "$C/bootrestore.conf"
mkdir -p "$C/apps"; printf '#!/bin/sh\n' > "$C/apps/tool2"; chmod 755 "$C/apps/tool2"
run
check "ssh keys not restored when switched off" '[ ! -e "$ROOT/home/root/.ssh" ] && grep -q "ssh keys: switched off" "$LOG"'
check "profile not restored when switched off" '[ ! -e "$ROOT/home/root/.profile" ]'
check "commands from the chosen source folder" '[ "$(readlink "$ROOT/usr/local/sbin/tool2")" = "$C/apps/tool2" ]'
check "missing target folder created" '[ -d "$ROOT/usr/local/sbin" ]'

echo "invalid settings fall back to the defaults:"
printf 'commands_source=../../etc\ncommands_target=/etc\n' > "$C/bootrestore.conf"
run
check "source with .. refused" 'grep -q "invalid commands_source" "$LOG"'
check "target outside the allowed list refused" 'grep -q "invalid commands_target" "$LOG" && [ -L "$ROOT/usr/local/bin/cmcli" ]'
check "nothing linked into /etc" '[ ! -e "$ROOT/etc/cmcli" ]'

echo "a program removed from the source folder:"
rm -f "$S/cmcli"
run
check "its stale link is removed" '[ ! -e "$ROOT/usr/local/bin/cmcli" ] && [ ! -L "$ROOT/usr/local/bin/cmcli" ]'
check "other links stay" '[ -L "$ROOT/usr/local/bin/nano" ]'

echo "removal:"
$SH "$NP/bootrestore/remove.sh" "/some/other/path"
check "remove.sh ignores paths that are not the app folder" '[ -d "$NP/bootrestore" ]'
$SH "$NP/bootrestore/clean.sh"
check "clean.sh removes the settings page link" '[ ! -e "$ROOT/var/www/apps/bootrestore" ]'
$SH "$NP/bootrestore/remove.sh" "$NP/bootrestore"
check "remove.sh deletes the app folder" '[ ! -e "$NP/bootrestore" ]'
check "your custom/ folder is kept" '[ -f "$P/settings/authorized_keys" ]'

echo
if [ "$FAILS" -eq 0 ]; then
    echo "All tests passed ($SH)."
else
    echo "$FAILS test(s) failed. Log:"; cat "$LOG"
    exit 1
fi
