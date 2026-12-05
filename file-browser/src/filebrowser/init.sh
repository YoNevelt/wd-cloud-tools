#!/bin/sh
# called by the App Server after install and when it (re)starts, e.g. at boot: link the page, start the download
# lists' runner (web/dlrun.php; only one runs, a second one ends by itself).
path=${1:-$(cd "$(dirname "$0")" && pwd)}
WWW="${FB_ROOT:-}/var/www/apps"
mkdir -p "$WWW" && ln -sfn "$path/web" "$WWW/filebrowser"
if [ -z "${FB_NO_RUNNER:-}" ]; then
    for PHP in /usr/bin/php /usr/local/bin/php /usr/sbin/php; do [ -x "$PHP" ] && break; done
    [ -x "$PHP" ] && nohup "$PHP" -f "$path/web/dlrun.php" > /dev/null 2>&1 &
fi
exit 0
