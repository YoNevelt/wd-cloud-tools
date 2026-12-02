#!/usr/bin/env bash
# Tests mycloudupgrade.sh and the lifecycle scripts against a fake root folder - nothing outside a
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

# layout like on the NAS: <Nas_Prog>/mycloudupgrade (the app) and <Nas_Prog>/custom (your files)
NP="$T/Nas_Prog"; C="$NP/custom"; ROOT="$T/root"; P="$C/persist"
mkdir -p "$NP" "$ROOT/home/root" "$ROOT/usr/local/bin" "$ROOT/var/www"
cp -a "$HERE/src/mycloudupgrade" "$NP/mycloudupgrade"
export MCU_ROOT="$ROOT" MCU_MARKER="$T/marker"
LOG="$C/mycloudupgrade.log"
run() { $SH "$NP/mycloudupgrade/mycloudupgrade.sh" --force; sleep 1; }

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

# --- settings and log of version 3.x, when the package was still called "bootrestore" ------------
printf 'restore_ssh_keys=yes\n# written by 3.x\n' > "$C/bootrestore.conf"
echo "2026-12-01 10:00:00 a line from 3.x" > "$C/bootrestore.log"

echo "first boot (init.sh) with the version 1 layout:"
$SH "$NP/mycloudupgrade/init.sh" "$NP/mycloudupgrade"
sleep 2
check "3.x settings file taken over" 'grep -q "written by 3.x" "$C/mycloudupgrade.conf" && [ ! -e "$C/bootrestore.conf" ]'
check "3.x log taken over and continued" 'grep -q "a line from 3.x" "$LOG" && grep -q "restore started" "$LOG" && [ ! -e "$C/bootrestore.log" ]'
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
check "settings page linked into /var/www/apps" '[ "$(readlink "$ROOT/var/www/apps/mycloudupgrade")" = "$NP/mycloudupgrade/web" ]'
check "persist.d scripts ran in alphabetical order" '[ "$(grep -n "first script" "$LOG" | cut -d: -f1)" -lt "$(grep -n "second script" "$LOG" | cut -d: -f1)" ]'
check "persist.d exit code logged" 'grep -q "20-second.sh exit code 3" "$LOG"'
check "non-.sh files in persist.d not run" '! grep -q "notes.txt" "$LOG"'

echo "same boot again (start.sh):"
$SH "$NP/mycloudupgrade/start.sh"; sleep 1
check "runs only once per boot" '[ "$(grep -c "restore started" "$LOG")" = 1 ]'

echo "settings switched off and changed (mycloudupgrade.conf):"
rm -rf "$ROOT/home/root/.ssh" "$ROOT/home/root/.profile"
printf 'restore_ssh_keys=no\nrestore_profile=no\nlink_commands=yes\ncommands_source=custom/apps\ncommands_target=/usr/local/sbin\n' > "$C/mycloudupgrade.conf"
mkdir -p "$C/apps"; printf '#!/bin/sh\n' > "$C/apps/tool2"; chmod 755 "$C/apps/tool2"
run
check "ssh keys not restored when switched off" '[ ! -e "$ROOT/home/root/.ssh" ] && grep -q "ssh keys: switched off" "$LOG"'
check "profile not restored when switched off" '[ ! -e "$ROOT/home/root/.profile" ]'
check "commands from the chosen source folder" '[ "$(readlink "$ROOT/usr/local/sbin/tool2")" = "$C/apps/tool2" ]'
check "missing target folder created" '[ -d "$ROOT/usr/local/sbin" ]'

echo "invalid settings fall back to the defaults:"
printf 'commands_source=../../etc\ncommands_target=/etc\n' > "$C/mycloudupgrade.conf"
run
check "source with .. refused" 'grep -q "invalid commands_source" "$LOG"'
check "target outside the allowed list refused" 'grep -q "invalid commands_target" "$LOG" && [ -L "$ROOT/usr/local/bin/cmcli" ]'
check "nothing linked into /etc" '[ ! -e "$ROOT/etc/cmcli" ]'

echo "a program removed from the source folder:"
rm -f "$S/cmcli"
run
check "its stale link is removed" '[ ! -e "$ROOT/usr/local/bin/cmcli" ] && [ ! -L "$ROOT/usr/local/bin/cmcli" ]'
check "other links stay" '[ -L "$ROOT/usr/local/bin/nano" ]'

