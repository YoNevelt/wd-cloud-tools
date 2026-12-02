#!/bin/sh
# Boot Restore - puts back files that the WD My Cloud's RAM-disk root filesystem loses at
# every reboot, then runs your own boot scripts.
#
#   <Nas_Prog>/custom/persist/         mirror of "/": each file here is copied to the same path
#                                      (persist/home/root/.profile -> /home/root/.profile)
#   <Nas_Prog>/custom/boot.d/*.sh      run in name order, in the background, after the restore
#   <Nas_Prog>/custom/bootrestore.log  what was done
#
# Paths under /mnt, /proc, /sys, /dev and /shares are never written.
# Runs once per boot; "bootrestore.sh --force" runs it again (e.g. after adding files).

APP_DIR=$(cd "$(dirname "$0")" && pwd)
NAS_PROG=$(dirname "$APP_DIR")
CUSTOM="${BOOTRESTORE_CUSTOM:-$NAS_PROG/custom}"
ROOT="${BOOTRESTORE_ROOT:-}"                       # only set for testing; empty means "/"
MARKER="${BOOTRESTORE_MARKER:-/tmp/bootrestore.done}"
PERSIST="$CUSTOM/persist"
BOOTD="$CUSTOM/boot.d"
LOG="$CUSTOM/bootrestore.log"

log() {
    echo "$(date '+%Y-%m-%d %H:%M:%S') $*" >> "$LOG"
}

if [ "$1" != "--force" ] && [ -e "$MARKER" ]; then
    exit 0
fi
: > "$MARKER"

mkdir -p "$PERSIST" "$BOOTD"

# keep the log small
if [ -f "$LOG" ] && [ "$(wc -c < "$LOG")" -gt 200000 ]; then
    tail -n 500 "$LOG" > "$LOG.tmp" && mv "$LOG.tmp" "$LOG"
fi

log "restore started"

skipped() {
    case "/$1/" in
        /mnt/*|/proc/*|/sys/*|/dev/*|/shares/*) return 0 ;;
    esac
    return 1
}

cd "$PERSIST" || { log "cannot enter $PERSIST"; exit 1; }

# 1. directories missing at the destination: create them with persist/'s owner and mode
find . -type d | sort | while IFS= read -r d; do
    [ "$d" = "." ] && continue
    rel=${d#./}
    skipped "$rel" && { log "  skipped /$rel (protected path)"; continue; }
    dest="$ROOT/$rel"
    if [ ! -d "$dest" ]; then
        if mkdir "$dest" && chown "$(stat -c %u:%g "$d")" "$dest" && chmod "$(stat -c %a "$d")" "$dest"; then
            log "  dir   /$rel"
        else
            log "  FAILED dir /$rel"
        fi
    fi
done

# 2. files and symlinks: replace whatever is there (existing folders are left alone)
find . ! -type d | sort | while IFS= read -r f; do
    rel=${f#./}
    skipped "$rel" && continue
    dest="$ROOT/$rel"
    if [ -d "$dest" ] && [ ! -L "$dest" ]; then
        log "  FAILED /$rel (a folder of that name exists)"
        continue
    fi
    rm -f "$dest"
    if cp -a "$f" "$dest"; then
        log "  file  /$rel"
    else
        log "  FAILED /$rel"
    fi
done

log "restore finished"

# 3. own boot scripts, in the background so the NAS's app start-up is never held up
(
    for s in "$BOOTD"/*.sh; do
        [ -f "$s" ] || continue
        log "run boot.d/$(basename "$s")"
        sh "$s" >> "$LOG" 2>&1
        log "  boot.d/$(basename "$s") exit code $?"
    done
) < /dev/null > /dev/null 2>&1 &

exit 0
