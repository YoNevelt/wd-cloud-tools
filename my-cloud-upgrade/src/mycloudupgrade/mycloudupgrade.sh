#!/bin/sh
# My Cloud Upgrade (package "mycloudupgrade") - keeps custom settings alive on a WD My Cloud OS 5 NAS,
# whose system disk is a RAM disk rebuilt at every boot. Everything lives in fixed places under Nas_Prog:
#
#   custom/persist/settings/profile          -> linked to   /home/root/.profile
#   custom/persist/settings/authorized_keys  -> copied to   /home/root/.ssh/authorized_keys
#   custom/persist/sbin/   (changeable)      -> commands linked into the target folder
#   custom/persist.d/*.sh                    -> run after the restore, in alphabetical order
#   custom/mycloudupgrade.conf                  -> which of the above is on, SSH login mode (settings page)
#   custom/mycloudupgrade.log                   -> what was done
#
# Runs once per boot; "mycloudupgrade.sh --force" runs it again (e.g. after changing something).

APP_DIR=$(cd "$(dirname "$0")" && pwd)
NAS_PROG=$(dirname "$APP_DIR")
CUSTOM="${MCU_CUSTOM:-$NAS_PROG/custom}"
ROOT="${MCU_ROOT:-}"                       # only set for testing; empty means "/"
MARKER="${MCU_MARKER:-/tmp/mycloudupgrade.done}"
PERSIST="$CUSTOM/persist"
SETTINGS="$PERSIST/settings"
PERSISTD="$CUSTOM/persist.d"
CONF="$CUSTOM/mycloudupgrade.conf"
LOG="$CUSTOM/mycloudupgrade.log"
HOME_DIR="$ROOT/home/root"

# Up to version 3.x the app was called "bootrestore": take over its settings file and log (once).
OLD_NAME=bootrestore
[ -e "$CONF" ] || [ ! -f "$CUSTOM/$OLD_NAME.conf" ] || mv "$CUSTOM/$OLD_NAME.conf" "$CONF"
[ -e "$LOG" ] || [ ! -f "$CUSTOM/$OLD_NAME.log" ] || mv "$CUSTOM/$OLD_NAME.log" "$LOG"

SSHD="${MCU_SSHD:-/usr/sbin/sshd}"           # test hooks: fake sshd and /proc
PROC="${MCU_PROC:-/proc}"
SSH_WAIT="${MCU_SSH_WAIT:-36}"                # x 5 seconds to wait for sshd after boot

TARGETS="/usr/local/bin /usr/local/sbin /usr/sbin /sbin"   # allowed command targets
DEFAULT_SOURCE="custom/persist/sbin"
DEFAULT_TARGET="/usr/local/bin"

log() {
    echo "$(date '+%Y-%m-%d %H:%M:%S') $*" >> "$LOG"
}

# value of a setting from mycloudupgrade.conf, or the default
conf_get() {
    v=""
    [ -f "$CONF" ] && v=$(sed -n "s/^[[:space:]]*$1[[:space:]]*=[[:space:]]*//p" "$CONF" | tail -n 1 | tr -d '\r' | sed 's/[[:space:]]*$//')
    if [ -n "$v" ]; then echo "$v"; else echo "$2"; fi
}

is_on() {
    case "$1" in yes|on|1|true) return 0 ;; esac
    return 1
}

