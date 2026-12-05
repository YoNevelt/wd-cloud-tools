#!/bin/sh
# called when the app is enabled (also at boot): link the page; download lists paused when it was turned off
# carry on, and their runner starts (web/dlrun.php; only one runs, a second one ends by itself).
path=${1:-$(cd "$(dirname "$0")" && pwd)}
WWW="${FB_ROOT:-}/var/www/apps"
mkdir -p "$WWW" && ln -sfn "$path/web" "$WWW/filebrowser"
if [ -z "${FB_NO_RUNNER:-}" ]; then
    for PHP in /usr/bin/php /usr/local/bin/php /usr/sbin/php; do [ -x "$PHP" ] && break; done
    [ -x "$PHP" ] && nohup "$PHP" -f "$path/web/dlrun.php" -- --app-on > /dev/null 2>&1 &
fi
exit 0
