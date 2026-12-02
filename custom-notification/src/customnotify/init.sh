#!/bin/sh
# called by the App Server after install and when it (re)starts, e.g. at boot
path=${1:-$(cd "$(dirname "$0")" && pwd)}
WWW="${CN_ROOT:-}/var/www/apps"
mkdir -p "$WWW" && ln -sfn "$path/web" "$WWW/customnotify"
chmod 755 "$path"/bin/*.sh 2>/dev/null
# take over send_sms (the system disk is rebuilt at every boot, so this is done every time)
sh "$path/bin/cn-hook.sh" install >/dev/null 2>&1
exit 0