# a path below Nas_Prog: letters, digits, . _ - separated by single slashes, no . or .. parts
valid_source() {
    echo "$1" | grep -Eq '^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$' || return 1
    case "/$1/" in */./*|*/../*) return 1 ;; esac
    return 0
}

valid_target() {
    for t in $TARGETS; do [ "$1" = "$t" ] && return 0; done
    return 1
}

# Moves the layout of version 1 (persist/ as a mirror of "/", boot.d/) into the fixed slots.
migrate_v1() {
    old="$PERSIST/home/root"
    if [ ! -e "$SETTINGS/profile" ] && { [ -e "$old/.profile" ] || [ -L "$old/.profile" ]; }; then
        if [ -L "$old/.profile" ]; then
            real=$(readlink "$old/.profile")
            case "$real" in /*) ;; *) real="$old/$real" ;; esac
            if [ -f "$real" ] && [ ! -L "$real" ]; then
                mv "$real" "$SETTINGS/profile" && ln -s "$SETTINGS/profile" "$real" \
                    && log "  moved $real to persist/settings/profile (old path kept as a link to it)"
            fi
            rm -f "$old/.profile"
        elif [ -f "$old/.profile" ]; then
            mv "$old/.profile" "$SETTINGS/profile" && log "  moved persist/home/root/.profile to persist/settings/profile"
        fi
    fi
    if [ ! -e "$SETTINGS/authorized_keys" ] && [ -f "$old/.ssh/authorized_keys" ]; then
        mv "$old/.ssh/authorized_keys" "$SETTINGS/authorized_keys" && chmod 600 "$SETTINGS/authorized_keys" \
            && log "  moved persist/home/root/.ssh/authorized_keys to persist/settings/authorized_keys"
    fi
    rmdir "$old/.ssh" "$old" "$PERSIST/home" 2>/dev/null
    if [ -d "$CUSTOM/boot.d" ]; then
        rmdir "$PERSISTD" 2>/dev/null     # only succeeds when persist.d is empty
        if [ ! -e "$PERSISTD" ]; then
            mv "$CUSTOM/boot.d" "$PERSISTD" && log "  renamed boot.d to persist.d"
        else
            log "  note: both boot.d and persist.d exist - only persist.d is run"
        fi
    fi
    for d in "$PERSIST"/*; do
        [ -e "$d" ] || continue
        case "$(basename "$d")" in settings|sbin) continue ;; esac
        [ "$d" = "$NAS_PROG/$SOURCE_REL" ] && continue
        log "  note: persist/$(basename "$d") is not restored any more - use a persist.d script for it"
    done
}

restore_profile() {
    if [ ! -f "$SETTINGS/profile" ]; then
        log "  profile: nothing saved yet (persist/settings/profile)"
        return
    fi
    if [ -d "$HOME_DIR/.profile" ] && [ ! -L "$HOME_DIR/.profile" ]; then
        log "  FAILED profile: /home/root/.profile is a folder"
        return
    fi
    mkdir -p "$HOME_DIR"
    rm -f "$HOME_DIR/.profile"
    if ln -s "$SETTINGS/profile" "$HOME_DIR/.profile"; then
        log "  link  /home/root/.profile -> persist/settings/profile"
    else
        log "  FAILED profile link"
    fi
}

restore_ssh_keys() {
    if [ ! -f "$SETTINGS/authorized_keys" ]; then
        log "  ssh keys: nothing saved yet (persist/settings/authorized_keys)"
        return
    fi
    mkdir -p "$HOME_DIR/.ssh"
    chown 0:0 "$HOME_DIR/.ssh" 2>/dev/null
    chmod 700 "$HOME_DIR/.ssh"
    # sshd refuses key files below folders others can write to, so this is a copy, not a link
    if cp "$SETTINGS/authorized_keys" "$HOME_DIR/.ssh/authorized_keys.new" \
        && chmod 600 "$HOME_DIR/.ssh/authorized_keys.new" \
        && mv "$HOME_DIR/.ssh/authorized_keys.new" "$HOME_DIR/.ssh/authorized_keys"; then
        chown 0:0 "$HOME_DIR/.ssh/authorized_keys" 2>/dev/null
        log "  file  /home/root/.ssh/authorized_keys ($(grep -c '^[a-z]' "$SETTINGS/authorized_keys") key(s))"
    else
        rm -f "$HOME_DIR/.ssh/authorized_keys.new"
        log "  FAILED /home/root/.ssh/authorized_keys"
    fi
}

# Prints "name<TAB>program" for an entry of the source folder that can be linked as a command:
# an executable file (or link to one), or an app folder with a program of the same name in
# the folder itself or in its bin/ (e.g. nano/bin/nano, cryptomator-cli/cryptomator-cli).
find_command() {
    e=$1
    n=$(basename "$e")
    case "$n" in .*) return 1 ;; esac
    if [ -d "$e" ]; then
        for c in "$e/$n" "$e/bin/$n"; do
            if [ -f "$c" ] && [ -x "$c" ]; then printf '%s\t%s\n' "$n" "$c"; return 0; fi
        done
        return 1
    fi
    if [ -f "$e" ] && [ -x "$e" ]; then printf '%s\t%s\n' "$n" "$e"; return 0; fi
    return 1
}

link_commands() {
    src="$NAS_PROG/$SOURCE_REL"
    dst="$ROOT$TARGET"
    if [ ! -d "$src" ]; then
        log "  commands: source folder Nas_Prog/$SOURCE_REL does not exist"
        return
    fi
    if [ ! -d "$dst" ] && ! mkdir -p "$dst"; then
        log "  FAILED commands: cannot create $TARGET"
        return
    fi
    # remove links of ours whose program is gone
    for l in "$dst"/*; do
        [ -L "$l" ] || continue
        case "$(readlink "$l")" in
            "$NAS_PROG"/*) [ -e "$l" ] || { rm -f "$l"; log "  removed stale link $TARGET/$(basename "$l")"; } ;;
        esac
    done
    for e in "$src"/*; do
        [ -e "$e" ] || continue
        line=$(find_command "$e") || {
            [ -f "$e" ] && [ ! -x "$e" ] && log "  skipped $(basename "$e") (not executable - chmod +x it)"
            continue
        }
        name=$(printf '%s' "$line" | cut -f1)
        prog=$(printf '%s' "$line" | cut -f2-)
        if [ -L "$dst/$name" ]; then
            ln -sfn "$prog" "$dst/$name" && log "  link  $TARGET/$name -> ${prog#"$NAS_PROG"/}"
        elif [ -e "$dst/$name" ]; then
            log "  skipped $name ($TARGET/$name already exists - a firmware file is never replaced)"
        else
            ln -s "$prog" "$dst/$name" && log "  link  $TARGET/$name -> ${prog#"$NAS_PROG"/}"
        fi
    done
}

# --- SSH login mode -------------------------------------------------------------------------
# prints "<pid> <config>" of the listening sshd, nothing when it is not running
sshd_find() {
    for f in "$PROC"/[0-9]*/cmdline; do
        [ -r "$f" ] || continue
        cmd=$(tr '\0' ' ' < "$f" 2>/dev/null)
        case "$cmd" in *sshd*) ;; *) continue ;; esac
        case "$cmd" in *@*) continue ;; esac
        case "$cmd" in
            *"[listener]"*|/*/sshd|/*/sshd\ *|"sshd: /"*/sshd\ *) ;;
            *) continue ;;
        esac
        conf=$(echo "$cmd" | sed -n 's/.* -f \([^ ]*\).*/\1/p')
        echo "$(basename "$(dirname "$f")") ${conf:-/etc/ssh/sshd_config}"
        return 0
    done
    return 1
}

