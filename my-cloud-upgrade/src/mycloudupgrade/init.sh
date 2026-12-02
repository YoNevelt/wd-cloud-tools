#!/bin/sh
# called by the App Server after install and when it (re)starts, e.g. at boot
path=${1:-$(cd "$(dirname "$0")" && pwd)}
# settings page and icon: the dashboard loads them from /apps/mycloudupgrade/ = /var/www/apps/mycloudupgrade
WWW="${MCU_ROOT:-}/var/www/apps"
mkdir -p "$WWW" && ln -sfn "$path/web" "$WWW/mycloudupgrade"
"$path/mycloudupgrade.sh"
exit 0