echo "SSH login mode:"
# fake sshd: "-t -f FILE" fails when FILE contains BROKEN; a background process plays the listener
mkdir -p "$T/bin" "$ROOT/etc/ssh"
printf '#!/bin/sh\n[ "$1" = "-t" ] && ! grep -q BROKEN "$3"\n' > "$T/bin/sshd"; chmod 755 "$T/bin/sshd"
sh -c "trap 'echo HUP >> \"$T/hups\"' HUP; while :; do sleep 1; done" &
LISTENER=$!
mkdir -p "$T/proc/$LISTENER" "$T/proc/999999"
printf 'sshd: /usr/sbin/sshd -E /var/log/sshd.log -f /etc/ssh/sshd_config [listener] 0 of 10-100 startups' > "$T/proc/$LISTENER/cmdline"
printf 'sshd: sshd@pts/0' > "$T/proc/999999/cmdline"
export MCU_SSHD="$T/bin/sshd" MCU_PROC="$T/proc" MCU_SSH_WAIT=1
SC="$ROOT/etc/ssh/sshd_config"
printf 'Port 22\nPermitRootLogin yes\nPubkeyAuthentication yes\nPasswordAuthentication yes\n#PasswordAuthentication no\nMatch User guest\n    PasswordAuthentication yes\n' > "$SC"
printf 'restore_ssh_keys=yes\nssh_login=key\n' > "$C/mycloudupgrade.conf"
run; sleep 1
check "key only: password login switched off at the top" '[ "$(grep -v "^#" "$SC" | head -n 2 | tr "\n" " ")" = "PubkeyAuthentication yes PasswordAuthentication no " ]'
check "key only: old active setting removed" '[ "$(grep -c "^PasswordAuthentication" "$SC")" = 1 ]'
check "key only: Match block left alone" 'grep -q "^    PasswordAuthentication yes" "$SC"'
check "key only: commented lines kept" 'grep -q "^#PasswordAuthentication no" "$SC"'
check "sshd told to reload (HUP)" '[ "$(cat "$T/hups" 2>/dev/null | wc -l)" -ge 1 ]'
check "session processes are not mistaken for the listener" 'grep -q "login mode .key. applied" "$LOG"'
# shellcheck disable=SC2034  # used inside the check string
HUPS=$(wc -l < "$T/hups")
run; sleep 1
check "nothing done when the mode is already active" 'grep -q "login mode .key. already active" "$LOG" && [ "$(wc -l < "$T/hups")" = "$HUPS" ]'
printf 'restore_ssh_keys=yes\nssh_login=key+password\n' > "$C/mycloudupgrade.conf"
run; sleep 1
check "key + password switches password login back on" 'grep -v "^#" "$SC" | head -n 2 | grep -q "PasswordAuthentication yes"'
printf 'restore_ssh_keys=no\nssh_login=key\n' > "$C/mycloudupgrade.conf"
rm -f "$ROOT/home/root/.ssh/authorized_keys"
cp "$SC" "$T/sc.before"
run; sleep 1
check "key only refused when no key is in use (no lock-out)" 'grep -q "no key is in use" "$LOG" && cmp -s "$SC" "$T/sc.before"'
printf 'restore_ssh_keys=yes\nssh_login=key\n' > "$C/mycloudupgrade.conf"
printf 'PasswordAuthentication yes\nBROKEN\n' > "$SC"; cp "$SC" "$T/sc.before"
run; sleep 1
check "config rejected by sshd -t is not used" 'grep -q "sshd rejected the new settings" "$LOG" && cmp -s "$SC" "$T/sc.before" && [ ! -e "$SC.mcu-new" ]'
kill "$LISTENER" 2>/dev/null; rm -rf "${T:?}/proc/$LISTENER"
sed -i '/BROKEN/d' "$SC"
run; sleep 1
check "sshd not running: reported, nothing changed" 'grep -q "sshd is not running" "$LOG"'
unset MCU_SSHD MCU_PROC MCU_SSH_WAIT

echo "removal:"
$SH "$NP/mycloudupgrade/remove.sh" "/some/other/path"
check "remove.sh ignores paths that are not the app folder" '[ -d "$NP/mycloudupgrade" ]'
$SH "$NP/mycloudupgrade/clean.sh"
check "clean.sh removes the settings page link" '[ ! -e "$ROOT/var/www/apps/mycloudupgrade" ]'
$SH "$NP/mycloudupgrade/remove.sh" "$NP/mycloudupgrade"
check "remove.sh deletes the app folder" '[ ! -e "$NP/mycloudupgrade" ]'
check "your custom/ folder is kept" '[ -f "$P/settings/authorized_keys" ]'

echo
if [ "$FAILS" -eq 0 ]; then
    echo "All tests passed ($SH)."
else
    echo "$FAILS test(s) failed. Log:"; cat "$LOG"
    exit 1
fi
