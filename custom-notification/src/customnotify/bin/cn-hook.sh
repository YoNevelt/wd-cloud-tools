#!/bin/sh
# Custom Notification - puts its wrapper in place of WD's send_sms, or puts the original back.
#
#   cn-hook.sh install | remove | status
#
# The NAS's alert daemon (mail_daemon) sends each alert with:  send_sms --using_station -m "<message>"
# The wrapper sends those to Telegram or a custom web service when the app is set to that; every other call
# (and everything in "SMS" mode) goes to WD's original send_sms, so the dashboard's own SMS settings and its
# "Test SMS" button keep working. The system disk is a RAM disk, so this is redone at every boot (init.sh).

APP_DIR=$(cd "$(dirname "$0")/.." && pwd)
NAS_PROG=$(dirname "$APP_DIR")
DATA="${CN_DATA:-$NAS_PROG/custom/customnotify}"
ROOT="${CN_ROOT:-}"                                       # test hook; empty = "/"
TARGET="$ROOT/usr/sbin/send_sms"
SAVED="$ROOT/usr/sbin/send_sms.wd"                         # WD's original, moved aside
MODULE="$ROOT/usr/local/modules/wd/usr/sbin/send_sms"      # WD's original in the firmware's read-only modules
MARK="customnotify-wrapper"
BOUND="$DATA/bind_target"                                  # read-only fallback: which file the wrapper lies over
COPY="$DATA/send_sms.orig"                                 # ... and a copy of WD's original to call

is_ours() { grep -q "$MARK" "$1" 2>/dev/null; }
bind_mounted() { [ -f "$BOUND" ] && grep -q " $(cat "$BOUND") " /proc/mounts 2>/dev/null; }

# writes the wrapper to $1; $2 = where WD's original can be found
write_wrapper() {
    cat > "$1.tmp" <<EOF
#!/bin/sh
# $MARK - installed by the Custom Notification app in place of WD's send_sms (undone when the app is
# disabled or removed). NAS alerts (--using_station) go to Telegram / a custom service when the app is set to
# that; everything else goes to WD's original send_sms.
APP="$APP_DIR"
DATA="$DATA"
ORIG="$2"
mode=sms
[ -f "\$DATA/notify.conf" ] && mode=\$( . "\$DATA/notify.conf" >/dev/null 2>&1; echo "\$mode" )
station=0; test=0; msg=""; file=""
for a in "\$@"; do
    case "\$a" in --using_station) station=1 ;; esac
done
if [ \$station = 1 ] && { [ "\$mode" = telegram ] || [ "\$mode" = custom ]; } && [ -f "\$APP/bin/cn-send.sh" ]; then
    while [ \$# -gt 0 ]; do
        case "\$1" in
            -t) test=1 ;;
            -m) msg=\$2; shift ;;
            -f) file=\$2; shift ;;
        esac
        shift
    done
    [ \$test = 1 ] && [ -z "\$msg" ] && msg="This is a SMS test."
    [ -n "\$file" ] && [ -f "\$file" ] && msg=\$(cat "\$file")
    rm -f /tmp/sms_connect_success /tmp/sms_connect_fail
    if [ \$test = 1 ]; then set -- --test; else set --; fi
    if sh "\$APP/bin/cn-send.sh" "\$@" -m "\$msg"; then
        touch /tmp/sms_connect_success; exit 0
    fi
    touch /tmp/sms_connect_fail; exit 1
fi
# never call a wrapper (that would call itself)
[ -n "\$ORIG" ] && [ -x "\$ORIG" ] && ! grep -q "$MARK" "\$ORIG" 2>/dev/null && exec "\$ORIG" "\$@"
echo "send_sms: WD's original send_sms not found" >&2
exit 1
EOF
    chmod 755 "$1.tmp" && mv -f "$1.tmp" "$1"
}

case "$1" in
install)
    mkdir -p "$DATA"
    if bind_mounted; then
        write_wrapper "$DATA/send_sms" "$COPY"            # refresh what the bind mount shows
    elif is_ours "$TARGET"; then
        orig=$SAVED; { [ -e "$SAVED" ] || [ -L "$SAVED" ]; } || orig=$MODULE
        write_wrapper "$TARGET" "$orig"                    # already installed (e.g. reinstall): refresh it
    elif { [ -e "$TARGET" ] || [ -L "$TARGET" ]; } && mv -f "$TARGET" "$SAVED" 2>/dev/null; then
        if ! write_wrapper "$TARGET" "$SAVED"; then
            mv -f "$SAVED" "$TARGET"
            echo "cn-hook: could not write $TARGET" >&2; exit 1
        fi
    elif [ -e "$TARGET" ]; then
        # /usr/sbin not writable: lay the wrapper over the file itself (over the end of a symlink - a bind
        # mount follows it), after keeping a copy of WD's original to call
        real=$(readlink -f "$TARGET")
        cp -f "$real" "$COPY" && chmod 755 "$COPY" || { echo "cn-hook: could not copy $real" >&2; exit 1; }
        write_wrapper "$DATA/send_sms" "$COPY"
        mount --bind "$DATA/send_sms" "$real" || { echo "cn-hook: could not replace $TARGET" >&2; exit 1; }
        echo "$real" > "$BOUND"
    else
        write_wrapper "$TARGET" "$MODULE" || exit 1        # no send_sms at all (unusual): still catch alerts
    fi
    echo "installed"
    ;;
remove)
    if bind_mounted; then
        umount "$(cat "$BOUND")" 2>/dev/null || umount -l "$(cat "$BOUND")"
    elif is_ours "$TARGET"; then
        if [ -e "$SAVED" ] || [ -L "$SAVED" ]; then
            mv -f "$SAVED" "$TARGET"
        elif [ -e "$MODULE" ]; then
            ln -sf "$MODULE" "$TARGET"
        else
            rm -f "$TARGET"
        fi
    fi
    rm -f "$DATA/send_sms" "$COPY" "$BOUND"
    echo "removed"
    ;;
status)
    if bind_mounted || is_ours "$TARGET"; then echo "installed"; else echo "not installed"; fi
    ;;
*)
    echo "usage: cn-hook.sh install | remove | status" >&2
    exit 2
    ;;
esac
exit 0