# first active value of an option before any Match block (lower case), empty if not set
sshd_value() {
    awk -v opt="$(echo "$2" | tr '[:upper:]' '[:lower:]')" '
        tolower($1) == "match" { exit }
        tolower($1) == opt { print tolower($2); exit }' "$1"
}

apply_ssh_mode() {
    mode=$1
    found=""
    i=0
    while :; do
        found=$(sshd_find) && break
        i=$((i + 1))
        [ "$i" -ge "$SSH_WAIT" ] && break
        sleep 5
    done
    if [ -z "$found" ]; then
        log "  ssh: sshd is not running (SSH off in Settings > Network?) - login mode not applied"
        return
    fi
    pid=${found%% *}
    conf="$ROOT${found#* }"
    want_pw=yes
    [ "$mode" = key ] && want_pw=no
    keys_in_use=$(cat "$HOME_DIR/.ssh/authorized_keys" 2>/dev/null | grep -c '^[a-z]')
    if [ "$mode" = key ] && [ "${keys_in_use:-0}" -lt 1 ]; then
        log "  ssh: key only is set, but no key is in use - left sshd_config unchanged to avoid a lock-out"
        return
    fi
    pw=$(sshd_value "$conf" PasswordAuthentication)
    pk=$(sshd_value "$conf" PubkeyAuthentication)
    if [ "${pw:-yes}" = "$want_pw" ] && [ "${pk:-yes}" = yes ]; then
        log "  ssh: login mode '$mode' already active"
        return
    fi
    tmp="$conf.mcu-new"
    {
        echo "# set by My Cloud Upgrade - change it on its settings page"
        echo "PubkeyAuthentication yes"
        echo "PasswordAuthentication $want_pw"
        awk '
            tolower($1) == "match" { inmatch = 1 }
            !inmatch && (tolower($1) == "pubkeyauthentication" || tolower($1) == "passwordauthentication") { next }
            { print }' "$conf"
    } > "$tmp"
    if "$SSHD" -t -f "$tmp" >> "$LOG" 2>&1; then
        mv "$tmp" "$conf" && kill -HUP "$pid" && log "  ssh: login mode '$mode' applied (sshd reloaded)"
    else
        rm -f "$tmp"
        log "  FAILED ssh: sshd rejected the new settings - sshd_config unchanged"
    fi
}

