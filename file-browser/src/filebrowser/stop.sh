#!/bin/sh
# called when the app is disabled: take the page away, so nobody can sign in while it is off.
# Copy / move / delete jobs that are running finish on their own; running download lists pause (they carry on
# when the app is enabled again) and their runner ends.
path=${1:-$(cd "$(dirname "$0")" && pwd)}
rm -f "${FB_ROOT:-}/var/www/apps/filebrowser"
for PHP in /usr/bin/php /usr/local/bin/php /usr/sbin/php; do [ -x "$PHP" ] && break; done
[ -x "$PHP" ] && [ -f "$path/web/dlrun.php" ] && "$PHP" -f "$path/web/dlrun.php" -- --app-off > /dev/null 2>&1
PIDF="$(dirname "$path")/custom/filebrowser/lists/.runner.pid"
pid=$(cat "$PIDF" 2>/dev/null)
[ -n "$pid" ] && grep -q dlrun.php "/proc/$pid/cmdline" 2>/dev/null && kill "$pid" 2>/dev/null
exit 0
