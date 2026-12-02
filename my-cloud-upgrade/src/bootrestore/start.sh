#!/bin/sh
# called when the app is enabled (also at boot); restores only once per boot
path=$(cd "$(dirname "$0")" && pwd)
WWW="${BOOTRESTORE_ROOT:-}/var/www/apps"
[ -e "$WWW/bootrestore" ] || { mkdir -p "$WWW" && ln -sfn "$path/web" "$WWW/bootrestore"; }
"$path/bootrestore.sh"
exit 0
