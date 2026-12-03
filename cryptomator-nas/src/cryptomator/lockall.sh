#!/bin/sh
# Locks every unlocked vault: removes their network shares, unmounts them and stops their programs.
# Used when the app is disabled or removed. Vault files are not touched.
RUN="${CRYPTOMATOR_ROOT:-}/tmp/cryptomator"
SMBCONF="${CRYPTOMATOR_ROOT:-}/etc/samba/smb.conf"

if [ -f "$SMBCONF" ] && grep -q '^# --- cryptomator-vaults begin ' "$SMBCONF"; then
    sed '/^# --- cryptomator-vaults begin /,/^# --- cryptomator-vaults end /d' "$SMBCONF" > "$SMBCONF.cv.tmp" \
        && cat "$SMBCONF.cv.tmp" > "$SMBCONF"
    rm -f "$SMBCONF.cv.tmp"
    if [ -z "${CRYPTOMATOR_ROOT:-}" ]; then
        if command -v smbcontrol >/dev/null 2>&1; then smbcontrol smbd reload-config >/dev/null 2>&1
        else for p in $(pidof smbd 2>/dev/null); do kill -HUP "$p" 2>/dev/null; done; fi
    fi
fi

for m in "$RUN"/*.mount; do
    [ -f "$m" ] || continue
    mp=$(cat "$m")
    id=$(basename "$m" .mount)
    date '+%Y-%m-%d %H:%M:%S' > "$RUN/$id.lockreq"    # locked on purpose: the page shows no error
    umount "$mp" 2>/dev/null || umount -l "$mp" 2>/dev/null
    st=$(cat "$RUN/$id.state" 2>/dev/null)
    case "$st" in
        run\ *) pid=${st##* }; kill "$pid" 2>/dev/null ;;
    esac
    case "$mp" in */mnt/cryptomator/*) rmdir "$mp" 2>/dev/null ;; esac
done
exit 0