# --- main ---------------------------------------------------------------------------------
if [ "$1" != "--force" ] && [ -e "$MARKER" ]; then
    exit 0
fi
: > "$MARKER"

mkdir -p "$SETTINGS"
[ -d "$NAS_PROG/$DEFAULT_SOURCE" ] || mkdir -p "$NAS_PROG/$DEFAULT_SOURCE"

if [ -f "$LOG" ] && [ "$(wc -c < "$LOG")" -gt 200000 ]; then
    tail -n 500 "$LOG" > "$LOG.tmp" && mv "$LOG.tmp" "$LOG"
fi

log "restore started"

SOURCE_REL=$(conf_get commands_source "$DEFAULT_SOURCE")
TARGET=$(conf_get commands_target "$DEFAULT_TARGET")
if ! valid_source "$SOURCE_REL"; then
    log "  invalid commands_source '$SOURCE_REL' - using $DEFAULT_SOURCE"
    SOURCE_REL=$DEFAULT_SOURCE
fi
if ! valid_target "$TARGET"; then
    log "  invalid commands_target '$TARGET' - using $DEFAULT_TARGET"
    TARGET=$DEFAULT_TARGET
fi

migrate_v1
mkdir -p "$PERSISTD"

if is_on "$(conf_get restore_profile yes)"; then restore_profile; else log "  profile: switched off"; fi
if is_on "$(conf_get restore_ssh_keys yes)"; then restore_ssh_keys; else log "  ssh keys: switched off"; fi
if is_on "$(conf_get link_commands yes)"; then link_commands; else log "  commands: switched off"; fi

log "restore finished"

# SSH login mode: in the background, because after a boot sshd may start later than this app
SSH_MODE=$(conf_get ssh_login "")
case "$SSH_MODE" in
    key|key+password) ( apply_ssh_mode "$SSH_MODE" ) < /dev/null > /dev/null 2>&1 & ;;
    "") ;;
    *) log "  invalid ssh_login '$SSH_MODE' - sshd_config not changed" ;;
esac

# own scripts, in alphabetical order, in the background so the NAS's start-up is never held up
(
    for s in "$PERSISTD"/*.sh; do
        [ -f "$s" ] || continue
        log "run persist.d/$(basename "$s")"
        sh "$s" >> "$LOG" 2>&1
        log "  persist.d/$(basename "$s") exit code $?"
    done
) < /dev/null > /dev/null 2>&1 &

exit 0
