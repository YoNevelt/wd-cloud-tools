#!/bin/sh
# called by the App Server after install and when it (re)starts, e.g. at boot: link the settings page.
# The app changes nothing else on the NAS - it only edits the SMS settings when you press Save.
path=${1:-$(cd "$(dirname "$0")" && pwd)}
WWW="${CN_ROOT:-}/var/www/apps"
mkdir -p "$WWW" && ln -sfn "$path/web" "$WWW/customnotify"
exit 0
