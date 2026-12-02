#!/bin/sh
# called when the app is enabled (also at boot); restores only once per boot
path=$(cd "$(dirname "$0")" && pwd)
WWW="${MCU_ROOT:-}/var/www/apps"
[ -e "$WWW/mycloudupgrade" ] || { mkdir -p "$WWW" && ln -sfn "$path/web" "$WWW/mycloudupgrade"; }
"$path/mycloudupgrade.sh"
exit 0
