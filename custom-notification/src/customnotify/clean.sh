#!/bin/sh
# called before the app is removed: give send_sms back to the NAS and remove the page link.
# The settings (Nas_Prog/custom/customnotify) are kept.
path=$(cd "$(dirname "$0")" && pwd)
sh "$path/bin/cn-hook.sh" remove >/dev/null 2>&1
rm -f "${CN_ROOT:-}/var/www/apps/customnotify"
exit 0
