#!/bin/sh
# called before the app is removed: take the page away and end the download lists' runner. The settings,
# sign-ins and download lists in Nas_Prog/custom/filebrowser are kept.
path=${1:-$(cd "$(dirname "$0")" && pwd)}
rm -f "${FB_ROOT:-}/var/www/apps/filebrowser"
PIDF="$(dirname "$path")/custom/filebrowser/lists/.runner.pid"
pid=$(cat "$PIDF" 2>/dev/null)
[ -n "$pid" ] && grep -q dlrun.php "/proc/$pid/cmdline" 2>/dev/null && kill "$pid" 2>/dev/null
exit 0
