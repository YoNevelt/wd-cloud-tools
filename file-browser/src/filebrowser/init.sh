#!/bin/sh
# called by the App Server after install and when it (re)starts, e.g. at boot: link the page.
path=${1:-$(cd "$(dirname "$0")" && pwd)}
WWW="${FB_ROOT:-}/var/www/apps"
mkdir -p "$WWW" && ln -sfn "$path/web" "$WWW/filebrowser"
exit 0
