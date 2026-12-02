#!/bin/sh
# called when the app is disabled: give send_sms back to the NAS (alerts go by SMS again, as set up in the dashboard)
path=$(cd "$(dirname "$0")" && pwd)
sh "$path/bin/cn-hook.sh" remove >/dev/null 2>&1
exit 0
