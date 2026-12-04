#!/bin/sh
# called by the App Server after install and when it (re)starts, e.g. at boot
path=${1:-$(cd "$(dirname "$0")" && pwd)}
# the page and icon: the dashboard loads them from /apps/cryptomator/ = /var/www/apps/cryptomator
WWW="${CRYPTOMATOR_ROOT:-}/var/www/apps"
mkdir -p "$WWW" && ln -sfn "$path/web" "$WWW/cryptomator"
chmod 755 "$path/bin/cm-run" "$path/bin/cm-yk" "$path/cryptomator-cli/cryptomator-cli" "$path/cryptomator-cli/runtime/bin/"* 2>/dev/null
# FUSE: normally built into the firmware's kernel; load the module if it is separate
[ -e /dev/fuse ] || modprobe fuse 2>/dev/null
exit 0
